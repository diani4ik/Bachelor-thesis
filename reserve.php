<?php include 'partials/header.php'; ?>

<?php
include 'config/db.php';
require_once 'php/menu_repository.php';
require_once 'php/helpers.php';
require_once 'php/seating.php';
// Only available dishes can be pre-ordered
$menuItems = getMenuItems($conn, true);
// Largest group the restaurant can seat (tables can be joined)
$maxGuests = maxGuestsPerReservation($conn);
?>

<section class="hero" style="height: 50vh;">
    <div class="hero-content">
        <h1>Reserve a Table</h1>
        <p>Book your table and pre-order your favorite dishes</p>
    </div>
</section>

<section class="reservation-section container">

    <form action="success.php" method="POST" class="reservation-form">

        <h2>📅 Reservation</h2>

        <div class="form-grid">
            <input type="text" name="name" placeholder="Name" required>
            <input type="email" name="email" placeholder="Email" required>
            <input type="text" name="phone" placeholder="Phone">

            <input type="date" name="date" required>

            <!-- TIME (wird per JS generiert!) -->
            <select name="time" required id="timeSelect">
                <option value="">Select Time</option>
            </select>

            <div id="availabilityInfo"></div>

            <input type="number" name="guests" placeholder="Guests (max. <?= $maxGuests ?>)" min="1" max="<?= $maxGuests ?>" required>
        </div>

        <h3>🍽️ Pre-order dishes</h3>

        <div class="menu-checkboxes">
            <?php foreach ($menuItems as $row): ?>
                <div class="menu-item-order">
                    <label><?= h($row['name']) ?> <small>(<?= formatPrice($row['price']) ?>)</small></label>
                    <input 
                        type="number" 
                        name="items[<?= (int)$row['menu_item_id'] ?>]" 
                        min="0" 
                        max="20"
                        value="0"
                    >
                </div>
            <?php endforeach; ?>
        </div>

        <button type="submit" class="btn primary">Reserve Now</button>

    </form>

</section>


<?php include 'partials/footer.php'; ?>