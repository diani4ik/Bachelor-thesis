<?php
// Electronic menu for guests who scan the QR code with their phone.
// Separate, lightweight page (no hero image) - data comes live from the database.
include 'config/db.php';
require_once 'php/helpers.php';
require_once 'php/menu_repository.php';

$groups = groupByCategory(getMenuItems($conn, true));
$icons = ['food' => '🍽️', 'dessert' => '🍰', 'drinks' => '🍹'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Menu – Restaurant</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body class="qr-menu-body">

<header class="qr-header">
    <h1>🍽️ Our Menu</h1>
    <p>Prices in EUR incl. VAT · Please tell our staff about any allergies</p>
</header>

<nav class="qr-tabs">
    <?php foreach ($groups as $category => $items): ?>
        <a href="#<?= $category ?>"><?= $icons[$category] ?> <?= h(MENU_CATEGORIES[$category]) ?></a>
    <?php endforeach; ?>
</nav>

<main class="qr-menu">
    <?php foreach ($groups as $category => $items): ?>
        <h2 id="<?= $category ?>"><?= $icons[$category] ?> <?= h(MENU_CATEGORIES[$category]) ?></h2>
        <div class="menu-grid">
            <?php foreach ($items as $item): ?>
                <?php include 'partials/menu_card.php'; ?>
            <?php endforeach; ?>
        </div>
    <?php endforeach; ?>
</main>

<?php include 'partials/chatbot.php'; ?>
</body>
</html>
