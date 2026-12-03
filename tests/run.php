<?php
// Usage: php tests/run.php   (no Composer needed)
declare(strict_types=1);

$tmp = sys_get_temp_dir() . '/slideshow-test-' . bin2hex(random_bytes(4));
mkdir($tmp);
$settings = ['STORAGE_DIR' => "$tmp/storage", 'DISPLAY_KEY' => 'test-display', 'ADMIN_KEY' => 'test-admin',
    'MAX_FILE_MB' => '1', 'MAX_FILES_PER_UPLOAD' => '3', 'MAX_PHOTOS_PER_VISITOR' => '5', 'RETENTION_DAYS' => '30'];
foreach ($settings as $k => $v) {
    putenv("$k=$v");
}
require dirname(__DIR__) . '/src/bootstrap.php';

$passed = $failed = 0;
function check(string $name, bool $ok): void
{
    global $passed, $failed;
    $ok ? $passed++ : $failed++;
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
}
function rejects(callable $work): bool
{
    try {
        $work();
    } catch (InvalidArgumentException) {
        return true;
    }
    return false;
}
function make_image(string $path, int $w, int $h, string $type = 'jpeg'): string
{
    $image = imagecreatetruecolor($w, $h);
    ("image$type")($image, $path);
    return $path;
}

echo "-- validation\n";
$jpg = make_image("$tmp/a.jpg", 40, 20);
$png = make_image("$tmp/a.png", 3000, 1000, 'png');
check('accepts JPEG', str_starts_with(process_image($jpg, 1 << 20), "\xFF\xD8"));
$size = getimagesizefromstring(process_image($png, 1 << 20));
check('converts PNG and downscales to 1920', $size[0] === 1920 && $size['mime'] === 'image/jpeg');
file_put_contents("$tmp/fake.jpg", '<?php echo 1;');
check('rejects script renamed .jpg', rejects(fn () => process_image("$tmp/fake.jpg", 1 << 20)));
check('rejects GIF', rejects(fn () => process_image(make_image("$tmp/a.gif", 5, 5, 'gif'), 1 << 20)));
check('rejects oversize file', rejects(fn () => process_image($jpg, 10)));
touch("$tmp/empty");
check('rejects empty file', rejects(fn () => process_image("$tmp/empty", 100)));
file_put_contents("$tmp/cut.png", substr(file_get_contents($png), 0, 40));
check('rejects truncated image', rejects(fn () => process_image("$tmp/cut.png", 1 << 20)));
$ihdr = 'IHDR' . pack('NN', 30000, 30000) . "\x08\x02\x00\x00\x00";
file_put_contents("$tmp/bomb.png", "\x89PNG\r\n\x1a\n" . pack('N', 13) . $ihdr . pack('N', crc32($ihdr)));
check('rejects huge dimensions', rejects(fn () => process_image("$tmp/bomb.png", 1 << 20)));

// JPEG with EXIF orientation 6 (rotate 90 degrees) and a marker standing in for private metadata.
$tiff = "II*\0" . pack('V', 8) . pack('v', 1) . pack('vvVV', 0x0112, 3, 1, 6) . pack('V', 0) . 'SECRET-GPS';
$app1 = "Exif\0\0" . $tiff;
$raw = file_get_contents($jpg);
file_put_contents("$tmp/exif.jpg", substr($raw, 0, 2) . "\xFF\xE1" . pack('n', strlen($app1) + 2) . $app1 . substr($raw, 2));
$out = process_image("$tmp/exif.jpg", 1 << 20);
$size = getimagesizefromstring($out);
check('applies EXIF rotation', $size[0] === 20 && $size[1] === 40);
check('strips metadata', !str_contains($out, 'SECRET-GPS') && !str_contains($out, 'Exif'));

echo "-- identity and queue\n";
check('blank name rejected', rejects(fn () => clean_name('   ')));
check('long name rejected', rejects(fn () => clean_name(str_repeat('a', 41))));
$a = create_visitor('Asha');
$b = create_visitor('Asha');
check('same name gives separate visitors', $a['id'] !== $b['id']);
check('cookie identifies visitor', (int) visitor_from_cookie("{$a['id']}.{$a['token']}")['id'] === $a['id']);
check('forged cookie rejected', visitor_from_cookie("{$b['id']}.{$a['token']}") === null);
$jpeg = process_image($jpg, 1 << 20);
add_photos($a['id'], [$jpeg], 5);
$mark = latest_event_id();
add_photos($a['id'], [$jpeg], 5);
$events = events_after($mark);
check('return visit queues new then previous', array_column($events, 'isNew') === [true, false]);
check('over quota rejected', rejects(fn () => add_photos($a['id'], array_fill(0, 4, $jpeg), 5)));
check('rejected batch leaves no files', count(glob(storage_dir() . '/photos/*.jpg')) === 2);
$claim = claim_by_code(strtolower(str_replace('-', ' ', $a['code'])));
check('return code works, forgiving of format', $claim !== null && $claim['id'] === $a['id']);
check('claim revokes old cookie', visitor_from_cookie("{$a['id']}.{$a['token']}") === null);
check('wrong code rejected', claim_by_code('AAAA-AAAA') === null);
check('placeholder key never unlocks', (putenv('DISPLAY_KEY=change-me-x') && !key_matches('DISPLAY_KEY', 'change-me-x')));
putenv('DISPLAY_KEY=test-display');

