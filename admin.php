<?php
require 'php/auth.php';
requireAdmin();
include 'config/db.php';
include 'partials/header.php';
include 'partials/admin_nav.php';

// Reservations + Customers
$sql = "
SELECT 
    r.reservation_id,
    c.name,
    c.email,
    c.phone,
    r.reservation_date,
    r.reservation_time,
    r.guests,
    GROUP_CONCAT(t.table_name ORDER BY t.table_name SEPARATOR ' + ') AS tables
FROM Reservations r
JOIN Customers c ON r.customer_id = c.customer_id
LEFT JOIN ReservationTables rt ON rt.reservation_id = r.reservation_id
LEFT JOIN RestaurantTables t ON t.table_id = rt.table_id
GROUP BY r.reservation_id, c.name, c.email, c.phone, r.reservation_date, r.reservation_time, r.guests
ORDER BY r.reservation_date, r.reservation_time
";

$result = $conn->query($sql);
?>

<!-- HERO -->
<section class="hero" style="height: 40vh;">
    <div class="hero-content">
        <h1>Admin Dashboard</h1>
        <p>Overview of all reservations and orders</p>
    </div>
</section>

<!-- CONTENT -->
<section class="container" style="padding: 50px 0;">

    <h2 class="section-title">📊 Reservations</h2>

    <div class="admin-grid">

        <?php while($row = $result->fetch_assoc()): ?>

        <div class="admin-card">

            <h3>Reservation #<?= $row['reservation_id'] ?></h3>

            <p><strong>Name:</strong> <?= htmlspecialchars($row['name']) ?></p>
            <p><strong>Email:</strong> <?= htmlspecialchars($row['email']) ?></p>
            <p><strong>Phone:</strong> <?= htmlspecialchars($row['phone']) ?></p>

            <p><strong>Date:</strong> <?= $row['reservation_date'] ?></p>
            <p><strong>Time:</strong> <?= $row['reservation_time'] ?></p>
            <p><strong>Guests:</strong> <?= $row['guests'] ?></p>
            <p><strong>Table(s):</strong> <?= $row['tables'] ? h($row['tables']) : '<em>not assigned</em>' ?></p>

            <h4>🍽️ Orders</h4>

            <div class="orders">
                <?php
                $res_id = (int)$row['reservation_id'];

                $orderSql = "
                SELECT m.name, oi.quantity
                FROM Orders o
                JOIN OrderItems oi ON o.order_id = oi.order_id
                JOIN MenuItems m ON oi.menu_item_id = m.menu_item_id
                WHERE o.reservation_id = $res_id
                ";

                $orders = $conn->query($orderSql);

                if ($orders && $orders->num_rows > 0) {
                    while($item = $orders->fetch_assoc()) {
                        echo "• " . htmlspecialchars($item['name']) . " (x" . $item['quantity'] . ")<br>";
                    }
                } else {
                    echo "<em>No pre-orders</em>";
                }
                ?>
            </div>

        </div>

        <?php endwhile; ?>

    </div>

</section>

<?php include 'partials/footer.php'; ?>