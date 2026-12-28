<?php
require 'php/auth.php';
requireAdmin();
include 'config/db.php';
require 'php/seating.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

// ---------------------------------------------------------------
// Actions (all POST + CSRF token)
// ---------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    $name     = trim($_POST['table_name'] ?? '');
    $capacity = (int)($_POST['capacity'] ?? 0);
    $zone     = trim($_POST['zone'] ?? '');
    $active   = isset($_POST['is_active']) ? 1 : 0;
    $id       = (int)($_POST['table_id'] ?? 0);

    $valid = $name !== '' && mb_strlen($name) <= 20 && $capacity >= 1 && $capacity <= 20
             && $zone !== '' && mb_strlen($zone) <= 50;

    try {
        if ($action === 'add_table' || $action === 'update_table') {
            if (!$valid) {
                flash('Please enter a name (max. 20 characters), a capacity between 1 and 20 and a zone.');
            } elseif ($action === 'add_table') {
                $stmt = $conn->prepare('INSERT INTO RestaurantTables (table_name, capacity, zone, is_active) VALUES (?, ?, ?, 1)');
                $stmt->bind_param('sis', $name, $capacity, $zone);
                $stmt->execute();
                flash("Table $name added.");
            } else {
                $stmt = $conn->prepare('UPDATE RestaurantTables SET table_name = ?, capacity = ?, zone = ?, is_active = ? WHERE table_id = ?');
                $stmt->bind_param('sisii', $name, $capacity, $zone, $active, $id);
                $stmt->execute();
                // A pair is only valid inside one zone: drop pairs that became invalid
                $conn->query("DELETE tc FROM TableCombinations tc
                              JOIN RestaurantTables a ON a.table_id = tc.table_a_id
                              JOIN RestaurantTables b ON b.table_id = tc.table_b_id
                              WHERE a.zone <> b.zone");
                flash("Table $name updated.");
            }
        }

        if ($action === 'delete_table') {
            // Tables that were ever booked are kept for the history (foreign key RESTRICT)
            $stmt = $conn->prepare('SELECT COUNT(*) FROM ReservationTables WHERE table_id = ?');
            $stmt->bind_param('i', $id);
            $stmt->execute();
            if ($stmt->get_result()->fetch_row()[0] > 0) {
                flash('This table has reservations and cannot be deleted. Untick "active" instead.');
            } else {
                $stmt = $conn->prepare('DELETE FROM RestaurantTables WHERE table_id = ?');
                $stmt->bind_param('i', $id);
                $stmt->execute();
                flash('Table deleted.');
            }
        }

        if ($action === 'add_pair' || $action === 'delete_pair') {
            // Always store the smaller id first, so each pair exists only once
            $a = min((int)$_POST['table_a_id'], (int)$_POST['table_b_id']);
            $b = max((int)$_POST['table_a_id'], (int)$_POST['table_b_id']);

            if ($action === 'delete_pair') {
                $stmt = $conn->prepare('DELETE FROM TableCombinations WHERE table_a_id = ? AND table_b_id = ?');
                $stmt->bind_param('ii', $a, $b);
                $stmt->execute();
                flash('Combination removed.');
            } else {
                $stmt = $conn->prepare('SELECT zone FROM RestaurantTables WHERE table_id IN (?, ?)');
                $stmt->bind_param('ii', $a, $b);
                $stmt->execute();
                $zones = array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'zone');
                if ($a === $b) {
                    flash('Please choose two different tables.');
                } elseif (count($zones) !== 2 || $zones[0] !== $zones[1]) {
                    flash('Only tables in the same zone can be combined.');
                } else {
                    $stmt = $conn->prepare('INSERT IGNORE INTO TableCombinations (table_a_id, table_b_id) VALUES (?, ?)');
                    $stmt->bind_param('ii', $a, $b);
                    $stmt->execute();
                    flash('Combination saved.');
                }
            }
        }
    } catch (mysqli_sql_exception $ex) {
        flash($ex->getCode() === 1062 ? 'A table with this name already exists.' : 'Database error – nothing was changed.');
    }

    header('Location: admin_tables.php');
    exit;
}

// ---------------------------------------------------------------
// Data for the page
// ---------------------------------------------------------------
$allTables = [];
$result = $conn->query('SELECT * FROM RestaurantTables ORDER BY zone, table_name');
while ($row = $result->fetch_assoc()) {
    $allTables[(int)$row['table_id']] = $row;
}
$pairs = $conn->query('SELECT table_a_id, table_b_id FROM TableCombinations ORDER BY table_a_id, table_b_id')->fetch_all(MYSQLI_ASSOC);

// Floor overview: which table is occupied at a chosen date and time?
$viewDate = $_GET['date'] ?? date('Y-m-d');
$viewTime = $_GET['time'] ?? '18:00';
if (!DateTime::createFromFormat('Y-m-d', $viewDate) || !in_array($viewTime, timeSlots(), true)) {
    $viewDate = date('Y-m-d');
    $viewTime = '18:00';
}
$occupied = getOccupiedTableIds($conn, $viewDate, $viewTime, 1);   // who sits there at that moment
$zones = [];
foreach ($allTables as $t) {
    $zones[$t['zone']][] = $t;
}

include 'partials/header.php';
include 'partials/admin_nav.php';
?>

