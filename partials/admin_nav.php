<?php $admin_page = basename($_SERVER['PHP_SELF']); ?>
<nav class="admin-nav container">
    <a href="admin.php" class="<?= $admin_page === 'admin.php' ? 'active' : '' ?>">📊 Reservations</a>
    <a href="admin_menu.php" class="<?= in_array($admin_page, ['admin_menu.php', 'admin_menu_edit.php']) ? 'active' : '' ?>">🍽️ Menu</a>
    <a href="admin_tables.php" class="<?= $admin_page === 'admin_tables.php' ? 'active' : '' ?>">🪑 Tables</a>
    <a href="admin_qr.php" class="<?= $admin_page === 'admin_qr.php' ? 'active' : '' ?>">🔳 QR Code</a>
    <span class="admin-user">Logged in as <?= h($_SESSION['admin_name'] ?? '') ?> · <a href="admin_logout.php">Log out</a></span>
</nav>
<?php if ($msg = flash()): ?>
    <div class="container"><p class="flash-msg"><?= h($msg) ?></p></div>
<?php endif; ?>
