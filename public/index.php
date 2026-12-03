<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';

security_headers();
start_session();
purge_expired(config_int('RETENTION_DAYS', 30));

$maxMb = config_int('MAX_FILE_MB', 8);
$maxFiles = config_int('MAX_FILES_PER_UPLOAD', 5);
$maxPhotos = config_int('MAX_PHOTOS_PER_VISITOR', 30);
$retention = config_int('RETENTION_DAYS', 30);

function set_device_cookie(string $value, int $expires): void
{
    setcookie('visitor', $value, ['expires' => $expires, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => is_https()]);
}

function redirect_with(string $message): never
{
    $_SESSION['message'] = $message;
    header('Location: index.php', true, 303);
    exit;
}

/** Validate every file before anything is saved. */
function read_uploads(int $maxFiles, int $maxMb): array
{
    $files = $_FILES['photos'] ?? null;
    if (!$files || !is_array($files['error']) || $files['error'][0] === UPLOAD_ERR_NO_FILE) {
        throw new InvalidArgumentException('Choose at least one photo.');
    }
    if (count($files['error']) > $maxFiles) {
        throw new InvalidArgumentException("Upload at most $maxFiles photos at a time.");
    }
    $jpegs = [];
    foreach ($files['error'] as $i => $error) {
        $label = 'Photo ' . ($i + 1) . ': ';
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            throw new InvalidArgumentException($label . "The file is larger than $maxMb MB.");
        }
        if ($error !== UPLOAD_ERR_OK || !is_uploaded_file($files['tmp_name'][$i])) {
            throw new InvalidArgumentException($label . 'The upload did not complete. Try again.');
        }
        try {
            $jpegs[] = process_image($files['tmp_name'][$i], $maxMb * 1024 * 1024);
        } catch (InvalidArgumentException $e) {
            throw new InvalidArgumentException($label . $e->getMessage());
        }
    }
    return $jpegs;
}

$visitor = visitor_from_cookie($_COOKIE['visitor'] ?? null);
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // PHP empties $_POST and $_FILES when the whole request exceeds post_max_size.
        if (!$_POST && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
            throw new InvalidArgumentException('The upload was too large. Send fewer or smaller photos.');
        }
        if (!csrf_valid($_POST['csrf'] ?? null)) {
            throw new InvalidArgumentException('Your form expired. Please try again.');
        }
        $action = $_POST['action'] ?? '';

        if ($action === 'upload') {
            if (($_POST['consent'] ?? '') !== 'yes') {
                throw new InvalidArgumentException('You must agree to public display before uploading.');
            }
            if (!rate_limit('upload', 60, 600)) {
                throw new InvalidArgumentException('Too many uploads. Wait a few minutes.');
            }
            $name = $visitor ? $visitor['name'] : clean_name($_POST['name'] ?? null);
            $jpegs = read_uploads($maxFiles, $maxMb);
            if ($visitor) {
                add_photos((int) $visitor['id'], $jpegs, $maxPhotos);
            } else {
                $new = create_visitor($name);
                try {
                    add_photos($new['id'], $jpegs, $maxPhotos);
                } catch (Throwable $e) {
                    delete_visitor($new['id']);
                    throw $e;
                }
                set_device_cookie($new['id'] . '.' . $new['token'], time() + $retention * 86400);
                $_SESSION['new_code'] = $new['code'];
            }
            redirect_with('Uploaded. Look at the screen.');
        } elseif ($action === 'claim') {
            if (!rate_limit('claim', 10, 600)) {
                throw new InvalidArgumentException('Too many attempts. Wait 10 minutes.');
            }
            $claim = claim_by_code((string) ($_POST['code'] ?? ''));
            if (!$claim) {
                throw new InvalidArgumentException('That return code was not found.');
            }
            session_regenerate_id(true);
            set_device_cookie($claim['id'] . '.' . $claim['token'], time() + $retention * 86400);
            redirect_with('Welcome back. Choose "Show my photos" or add new ones.');
        } elseif ($action === 'replay' && $visitor) {
            if (!rate_limit('replay', 5, 300)) {
                throw new InvalidArgumentException('Please wait a few minutes before replaying again.');
            }
            replay_photos((int) $visitor['id']);
            redirect_with('Your photos are queued for the screen.');
        } elseif ($action === 'delete' && $visitor) {
            if (($_POST['confirm'] ?? '') !== 'yes') {
                throw new InvalidArgumentException('Tick the box to confirm deletion.');
            }
            delete_visitor((int) $visitor['id']);
            set_device_cookie('', 1);
            redirect_with('Your name and photos have been deleted.');
        } elseif ($action === 'forget') {
            set_device_cookie('', 1);
            redirect_with('This device has been signed out.');
        } else {
            throw new InvalidArgumentException('Unknown request.');
        }
    } catch (InvalidArgumentException $e) {
        http_response_code(422);
        $error = $e->getMessage();
    }
}

