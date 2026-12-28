<?php
require 'php/auth.php';
include 'config/db.php';

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    $stmt = $conn->prepare('SELECT admin_id, password_hash FROM Admins WHERE username = ?');
    $stmt->bind_param('s', $username);
    $stmt->execute();
    $admin = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    // password_verify compares against the bcrypt hash; the plain password is never stored
    if ($admin && password_verify($password, $admin['password_hash'])) {
        session_regenerate_id(true);   // prevents session fixation
        $_SESSION['admin_id'] = $admin['admin_id'];
        $_SESSION['admin_name'] = $username;
        header('Location: admin.php');
        exit;
    }
    $error = 'Wrong username or password.';
}

include 'partials/header.php';
?>

<section class="container" style="padding: 60px 0; max-width: 420px;">
    <form method="POST" class="reservation-form admin-form">
        <h2>🔒 Admin Login</h2>
        <?= csrfField() ?>
        <?php if ($error): ?>
            <p class="error-msg"><?= h($error) ?></p>
        <?php endif; ?>
        <label>Username
            <input type="text" name="username" required autofocus>
        </label>
        <label>Password
            <input type="password" name="password" required>
        </label>
        <button type="submit" class="btn primary">Log in</button>
    </form>
</section>

<?php include 'partials/footer.php'; ?>
