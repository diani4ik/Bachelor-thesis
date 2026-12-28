<?php

include 'config/db.php';
require 'php/send_email.php';
require_once 'php/helpers.php';
require_once 'php/seating.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header('Location: reserve.php');
    exit;
}

// =========================
// 1. Read input (stored as typed; escaped only when it is displayed)
// =========================
$name   = trim($_POST['name'] ?? '');
$email  = trim($_POST['email'] ?? '');
$phone  = trim($_POST['phone'] ?? '');
$date   = $_POST['date'] ?? '';
$time   = $_POST['time'] ?? '';
$guests = (int)($_POST['guests'] ?? 0);
$maxGuests = maxGuestsPerReservation($conn);

// =========================
// 2. Server-side validation
// =========================
$errors = [];
if ($name === '' || mb_strlen($name) > 100) {
    $errors[] = "Please enter your name.";
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $errors[] = "Please enter a valid e-mail address.";
}
if ($phone !== '' && !preg_match('/^\+?[0-9 ()\-]{6,20}$/', $phone)) {
    $errors[] = "Please enter a valid phone number.";
}
$dateObj = DateTime::createFromFormat('Y-m-d', $date);
if (!$dateObj || $dateObj->format('Y-m-d') !== $date || $date < date('Y-m-d')) {
    $errors[] = "Please choose today or a future date.";
}
if (!in_array($time, timeSlots(), true)) {
    $errors[] = "Please choose a valid time.";
} elseif ($date === date('Y-m-d') && toMinutes($time) <= (int)date('G') * 60 + (int)date('i')) {
    $errors[] = "This time has already passed.";
}
if ($guests < 1 || $guests > $maxGuests) {
    $errors[] = "Number of guests must be between 1 and $maxGuests.";
}

// Pre-order: only existing, available dishes with a quantity of 1..20
$items = [];
if (!$errors && !empty($_POST['items']) && is_array($_POST['items'])) {
    $available = $conn->query("SELECT menu_item_id, name FROM MenuItems WHERE is_available = 1");
    $availableNames = [];
    while ($row = $available->fetch_assoc()) {
        $availableNames[(int)$row['menu_item_id']] = $row['name'];
    }
    foreach ($_POST['items'] as $itemId => $qty) {
        $itemId = (int)$itemId;
        $qty = (int)$qty;
        if ($qty <= 0) {
            continue;
        }
        if (!isset($availableNames[$itemId]) || $qty > 20) {
            $errors[] = "One of the selected dishes is not available.";
            break;
        }
        $items[$itemId] = $qty;
    }
}

