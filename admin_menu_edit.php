<?php
require 'php/auth.php';
requireAdmin();
include 'config/db.php';
require 'php/menu_repository.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$id = (int)($_GET['id'] ?? $_POST['menu_item_id'] ?? 0);
$allergens = getAllergens($conn);
$errors = [];

// Default values for a new dish
$item = [
    'name' => '', 'description' => '', 'price' => '', 'categorie' => 'food',
    'is_available' => 1, 'is_vegetarian' => 0, 'is_vegan' => 0, 'image_path' => null,
    'allergens_verified' => 0, 'ingredients' => [], 'allergens' => [],
];
if ($id > 0) {
    $all = getMenuItems($conn, false);
    if (!isset($all[$id])) {
        exit('Dish not found.');
    }
    $item = $all[$id];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    // ---- 1. Read and validate the input (server-side, never trust the browser) ----
    $item['name']        = trim($_POST['name'] ?? '');
    $item['description'] = trim($_POST['description'] ?? '');
    $item['price']       = str_replace(',', '.', trim($_POST['price'] ?? ''));
    $item['categorie']   = $_POST['categorie'] ?? '';
    $item['is_available']       = isset($_POST['is_available']) ? 1 : 0;
    $item['is_vegan']           = isset($_POST['is_vegan']) ? 1 : 0;
    $item['is_vegetarian']      = (isset($_POST['is_vegetarian']) || $item['is_vegan']) ? 1 : 0; // vegan implies vegetarian
    $item['allergens_verified'] = isset($_POST['allergens_verified']) ? 1 : 0;

    // Ingredients are typed as a comma-separated list, e.g. "pork, breadcrumbs, potato"
    $item['ingredients'] = array_values(array_unique(array_filter(array_map(
        fn($s) => mb_strtolower(trim($s)),
        explode(',', $_POST['ingredients'] ?? '')
    ))));
    $selectedAllergenIds = array_map('intval', $_POST['allergens'] ?? []);
    $selectedAllergenIds = array_values(array_intersect($selectedAllergenIds, array_keys($allergens)));
    $item['allergens'] = array_map(fn($aid) => $allergens[$aid], $selectedAllergenIds);

    if ($item['name'] === '' || mb_strlen($item['name']) > 100) {
        $errors[] = 'Name is required (max. 100 characters).';
    }
    if (!is_numeric($item['price']) || $item['price'] <= 0 || $item['price'] > 999) {
        $errors[] = 'Price must be a number between 0.01 and 999.';
    }
    if (!isset(MENU_CATEGORIES[$item['categorie']])) {
        $errors[] = 'Please choose a valid category.';
    }
    foreach ($item['ingredients'] as $ing) {
        if (mb_strlen($ing) > 100) {
            $errors[] = 'Ingredient names must be shorter than 100 characters.';
            break;
        }
    }

    // ---- 2. Optional photo upload (JPG/PNG/WEBP, max. 2 MB) ----
    $newImage = null;
    if (!empty($_FILES['image']['name'])) {
        $file = $_FILES['image'];
        $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        // The real file type is checked from the file content, not from the file name
        $mime = $file['error'] === UPLOAD_ERR_OK ? mime_content_type($file['tmp_name']) : null;
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'Image upload failed.';
        } elseif ($file['size'] > 2 * 1024 * 1024) {
            $errors[] = 'Image must be smaller than 2 MB.';
        } elseif (!isset($allowed[$mime])) {
            $errors[] = 'Only JPG, PNG or WEBP images are allowed.';
        } else {
            // Random file name: the uploaded name is never used on the server
            $newImage = 'images/menu/' . bin2hex(random_bytes(8)) . '.' . $allowed[$mime];
        }
    }

    // ---- 3. Save everything in one transaction ----
    if (!$errors) {
        if ($newImage) {
            if (!is_dir(__DIR__ . '/images/menu')) {
                mkdir(__DIR__ . '/images/menu', 0775, true);
            }
            move_uploaded_file($_FILES['image']['tmp_name'], __DIR__ . '/' . $newImage);
        }
        $oldImage = $item['image_path'];
        if ($newImage || isset($_POST['remove_image'])) {
            $item['image_path'] = $newImage;
        }

        $conn->begin_transaction();
        try {
            if ($id > 0) {
                $stmt = $conn->prepare('UPDATE MenuItems SET name=?, description=?, price=?, categorie=?,
                    is_available=?, is_vegetarian=?, is_vegan=?, image_path=?, allergens_verified=?
                    WHERE menu_item_id=?');
                $stmt->bind_param('ssdsiiisii', $item['name'], $item['description'], $item['price'],
                    $item['categorie'], $item['is_available'], $item['is_vegetarian'], $item['is_vegan'],
                    $item['image_path'], $item['allergens_verified'], $id);
                $stmt->execute();
            } else {
                $stmt = $conn->prepare('INSERT INTO MenuItems (name, description, price, categorie,
                    is_available, is_vegetarian, is_vegan, image_path, allergens_verified)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
                $stmt->bind_param('ssdsiiisi', $item['name'], $item['description'], $item['price'],
                    $item['categorie'], $item['is_available'], $item['is_vegetarian'], $item['is_vegan'],
                    $item['image_path'], $item['allergens_verified']);
                $stmt->execute();
                $id = $conn->insert_id;
            }

            // Ingredients: reuse existing ingredient rows, create missing ones, then relink
            $stmt = $conn->prepare('DELETE FROM MenuItemIngredients WHERE menu_item_id = ?');
            $stmt->bind_param('i', $id);
            $stmt->execute();
            $find = $conn->prepare('SELECT ingredient_id FROM Ingredients WHERE name = ?');
            $create = $conn->prepare('INSERT INTO Ingredients (name) VALUES (?)');
            $link = $conn->prepare('INSERT INTO MenuItemIngredients (menu_item_id, ingredient_id) VALUES (?, ?)');
            foreach ($item['ingredients'] as $ingName) {
                $find->bind_param('s', $ingName);
                $find->execute();
                $ingId = $find->get_result()->fetch_row()[0] ?? null;
                if (!$ingId) {
                    $create->bind_param('s', $ingName);
                    $create->execute();
                    $ingId = $conn->insert_id;
                }
                $link->bind_param('ii', $id, $ingId);
                $link->execute();
            }

            // Allergens: replace the whole selection
            $stmt = $conn->prepare('DELETE FROM MenuItemAllergens WHERE menu_item_id = ?');
            $stmt->bind_param('i', $id);
            $stmt->execute();
            $stmt = $conn->prepare('INSERT INTO MenuItemAllergens (menu_item_id, allergen_id) VALUES (?, ?)');
            foreach ($selectedAllergenIds as $aid) {
                $stmt->bind_param('ii', $id, $aid);
                $stmt->execute();
            }

            $conn->commit();
        } catch (mysqli_sql_exception $ex) {
            $conn->rollback();
            if ($newImage) {
                @unlink(__DIR__ . '/' . $newImage);
            }
            $errors[] = 'Saving failed: ' . ($ex->getCode() === 1062 ? 'duplicate value.' : 'database error.');
        }

        if (!$errors) {
            // Delete the replaced photo file only after the database change succeeded
            if ($oldImage && $oldImage !== $item['image_path'] && is_file(__DIR__ . '/' . $oldImage)) {
                unlink(__DIR__ . '/' . $oldImage);
            }
            flash('Dish "' . $item['name'] . '" saved.');
            header('Location: admin_menu.php');
            exit;
        }
    }
}

