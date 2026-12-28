<?php include 'partials/header.php'; ?>
<?php
include 'config/db.php';
require_once 'php/menu_repository.php';
require_once 'php/helpers.php';

// Only dishes marked "available" in the admin panel are shown
$groups = groupByCategory(getMenuItems($conn, true));
$icons = ['food' => '🍽️', 'dessert' => '🍰', 'drinks' => '🍹'];
?>

<!-- HERO -->
<section class="hero" style="height: 50vh;">
    <div class="hero-content">
        <h1>Our Menu</h1>
        <p>Discover our delicious food & drinks</p>
    </div>
</section>

<?php foreach ($groups as $category => $items): ?>
<section class="menu-section container">
    <h2 class="section-title"><?= $icons[$category] ?> <?= h(MENU_CATEGORIES[$category]) ?></h2>

    <div class="menu-grid <?= $category === 'drinks' ? 'drinks-grid' : '' ?>">
        <?php foreach ($items as $item): ?>
            <?php include 'partials/menu_card.php'; ?>
        <?php endforeach; ?>
    </div>
</section>
<?php endforeach; ?>

<?php include 'partials/footer.php'; ?>
