<?php
// =====================================================================
// Guest seating: assigns one table or several combinable tables
// to a reservation, without double-booking any table.
//
// Idea in short:
//  1. Find all tables that are FREE for the whole requested time window
//     (no other reservation on that table overlaps in time).
//  2. Build all groups of free tables that can physically be joined
//     (they must be connected through "can be combined" pairs, same zone).
//     A single table is also a "group" of size 1.
//  3. Keep the groups with enough seats and choose the best one:
//       a) fewest empty seats   (do not waste a 6-seat table on 2 guests)
//       b) fewest tables        (less furniture to move)
//       c) lowest table ids     (deterministic result)
// =====================================================================

const RESERVATION_DURATION = 120;   // minutes a table is blocked per reservation
const FIRST_SLOT_HOUR      = 11;    // restaurant opens 11:00
const LAST_SLOT_HOUR       = 21;    // last reservation 21:00
const MAX_TABLES_COMBINED  = 4;     // never push more than 4 tables together

/** "18:30" or "18:30:00" -> 1110 (minutes since midnight) */
function toMinutes(string $time): int
{
    [$h, $m] = array_map('intval', explode(':', $time));
    return $h * 60 + $m;
}

/** All bookable time slots, e.g. ["11:00", "12:00", ..., "21:00"] */
function timeSlots(): array
{
    $slots = [];
    for ($h = FIRST_SLOT_HOUR; $h <= LAST_SLOT_HOUR; $h++) {
        $slots[] = sprintf('%02d:00', $h);
    }
    return $slots;
}

/** Active tables as [table_id => row] */
function getActiveTables(mysqli $conn): array
{
    $tables = [];
    $result = $conn->query('SELECT * FROM RestaurantTables WHERE is_active = 1 ORDER BY table_id');
    while ($row = $result->fetch_assoc()) {
        $tables[(int)$row['table_id']] = $row;
    }
    return $tables;
}

/**
 * Neighbour list built from TableCombinations: [table_id => [neighbour ids]].
 * Only active tables in the same zone count as combinable.
 */
function getAdjacency(mysqli $conn, array $tables): array
{
    $adj = array_fill_keys(array_keys($tables), []);
    $result = $conn->query('SELECT table_a_id, table_b_id FROM TableCombinations');
    while ($row = $result->fetch_assoc()) {
        $a = (int)$row['table_a_id'];
        $b = (int)$row['table_b_id'];
        if (isset($tables[$a], $tables[$b]) && $tables[$a]['zone'] === $tables[$b]['zone']) {
            $adj[$a][] = $b;
            $adj[$b][] = $a;
        }
    }
    return $adj;
}

/**
 * IDs of tables that are already taken by another reservation whose
 * time window overlaps [time, time + duration) on the given date.
 * Two windows overlap when:  startA < endB  AND  startB < endA
 */
