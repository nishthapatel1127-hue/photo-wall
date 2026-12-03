<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';

security_headers();
start_session();

$photo = query('SELECT * FROM photos WHERE id = ?', [(int) ($_GET['id'] ?? 0)])->fetch();
$visitor = visitor_from_cookie($_COOKIE['visitor'] ?? null);
$allowed = !empty($_SESSION['display']) || !empty($_SESSION['admin'])
    || ($photo && $visitor && (int) $visitor['id'] === (int) $photo['visitor_id']);
$path = $photo ? storage_dir() . '/photos/' . $photo['filename'] : '';

// Same response for "missing" and "not yours", so ids cannot be probed.
if (!$allowed || !$photo || !is_file($path)) {
    http_response_code(404);
    exit('Not found');
}
header('Content-Type: image/jpeg');
header('Content-Length: ' . filesize($path));
readfile($path);
