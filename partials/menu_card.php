<?php // One dish card; expects $item from getMenuItems(). Used by menu.php and qr-menu.php ?>
<div class="menu-card">
    <?php if ($item['image_path']): ?>
        <img src="<?= h($item['image_path']) ?>" alt="<?= h($item['name']) ?>" class="menu-photo" loading="lazy">
    <?php endif; ?>
    <h3><?= h($item['name']) ?></h3>
    <?php if ($item['is_vegan']): ?>
        <span class="diet-tag">🌱 vegan</span>
    <?php elseif ($item['is_vegetarian']): ?>
        <span class="diet-tag">🥕 vegetarian</span>
    <?php endif; ?>
    <p><?= h($item['description']) ?></p>
    <?php if ($item['ingredients']): ?>
        <p class="ingredients"><strong>Ingredients:</strong> <?= h(implode(', ', $item['ingredients'])) ?></p>
    <?php endif; ?>
    <p class="allergens <?= $item['allergens_verified'] ? '' : 'unverified' ?>"><?= h(allergenText($item)) ?></p>
    <span class="price"><?= formatPrice($item['price']) ?></span>
</div>
