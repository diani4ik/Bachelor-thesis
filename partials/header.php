<?php
// Optional: detect current page for active nav
$current_page = basename($_SERVER['PHP_SELF']);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Restaurant Website</title>

    <!-- CSS -->
    <link rel="stylesheet" href="css/style.css">

    <!-- JavaScript -->
    <script src="js/main.js" defer></script>
    <script src="js/validation.js" defer></script>
    <script src="js/reservation.js?v=4" defer></script>
    <script src="js/menu.js" defer></script>

</head>
<body>

<header class="navbar">
    <div class="container">

        <!-- Logo -->
        <div class="logo">
            <a href="index.php">🍽️ Restaurant</a>
        </div>

        <!-- Navigation -->
        <nav>
            <ul class="nav-links">
                <li>
                    <a href="index.php" class="<?= $current_page == 'index.php' ? 'active' : '' ?>">
                        Home
                    </a>
                </li>
                <li>
                    <a href="menu.php" class="<?= $current_page == 'menu.php' ? 'active' : '' ?>">
                        Menu
                    </a>
                </li>
                <li>
                    <a href="reserve.php" class="<?= $current_page == 'reserve.php' ? 'active' : '' ?>">
                        Reservation
                    </a>
                </li>
            </ul>
        </nav>

    </div>
</header>

<main>