<section class="container admin-section">
    <h2 class="section-title" style="text-align:left; margin: 30px 0 10px;">🪑 Tables & Combinations</h2>
    <p>Largest group that can be seated at once: <strong><?= maxGuestsPerReservation($conn) ?> guests</strong>
       (max. <?= MAX_TABLES_COMBINED ?> joined tables, <?= RESERVATION_DURATION ?> minutes per reservation).</p>

    <!-- FLOOR OVERVIEW -->
    <h3 class="admin-subtitle">Floor overview</h3>
    <form method="GET" class="inline-fields">
        <label>Date <input type="date" name="date" value="<?= h($viewDate) ?>"></label>
        <label>Time
            <select name="time">
                <?php foreach (timeSlots() as $slot): ?>
                    <option <?= $slot === $viewTime ? 'selected' : '' ?>><?= $slot ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <button class="btn small primary" type="submit">Show</button>
    </form>
    <div class="floor">
        <?php foreach ($zones as $zone => $tables): ?>
            <div class="floor-zone">
                <h4><?= h($zone) ?></h4>
                <div class="floor-tables">
                    <?php foreach ($tables as $t): $tid = (int)$t['table_id']; ?>
                        <div class="floor-table <?= !$t['is_active'] ? 'inactive' : (isset($occupied[$tid]) ? 'busy' : 'free') ?>">
                            <strong><?= h($t['table_name']) ?></strong>
                            <span><?= (int)$t['capacity'] ?> seats</span>
                            <small><?= !$t['is_active'] ? 'inactive' : (isset($occupied[$tid]) ? 'Reservation #' . $occupied[$tid] : 'free') ?></small>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- TABLE LIST -->
    <h3 class="admin-subtitle">Tables</h3>
    <div class="table-wrap">
    <table class="admin-table">
        <thead><tr><th>Name</th><th>Seats</th><th>Zone</th><th>Active</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($allTables as $t): $f = 'table-form-' . (int)$t['table_id']; ?>
            <tr class="<?= $t['is_active'] ? '' : 'row-muted' ?>">
                <!-- a <form> may not wrap table cells, so every input points to its row form via form="..." -->
                <td><input form="<?= $f ?>" type="text" name="table_name" value="<?= h($t['table_name']) ?>" size="6" maxlength="20" required></td>
                <td><input form="<?= $f ?>" type="number" name="capacity" value="<?= (int)$t['capacity'] ?>" min="1" max="20" style="width:70px" required></td>
                <td><input form="<?= $f ?>" type="text" name="zone" value="<?= h($t['zone']) ?>" size="12" maxlength="50" list="zones" required></td>
                <td><input form="<?= $f ?>" type="checkbox" name="is_active" <?= $t['is_active'] ? 'checked' : '' ?>></td>
                <td class="actions">
                    <form method="POST" id="<?= $f ?>" class="inline-form">
                        <?= csrfField() ?>
                        <input type="hidden" name="table_id" value="<?= (int)$t['table_id'] ?>">
                        <button class="btn small primary" name="action" value="update_table">Save</button>
                        <button class="btn small danger" name="action" value="delete_table"
                                onclick="return confirm('Delete table <?= h($t['table_name']) ?>?');">Delete</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <datalist id="zones">
        <?php foreach (array_keys($zones) as $z): ?><option value="<?= h($z) ?>"><?php endforeach; ?>
    </datalist>

    <form method="POST" class="inline-fields" style="margin-top:15px;">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="add_table">
        <label>Name <input type="text" name="table_name" size="6" maxlength="20" required></label>
        <label>Seats <input type="number" name="capacity" min="1" max="20" value="2" style="width:70px" required></label>
        <label>Zone <input type="text" name="zone" size="12" maxlength="50" list="zones" required></label>
        <button class="btn small primary" type="submit">+ Add table</button>
    </form>

    <!-- COMBINATIONS -->
    <h3 class="admin-subtitle">Tables that can be pushed together</h3>
    <p>Each pair means: these two tables stand next to each other. Larger groups can use chains of pairs
       (e.g. T1–T2 and T2–T3 allow T1+T2+T3).</p>
    <ul class="combo-list">
        <?php foreach ($pairs as $p): ?>
            <li>
                <?= h($allTables[$p['table_a_id']]['table_name']) ?> ↔ <?= h($allTables[$p['table_b_id']]['table_name']) ?>
                <form method="POST" class="inline-form">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="delete_pair">
                    <input type="hidden" name="table_a_id" value="<?= (int)$p['table_a_id'] ?>">
                    <input type="hidden" name="table_b_id" value="<?= (int)$p['table_b_id'] ?>">
                    <button class="btn small danger" title="Remove">✕</button>
                </form>
            </li>
        <?php endforeach; ?>
        <?php if (!$pairs): ?><li><em>No combinations defined</em></li><?php endif; ?>
    </ul>

    <form method="POST" class="inline-fields">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="add_pair">
        <?php foreach (['table_a_id' => 'Table', 'table_b_id' => 'can be joined with'] as $field => $label): ?>
            <label><?= $label ?>
                <select name="<?= $field ?>">
                    <?php foreach ($allTables as $t): ?>
                        <option value="<?= (int)$t['table_id'] ?>"><?= h($t['table_name']) ?> (<?= h($t['zone']) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </label>
        <?php endforeach; ?>
        <button class="btn small primary" type="submit">+ Add combination</button>
    </form>
</section>

<?php include 'partials/footer.php'; ?>