$selectedNames = $item['allergens'];

include 'partials/header.php';
include 'partials/admin_nav.php';
?>

<section class="container admin-section">
    <h2 class="section-title"><?= $id ? 'Edit dish' : 'Add dish' ?></h2>

    <?php foreach ($errors as $err): ?>
        <p class="error-msg"><?= h($err) ?></p>
    <?php endforeach; ?>

    <form method="POST" enctype="multipart/form-data" class="reservation-form admin-form wide">
        <?= csrfField() ?>
        <input type="hidden" name="menu_item_id" value="<?= (int)$id ?>">

        <div class="form-grid">
            <label>Name *
                <input type="text" name="name" maxlength="100" required value="<?= h($item['name']) ?>">
            </label>
            <label>Price (€) *
                <input type="number" name="price" step="0.01" min="0.01" max="999" required value="<?= h($item['price']) ?>">
            </label>
            <label>Category *
                <select name="categorie">
                    <?php foreach (MENU_CATEGORIES as $key => $label): ?>
                        <option value="<?= $key ?>" <?= $item['categorie'] === $key ? 'selected' : '' ?>><?= $label ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Photo (JPG/PNG/WEBP, max. 2 MB)
                <input type="file" name="image" accept="image/jpeg,image/png,image/webp">
            </label>
        </div>

        <?php if ($item['image_path']): ?>
            <p class="current-image">
                <img src="<?= h($item['image_path']) ?>" alt="" class="thumb large">
                <label class="check"><input type="checkbox" name="remove_image"> Remove photo</label>
            </p>
        <?php endif; ?>

        <label>Description
            <textarea name="description" rows="3"><?= h($item['description']) ?></textarea>
        </label>

        <label>Ingredients (comma-separated)
            <input type="text" name="ingredients" value="<?= h(implode(', ', $item['ingredients'])) ?>"
                   placeholder="e.g. pork, breadcrumbs, potato">
        </label>

        <div class="check-row">
            <label class="check"><input type="checkbox" name="is_available" <?= $item['is_available'] ? 'checked' : '' ?>> Available</label>
            <label class="check"><input type="checkbox" name="is_vegetarian" <?= $item['is_vegetarian'] ? 'checked' : '' ?>> Vegetarian</label>
            <label class="check"><input type="checkbox" name="is_vegan" <?= $item['is_vegan'] ? 'checked' : '' ?>> Vegan</label>
        </div>

        <fieldset class="allergen-box">
            <legend>Allergens (EU Regulation 1169/2011)</legend>
            <div class="allergen-grid">
                <?php foreach ($allergens as $aid => $aname): ?>
                    <label class="check">
                        <input type="checkbox" name="allergens[]" value="<?= $aid ?>" <?= in_array($aname, $selectedNames, true) ? 'checked' : '' ?>>
                        <?= h($aname) ?>
                    </label>
                <?php endforeach; ?>
            </div>
            <label class="check verify">
                <input type="checkbox" name="allergens_verified" <?= $item['allergens_verified'] ? 'checked' : '' ?>>
                I have checked the allergen list for this dish (only verified allergens are shown to guests and the chatbot)
            </label>
        </fieldset>

        <div class="success-actions">
            <button type="submit" class="btn primary">Save</button>
            <a href="admin_menu.php" class="btn secondary">Cancel</a>
        </div>
    </form>
</section>

<?php include 'partials/footer.php'; ?>