// =========================
// 3. Find tables and save - inside ONE transaction
// =========================
$seating = null;
$alternatives = [];
if (!$errors) {
    $conn->begin_transaction();
    try {
        // Lock all table rows: if two guests submit at the same moment, the second
        // request waits here until the first one is committed. So the same table
        // can never be given to two overlapping reservations.
        $conn->query("SELECT table_id FROM RestaurantTables FOR UPDATE");

        $seating = findTablesForReservation($conn, $date, $time, $guests);

        if ($seating === null) {
            $conn->rollback();
            $errors[] = "Sorry, there is no free table for $guests guests at $time.";
            $alternatives = suggestAlternativeSlots($conn, $date, $time, $guests);
        } else {
            // Customer
            $stmt = $conn->prepare("INSERT INTO Customers (name, email, phone) VALUES (?, ?, ?)");
            $stmt->bind_param("sss", $name, $email, $phone);
            $stmt->execute();
            $customer_id = $stmt->insert_id;
            $stmt->close();

            // Reservation
            $duration = RESERVATION_DURATION;
            $stmt = $conn->prepare("
                INSERT INTO Reservations (customer_id, reservation_date, reservation_time, guests, duration_minutes)
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmt->bind_param("issii", $customer_id, $date, $time, $guests, $duration);
            $stmt->execute();
            $reservation_id = $stmt->insert_id;
            $stmt->close();

            // Assigned table(s)
            $stmt = $conn->prepare("INSERT INTO ReservationTables (reservation_id, table_id) VALUES (?, ?)");
            foreach ($seating['tables'] as $table) {
                $tableId = (int)$table['table_id'];
                $stmt->bind_param("ii", $reservation_id, $tableId);
                $stmt->execute();
            }
            $stmt->close();

            // Pre-order (only if dishes were selected)
            if ($items) {
                $stmt = $conn->prepare("INSERT INTO Orders (reservation_id) VALUES (?)");
                $stmt->bind_param("i", $reservation_id);
                $stmt->execute();
                $order_id = $stmt->insert_id;
                $stmt->close();

                $stmt = $conn->prepare("INSERT INTO OrderItems (order_id, menu_item_id, quantity) VALUES (?, ?, ?)");
                foreach ($items as $itemId => $qty) {
                    $stmt->bind_param("iii", $order_id, $itemId, $qty);
                    $stmt->execute();
                }
                $stmt->close();
            }

            $conn->commit();
        }
    } catch (mysqli_sql_exception $ex) {
        $conn->rollback();
        error_log('Reservation failed: ' . $ex->getMessage());
        $errors[] = "The reservation could not be saved. Please try again.";
    }
}

// =========================
// 4. Error page (with alternative times)
// =========================
if ($errors) {
    include 'partials/header.php';
    ?>
    <section class="container" style="padding: 50px 0;">
        <div class="error-card">
            <h2>❌ Reservation failed</h2>
            <ul>
                <?php foreach ($errors as $err): ?>
                    <li><?= h($err) ?></li>
                <?php endforeach; ?>
            </ul>
            <?php if ($alternatives): ?>
                <p><strong>Free times on <?= h($date) ?> for <?= (int)$guests ?> guests:</strong></p>
                <div class="alt-slots">
                    <?php foreach ($alternatives as $slot): ?>
                        <span class="btn small secondary"><?= h($slot) ?></span>
                    <?php endforeach; ?>
                </div>
            <?php elseif ($seating === null && !array_filter($errors, fn($e) => !str_starts_with($e, 'Sorry'))): ?>
                <p>Unfortunately the whole day is fully booked for this group size. Please choose another date.</p>
            <?php endif; ?>
            <a href="reserve.php" class="btn primary">← Back</a>
        </div>
    </section>
    <?php
    include 'partials/footer.php';
    exit;
}

// =========================
// 5. E-mails (after commit; a mail problem never cancels the reservation)
// =========================
$orderedItems = [];
if ($items) {
    $names = $conn->query("SELECT menu_item_id, name FROM MenuItems");
    $byId = [];
    while ($row = $names->fetch_assoc()) {
        $byId[(int)$row['menu_item_id']] = $row['name'];
    }
    foreach ($items as $itemId => $qty) {
        $orderedItems[] = $byId[$itemId] . " (x" . $qty . ")";
    }
}
$tableText = tableNames($seating['tables']);
$mailConfig = require 'config/mail.php';

$emailSent = sendConfirmationEmail($email, $name, $date, $time, $guests, $orderedItems, $tableText);
sendAdminNotification($mailConfig['admin_email'], $name, $email, $phone, $date, $time, $guests, $orderedItems, $tableText);

// =========================
// 6. Confirmation page
// =========================
include 'partials/header.php';
?>

<!-- HERO -->
<section class="hero" style="height: 40vh;">
    <div class="hero-content">
        <h1>Reservation Confirmed</h1>
        <p>We look forward to welcoming you!</p>
    </div>
</section>

<!-- CONTENT -->
<section class="container" style="padding: 50px 0;">

    <div class="success-card">

        <h2>✅ Your reservation was successful</h2>

        <p><strong>Name:</strong> <?= h($name) ?></p>
        <p><strong>Date:</strong> <?= h($date) ?></p>
        <p><strong>Time:</strong> <?= h($time) ?></p>
        <p><strong>Guests:</strong> <?= (int)$guests ?></p>
        <p><strong>Table(s):</strong> <?= h($tableText) ?>
            <?php if (count($seating['tables']) > 1): ?>
                <em>(tables will be joined for your group)</em>
            <?php endif; ?>
        </p>

        <?php if (!empty($orderedItems)): ?>
            <h3>🍽️ Pre-ordered items:</h3>
            <ul>
                <?php foreach ($orderedItems as $item): ?>
                    <li><?= h($item) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <?php if ($emailSent): ?>
            <p class="success-msg">📧 A confirmation email has been sent.</p>
        <?php else: ?>
            <p class="error-msg">⚠️ Reservation saved, but the confirmation email could not be sent.</p>
        <?php endif; ?>

        <div class="success-actions">
            <a href="index.php" class="btn primary">Back to Home</a>
            <a href="menu.php" class="btn secondary">View Menu</a>
        </div>

    </div>

</section>

<?php include 'partials/footer.php'; ?>