echo "-- deletion and retention\n";
query('UPDATE photos SET created_at = 0 WHERE id = (SELECT MIN(id) FROM photos)');
purge_expired(30);
check('expired photo purged', count(visitor_photos($a['id'])) === 1);
delete_visitor($a['id']);
check('delete removes files and queue', glob(storage_dir() . '/photos/*.jpg') === [] && events_after(0) === []);

echo "-- HTTP end to end\n";
$port = random_int(20000, 40000);
$base = "http://127.0.0.1:$port";
$server = proc_open(
    [PHP_BINARY, '-d', 'upload_max_filesize=1M', '-d', 'post_max_size=4M', '-S', "127.0.0.1:$port", '-t', dirname(__DIR__) . '/public'],
    [1 => ['file', "$tmp/server.log", 'a'], 2 => ['file', "$tmp/server.log", 'a']],
    $pipes,
    null,
    getenv() + ['PHP_CLI_SERVER_WORKERS' => '6']
);
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) {
    usleep(100000);
}

function client(string $url, string $jar, ?array $post = null): CurlHandle
{
    $c = curl_init($url);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $jar, CURLOPT_COOKIEJAR => $jar, CURLOPT_TIMEOUT => 30]);
    if ($post !== null) {
        curl_setopt($c, CURLOPT_POSTFIELDS, $post);
    }
    return $c;
}
/** @return array{int,string} */
function http(string $url, string $jar, ?array $post = null): array
{
    $c = client($url, $jar, $post);
    $body = (string) curl_exec($c);
    $status = curl_getinfo($c, CURLINFO_RESPONSE_CODE);
    unset($c); // writes the cookie jar
    return [$status, $body];
}
function token(string $html): string
{
    preg_match('/name="csrf" value="([a-f0-9]+)"/', $html, $m);
    return $m[1] ?? '';
}
function upload_form(string $csrf, string $file, string $name = 'Ravi'): array
{
    return ['csrf' => $csrf, 'action' => 'upload', 'name' => $name, 'consent' => 'yes', 'photos[0]' => new CURLFile($file)];
}

$jar = "$tmp/visitor.jar";
$screen = "$tmp/screen.jar";
$csrf = token(http("$base/index.php", $jar)[1]);
check('feed is locked without key', http("$base/feed.php", $screen)[0] === 403);
$noConsent = upload_form($csrf, $jpg);
unset($noConsent['consent']);
check('upload without consent refused', http("$base/index.php", $jar, $noConsent)[0] === 422);
check('upload without CSRF token refused', http("$base/index.php", $jar, upload_form('bad', $jpg))[0] === 422);
file_put_contents("$tmp/big.jpg", str_repeat('x', 2 << 20));
[$status, $body] = http("$base/index.php", $jar, upload_form($csrf, "$tmp/big.jpg"));
check('file over PHP limit gives clear error', $status === 422 && str_contains($body, 'larger than'));
file_put_contents("$tmp/huge.jpg", str_repeat('x', 5 << 20));
[$status, $body] = http("$base/index.php", $jar, upload_form($csrf, "$tmp/huge.jpg"));
check('request over post_max_size gives clear error', str_contains($body, 'upload was too large'));
check('valid upload redirects', http("$base/index.php", $jar, upload_form($csrf, $jpg, '<b>Ravi</b>'))[0] === 303);
$home = http("$base/index.php", $jar)[1];
check('shows return code and escapes name', str_contains($home, 'return code is') && str_contains($home, '&lt;b&gt;Ravi'));
http("$base/display.php", $screen, ['key' => 'test-display']);
$feed = json_decode(http("$base/feed.php?after=-1", $screen)[1], true);
check('upload reaches the display feed', count($feed['events'] ?? []) === 1);
$photo = "$base/photo.php?id=" . ($feed['events'][0]['photo'] ?? 0);
check('screen can load photo', http($photo, $screen)[0] === 200);
check('owner can load photo', http($photo, $jar)[0] === 200);
check('stranger cannot load photo', http($photo, "$tmp/stranger.jar")[0] === 404);

echo "-- concurrent uploads\n";
$before = latest_event_id();
$multi = curl_multi_init();
$handles = [];
for ($i = 0; $i < 12; $i++) {
    $j = "$tmp/c$i.jar";
    $t = token(http("$base/index.php", $j)[1]);
    $handles[$i] = client("$base/index.php", $j, upload_form($t, $jpg, "Guest $i"));
    curl_multi_add_handle($multi, $handles[$i]);
}
do {
    curl_multi_exec($multi, $running);
    curl_multi_select($multi);
} while ($running);
$codes = array_map(fn ($h) => curl_getinfo($h, CURLINFO_RESPONSE_CODE), $handles);
check('12 simultaneous uploads all succeed', $codes === array_fill(0, 12, 303));
$events = events_after($before);
check('each is queued exactly once', count($events) === 12 && count(array_unique(array_column($events, 'photo'))) === 12);

$t = token(http("$base/index.php", $jar)[1]);
check('delete needs confirmation', http("$base/index.php", $jar, ['csrf' => $t, 'action' => 'delete'])[0] === 422);
check('confirmed delete succeeds', http("$base/index.php", $jar, ['csrf' => $t, 'action' => 'delete', 'confirm' => 'yes'])[0] === 303);
check('deleted photo is gone from screen', http($photo, $screen)[0] === 404);

proc_terminate($server);
echo "\n$passed passed, $failed failed\n";
exit($failed ? 1 : 0);
