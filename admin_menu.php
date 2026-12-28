<?php
require 'php/auth.php';
requireAdmin();
include 'config/db.php';
require 'php/menu_repository.php';

// Quick actions from the list: toggle availability or delete a dish
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $id = (int)($_POST['menu_item_id'] ?? 0);

    if (($_POST['action'] ?? '') === 'toggle') {
        $stmt = $conn->prepare('UPDATE MenuItems SET is_available = 1 - is_available WHERE menu_item_id = ?');
        $stmt->bind_param('i', $id);
        $stmt->execute();
        flash('Availability updated.');
    }

    if (($_POST['action'] ?? '') === 'delete') {
        // A dish that appears in a pre-order must not be deleted (foreign key RESTRICT),
        // otherwise old orders would lose their data. It can be set to "unavailable" instead.
        $stmt = $conn->prepare('SELECT COUNT(*) FROM OrderItems WHERE menu_item_id = ?');
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $used = $stmt->get_result()->fetch_row()[0];
        if ($used > 0) {
            flash('This dish is part of existing pre-orders and cannot be deleted. Mark it as unavailable instead.');
        } else {
            $stmt = $conn->prepare('SELECT image_path FROM MenuItems WHERE menu_item_id = ?');
            $stmt->bind_param('i', $id);
            $stmt->execute();
            $img = $stmt->get_result()->fetch_row()[0] ?? null;

            $stmt = $conn->prepare('DELETE FROM MenuItems WHERE menu_item_id = ?');
            $stmt->bind_param('i', $id);
            $stmt->execute();
            if ($img && is_file(__DIR__ . '/' . $img)) {
                unlink(__DIR__ . '/' . $img);
            }
            flash('Dish deleted.');
        }
    }
    header('Location: admin_menu.php');
    exit;
}

$groups = groupByCategory(getMenuItems($conn, false));

include 'partials/header.php';
include 'partials/admin_nav.php';
?>

<section class="container admin-section">
    <div class="admin-head">
        <h2 class="section-title">🍽️ Menu Management</h2>
        <a href="admin_menu_edit.php" class="btn primary">+ Add dish</a>
    </div>

    <?php foreach ($groups as $category => $items): ?>
        <h3 class="admin-subtitle"><?= h(MENU_CATEGORIES[$category]) ?></h3>
        <table class="admin-table">
            <thead>
                <tr><th></th><th>Dish</th><th>Price</th><th>Diet</th><th>Allergens</th><th>Status</th><th></th></tr>
            </thead>
            <tbody>
            <?php foreach ($items as $item): ?>
                <tr class="<?= $item['is_available'] ? '' : 'row-muted' ?>">
                    <td class="thumb-cell">
                        <?php if ($item['image_path']): ?>
                            <img src="<?= h($item['image_path']) ?>" alt="" class="thumb">
                        <?php endif; ?>
                    </td>
                    <td><strong><?= h($item['name']) ?></strong><br>
                        <small><?= h(implode(', ', $item['ingredients'])) ?: '<em>no ingredients entered</em>' ?></small></td>
                    <td><?= formatPrice($item['price']) ?></td>
                    <td><?= $item['is_vegan'] ? '🌱 vegan' : ($item['is_vegetarian'] ? '🥕 vegetarian' : '') ?></td>
                    <td>
                        <?php if ($item['allergens_verified']): ?>
                            <span class="badge ok">✔ verified</span><br>
                            <small><?= h(implode(', ', $item['allergens']) ?: 'none') ?></small>
                        <?php else: ?>
                            <span class="badge warn">not verified</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <form method="POST" class="inline-form">
                            <?= csrfField() ?>
                            <input type="hidden" name="menu_item_id" value="<?= (int)$item['menu_item_id'] ?>">
                            <input type="hidden" name="action" value="toggle">
                            <button type="submit" class="btn small <?= $item['is_available'] ? 'secondary' : 'muted' ?>">
                                <?= $item['is_available'] ? 'Available' : 'Unavailable' ?>
                            </button>
                        </form>
                    </td>
                    <td class="actions">
                        <a href="admin_menu_edit.php?id=<?= (int)$item['menu_item_id'] ?>" class="btn small primary">Edit</a>
                        <form method="POST" class="inline-form" onsubmit="return confirm('Delete this dish?');">
                            <?= csrfField() ?>
                            <input type="hidden" name="menu_item_id" value="<?= (int)$item['menu_item_id'] ?>">
                            <input type="hidden" name="action" value="delete">
                            <button type="submit" class="btn small danger">Delete</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endforeach; ?>
</section>

<?php include 'partials/footer.php'; ?>
