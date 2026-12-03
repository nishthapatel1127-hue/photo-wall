<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';

security_headers();
start_session();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (rate_limit('display', 10, 600) && key_matches('DISPLAY_KEY', $_POST['key'] ?? null)) {
        session_regenerate_id(true);
        $_SESSION['display'] = true;
        header('Location: display.php', true, 303);
        exit;
    }
    http_response_code(403);
}
$unlocked = !empty($_SESSION['display']);
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Photo Wall Screen</title>
  <link rel="stylesheet" href="assets/style.css">
</head>
<?php if (!$unlocked): ?>
<body><main>
  <h1>Unlock this screen</h1>
  <form method="post">
    <label>Display key <input type="password" name="key" required></label>
    <button>Unlock</button>
  </form>
</main></body>
<?php else: ?>
<body class="screen" data-seconds="<?= config_int('SLIDE_SECONDS', 6) ?>">
  <p id="idle">Waiting for photos…</p>
  <img id="slide" alt="" hidden>
  <p id="caption" hidden></p>
  <script src="assets/display.js"></script>
</body>
<?php endif ?>
</html>