$message = $_SESSION['message'] ?? '';
$newCode = $_SESSION['new_code'] ?? '';
unset($_SESSION['message'], $_SESSION['new_code']);
$count = $visitor ? count(visitor_photos((int) $visitor['id'])) : 0;
$csrf = '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Photo Wall</title>
  <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<main>
  <h1>Photo Wall</h1>
  <?php if ($error): ?><p class="notice error" role="alert"><?= e($error) ?></p><?php endif ?>
  <?php if ($message): ?><p class="notice" role="status"><?= e($message) ?></p><?php endif ?>
  <?php if ($newCode): ?>
    <p class="notice">Your private return code is <strong class="code"><?= e($newCode) ?></strong><br>
    Save it now. It is shown only once and lets you find your photos on another device.</p>
  <?php endif ?>

  <section>
    <h2><?= $visitor ? 'Welcome back, ' . e($visitor['name']) : 'Put your photo on the screen' ?></h2>
    <form method="post" enctype="multipart/form-data">
      <?= $csrf ?><input type="hidden" name="action" value="upload">
      <?php if (!$visitor): ?>
        <label>Your name <input name="name" maxlength="40" required autocomplete="given-name"></label>
      <?php endif ?>
      <label>Photos (JPEG, PNG or WebP; up to <?= $maxFiles ?>, <?= $maxMb ?> MB each)
        <input type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple required></label>
      <label class="check"><input type="checkbox" name="consent" value="yes" required>
        <span>I agree that my name and these photos will be shown on a public screen, now and when I return.
        They are kept for up to <?= $retention ?> days and I can delete them at any time. Everyone pictured has agreed.</span></label>
      <button>Upload and show</button>
    </form>
  </section>

  <?php if ($visitor): ?>
    <section>
      <h2>Your photos (<?= $count ?>)</h2>
      <div class="thumbs">
        <?php foreach (visitor_photos((int) $visitor['id']) as $photo): ?>
          <img src="photo.php?id=<?= (int) $photo['id'] ?>" alt="Your uploaded photo">
        <?php endforeach ?>
      </div>
      <?php foreach (['replay' => 'Show my photos', 'forget' => 'Not you? Sign out', 'delete' => 'Delete my name and photos'] as $action => $label): ?>
        <form method="post">
          <?= $csrf ?><input type="hidden" name="action" value="<?= $action ?>">
          <?php if ($action === 'delete'): ?>
            <label class="check"><input type="checkbox" name="confirm" value="yes" required><span>Yes, delete everything permanently.</span></label>
          <?php endif ?>
          <button class="<?= $action === 'delete' ? 'danger' : 'secondary' ?>"><?= $label ?></button>
        </form>
      <?php endforeach ?>
    </section>
  <?php else: ?>
    <section>
      <h2>Been here before?</h2>
      <form method="post">
        <?= $csrf ?><input type="hidden" name="action" value="claim">
        <label>Return code <input name="code" maxlength="9" placeholder="XXXX-XXXX" required autocomplete="off"></label>
        <button class="secondary">Find my photos</button>
      </form>
    </section>
  <?php endif ?>
</main>
</body>
</html>
