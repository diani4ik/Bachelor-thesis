<?php
// Returns for every time slot of a day whether a group of the given size
// can still be seated, e.g. {"11:00": true, "12:00": false, ...}
include 'config/db.php';
require 'php/seating.php';

header('Content-Type: application/json');

$date   = $_GET['date'] ?? '';
$guests = (int)($_GET['guests'] ?? 2);

$dateObj = DateTime::createFromFormat('Y-m-d', $date);
if (!$dateObj || $dateObj->format('Y-m-d') !== $date || $guests < 1) {
    echo json_encode(new stdClass());
    exit;
}

echo json_encode(slotAvailability($conn, $date, $guests));
