<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';

security_headers();
start_session();
$unlocked = !empty($_SESSION['display']);
session_write_close(); // do not block other requests from this browser

header('Content-Type: application/json');
if (!$unlocked) {
    http_response_code(403);
    exit(json_encode(['error' => 'locked']));
}
purge_expired(config_int('RETENTION_DAYS', 30));

$after = (int) ($_GET['after'] ?? -1);
$current = (int) ($_GET['current'] ?? 0);
// Read the newest id BEFORE the events: an upload landing between the two queries
// is then picked up by the next poll instead of being skipped.
$latest = $after < 0 ? latest_event_id() : $after;
$events = events_after($after);
$cursor = $events ? end($events)['id'] : $latest;

echo json_encode([
    'cursor' => $cursor,
    'events' => $events,
    // Lets the screen drop a photo that was deleted while showing.
    'currentExists' => $current === 0 || (bool) query('SELECT 1 FROM photos WHERE id = ?', [$current])->fetchColumn(),
]);
