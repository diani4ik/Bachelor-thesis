<?php
// Central place for reading menu data. Used by menu.php, qr-menu.php,
// reserve.php, the admin panel and the chatbot, so that all of them
// always show exactly the same (current) data from the database.

const MENU_CATEGORIES = [
    'food'    => 'Food',
    'dessert' => 'Desserts',
    'drinks'  => 'Drinks',
];

/**
 * Returns all dishes with their ingredients and allergens.
 * $onlyAvailable = true hides dishes the admin marked as unavailable.
 * Each dish: menu_item_id, name, description, price, categorie, is_available,
 * is_vegetarian, is_vegan, image_path, allergens_verified,
 * ingredients (array of names), allergens (array of names)
 */
function getMenuItems(mysqli $conn, bool $onlyAvailable = true): array
{
    $sql = 'SELECT * FROM MenuItems'
         . ($onlyAvailable ? ' WHERE is_available = 1' : '')
         . ' ORDER BY FIELD(categorie, "food", "dessert", "drinks"), name';
    $items = [];
    $result = $conn->query($sql);
    while ($row = $result->fetch_assoc()) {
        $row['ingredients'] = [];
        $row['allergens'] = [];
        $items[(int)$row['menu_item_id']] = $row;
    }
    if (!$items) {
        return [];
    }

    // Two extra queries instead of one query per dish (avoids the "N+1" problem)
    $result = $conn->query('SELECT mi.menu_item_id, i.name FROM MenuItemIngredients mi
                            JOIN Ingredients i ON i.ingredient_id = mi.ingredient_id ORDER BY i.name');
    while ($row = $result->fetch_assoc()) {
        if (isset($items[(int)$row['menu_item_id']])) {
            $items[(int)$row['menu_item_id']]['ingredients'][] = $row['name'];
        }
    }
    $result = $conn->query('SELECT ma.menu_item_id, a.name FROM MenuItemAllergens ma
                            JOIN Allergens a ON a.allergen_id = ma.allergen_id ORDER BY a.allergen_id');
    while ($row = $result->fetch_assoc()) {
        if (isset($items[(int)$row['menu_item_id']])) {
            $items[(int)$row['menu_item_id']]['allergens'][] = $row['name'];
        }
    }
    return $items;
}

/** Groups a list of dishes by category, in menu order */
function groupByCategory(array $items): array
{
    $groups = array_fill_keys(array_keys(MENU_CATEGORIES), []);
    foreach ($items as $item) {
        $groups[$item['categorie']][] = $item;
    }
    return array_filter($groups);
}

/** Returns all 14 allergens as [allergen_id => name] */
function getAllergens(mysqli $conn): array
{
    $list = [];
    $result = $conn->query('SELECT allergen_id, name FROM Allergens ORDER BY allergen_id');
    while ($row = $result->fetch_assoc()) {
        $list[(int)$row['allergen_id']] = $row['name'];
    }
    return $list;
}

/** Formats a price for display, e.g. 8.50 -> "8.50 €" */
function formatPrice($price): string
{
    return number_format((float)$price, 2, '.', '') . ' €';
}

/**
 * Text shown for allergens. Allergens are only displayed if the admin
 * confirmed them ("verified"); otherwise the guest is asked to contact staff.
 */
function allergenText(array $item): string
{
    if (!$item['allergens_verified']) {
        return 'Allergen information not yet verified – please ask our staff.';
    }
    return $item['allergens']
        ? 'Contains: ' . implode(', ', $item['allergens'])
        : 'Contains none of the 14 declarable allergens.';
}
