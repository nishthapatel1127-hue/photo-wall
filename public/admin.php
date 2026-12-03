<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';

security_headers();
start_session();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid($_POST['csrf'] ?? null)) {
        http_response_code(403);
        exit('Form expired');
    }
    if (isset($_POST['key'])) {
        if (rate_limit('admin', 10, 600) && key_matches('ADMIN_KEY', $_POST['key'])) {
            session_regenerate_id(true);
            $_SESSION['admin'] = true;
        }
    } elseif (!empty($_SESSION['admin'])) {
        delete_photo((int) ($_POST['photo'] ?? 0));
    }
    header('Location: admin.php', true, 303);
    exit;
}
$csrf = '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Photo Wall Moderation</title>
  <link rel="stylesheet" href="assets/style.css">
</head>
<body><main>
  <h1>Moderation</h1>
  <?php if (empty($_SESSION['admin'])): ?>
    <form method="post"><?= $csrf ?>
      <label>Admin key <input type="password" name="key" required></label>
      <button>Sign in</button>
    </form>
  <?php else: ?>
    <?php foreach (query('SELECT p.id, v.name FROM photos p JOIN visitors v ON v.id = p.visitor_id ORDER BY p.id DESC LIMIT 100')->fetchAll() as $row): ?>
      <section>
        <div class="thumbs"><img src="photo.php?id=<?= (int) $row['id'] ?>" alt="Uploaded photo"></div>
        <p><?= e($row['name']) ?></p>
        <form method="post"><?= $csrf ?><input type="hidden" name="photo" value="<?= (int) $row['id'] ?>">
          <button class="danger">Remove photo</button></form>
      </section>
    <?php endforeach ?>
  <?php endif ?>
</main></body>
</html>