function getOccupiedTableIds(mysqli $conn, string $date, string $time, int $duration, ?int $ignoreReservationId = null): array
{
    $stmt = $conn->prepare('SELECT r.reservation_id, r.reservation_time, r.duration_minutes, rt.table_id
                            FROM Reservations r
                            JOIN ReservationTables rt ON rt.reservation_id = r.reservation_id
                            WHERE r.reservation_date = ?');
    $stmt->bind_param('s', $date);
    $stmt->execute();
    $result = $stmt->get_result();

    $newStart = toMinutes($time);
    $newEnd   = $newStart + $duration;
    $occupied = [];
    while ($row = $result->fetch_assoc()) {
        if ($ignoreReservationId !== null && (int)$row['reservation_id'] === $ignoreReservationId) {
            continue;
        }
        $start = toMinutes($row['reservation_time']);
        $end   = $start + (int)$row['duration_minutes'];
        if ($start < $newEnd && $newStart < $end) {
            $occupied[(int)$row['table_id']] = (int)$row['reservation_id'];
        }
    }
    $stmt->close();
    return $occupied;   // [table_id => reservation_id that blocks it]
}

/**
 * All connected groups of the given free tables with 1..$maxSize tables.
 * Groups grow one neighbour at a time, so every group is physically joinable.
 * Returned as sorted id lists, each group only once.
 */
function connectedGroups(array $freeIds, array $adj, int $maxSize): array
{
    $free = array_flip($freeIds);
    $groups = [];
    $queue = [];
    foreach ($freeIds as $id) {
        $groups[(string)$id] = [$id];
        $queue[] = [$id];
    }
    while ($queue) {
        $group = array_shift($queue);
        if (count($group) >= $maxSize) {
            continue;
        }
        foreach ($group as $member) {
            foreach ($adj[$member] ?? [] as $neighbour) {
                if (!isset($free[$neighbour]) || in_array($neighbour, $group, true)) {
                    continue;
                }
                $bigger = array_merge($group, [$neighbour]);
                sort($bigger);
                $key = implode(',', $bigger);
                if (!isset($groups[$key])) {     // seen before -> skip (avoids duplicates)
                    $groups[$key] = $bigger;
                    $queue[] = $bigger;
                }
            }
        }
    }
    return array_values($groups);
}

/**
 * Main function: finds the best table(s) for a new reservation.
 * Returns ['tables' => [table rows], 'seats' => int] or null if nothing fits.
 */
function findTablesForReservation(mysqli $conn, string $date, string $time, int $guests, int $duration = RESERVATION_DURATION, ?int $ignoreReservationId = null): ?array
{
    $tables   = getActiveTables($conn);
    $adj      = getAdjacency($conn, $tables);
    $occupied = getOccupiedTableIds($conn, $date, $time, $duration, $ignoreReservationId);
    $freeIds  = array_values(array_diff(array_keys($tables), array_keys($occupied)));

    $best = null;
    foreach (connectedGroups($freeIds, $adj, MAX_TABLES_COMBINED) as $group) {
        $seats = array_sum(array_map(fn($id) => (int)$tables[$id]['capacity'], $group));
        if ($seats < $guests) {
            continue;                                   // not enough seats
        }
        $score = [$seats - $guests, count($group), implode(',', $group)];   // a) b) c) from the top
        if ($best === null || $score < $best['score']) {
            $best = ['score' => $score, 'group' => $group, 'seats' => $seats];
        }
    }
    if ($best === null) {
        return null;
    }
    return [
        'tables' => array_map(fn($id) => $tables[$id], $best['group']),
        'seats'  => $best['seats'],
    ];
}

/** Largest number of guests the restaurant can seat at once (biggest joinable group) */
function maxGuestsPerReservation(mysqli $conn): int
{
    $tables = getActiveTables($conn);
    $max = 0;
    foreach (connectedGroups(array_keys($tables), getAdjacency($conn, $tables), MAX_TABLES_COMBINED) as $group) {
        $max = max($max, array_sum(array_map(fn($id) => (int)$tables[$id]['capacity'], $group)));
    }
    return $max;
}

/** For each slot of a day: can a group of $guests still be seated? ["11:00" => true, ...] */
function slotAvailability(mysqli $conn, string $date, int $guests): array
{
    $result = [];
    $isToday = $date === date('Y-m-d');
    $nowMinutes = (int)date('G') * 60 + (int)date('i');
    foreach (timeSlots() as $slot) {
        if ($isToday && toMinutes($slot) <= $nowMinutes) {
            $result[$slot] = false;                     // slot already in the past
            continue;
        }
        $result[$slot] = findTablesForReservation($conn, $date, $slot, $guests) !== null;
    }
    return $result;
}

/** Up to $limit free slots on the same day, closest to the wanted time first */
function suggestAlternativeSlots(mysqli $conn, string $date, string $time, int $guests, int $limit = 3): array
{
    $free = array_keys(array_filter(slotAvailability($conn, $date, $guests)));
    usort($free, fn($a, $b) => abs(toMinutes($a) - toMinutes($time)) <=> abs(toMinutes($b) - toMinutes($time)));
    return array_slice($free, 0, $limit);
}

/** "T1 + T2 + T3" */
function tableNames(array $tables): string
{
    return implode(' + ', array_map(fn($t) => $t['table_name'], $tables));
}
