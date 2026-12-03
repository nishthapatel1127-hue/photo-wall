<?php
declare(strict_types=1);

function clean_name(mixed $name): string
{
    $name = is_string($name) ? trim((string) preg_replace('/[\p{C}\s]+/u', ' ', $name)) : '';
    if ($name === '' || mb_strlen($name) > 40) {
        throw new InvalidArgumentException('Enter a name of 1 to 40 characters.');
    }
    return $name;
}

/** @return array{id:int, token:string, code:string} Only hashes of token and code are stored. */
function create_visitor(string $name): array
{
    $token = bin2hex(random_bytes(32));
    $code = new_return_code();
    query(
        'INSERT INTO visitors (name, token_hash, code_hash, consented_at) VALUES (?, ?, ?, ?)',
        [$name, hash('sha256', $token), hash_code($code), time()]
    );
    return ['id' => (int) db()->lastInsertId(), 'token' => $token, 'code' => $code];
}

/** The device cookie holds "<id>.<secret>". */
function visitor_from_cookie(mixed $cookie): ?array
{
    if (!is_string($cookie) || !preg_match('/^(\d+)\.([a-f0-9]{64})$/', $cookie, $m)) {
        return null;
    }
    $visitor = query('SELECT * FROM visitors WHERE id = ?', [$m[1]])->fetch();
    return $visitor && hash_equals($visitor['token_hash'], hash('sha256', $m[2])) ? $visitor : null;
}

/** Sign in on a new device. Issues a fresh token, so older devices are signed out. */
function claim_by_code(string $code): ?array
{
    $visitor = query('SELECT * FROM visitors WHERE code_hash = ?', [hash_code($code)])->fetch();
    if (!$visitor) {
        return null;
    }
    $token = bin2hex(random_bytes(32));
    query('UPDATE visitors SET token_hash = ? WHERE id = ?', [hash('sha256', $token), $visitor['id']]);
    return ['id' => (int) $visitor['id'], 'token' => $token];
}

function visitor_photos(int $visitorId): array
{
    return query('SELECT * FROM photos WHERE visitor_id = ? ORDER BY id', [$visitorId])->fetchAll();
}

/**
 * Store already-processed JPEGs and queue them: new photos first, then earlier ones.
 * All or nothing.
 */
function add_photos(int $visitorId, array $jpegs, int $maxPerVisitor): void
{
    $written = [];
    try {
        write_transaction(function () use ($visitorId, $jpegs, $maxPerVisitor, &$written): void {
            $previous = visitor_photos($visitorId);
            if (count($previous) + count($jpegs) > $maxPerVisitor) {
                throw new InvalidArgumentException("You can keep at most $maxPerVisitor photos. Delete your data to start again.");
            }
            foreach ($jpegs as $jpeg) {
                $filename = bin2hex(random_bytes(16)) . '.jpg';
                $path = storage_dir() . '/photos/' . $filename;
                $written[] = $path;
                if (file_put_contents($path, $jpeg) !== strlen($jpeg)) {
                    throw new RuntimeException('Could not save the photo.');
                }
                query('INSERT INTO photos (visitor_id, filename, created_at) VALUES (?, ?, ?)', [$visitorId, $filename, time()]);
                queue_photo((int) db()->lastInsertId(), true);
            }
            foreach ($previous as $photo) {
                queue_photo((int) $photo['id'], false);
            }
        });
    } catch (Throwable $e) {
        array_map(fn (string $p) => is_file($p) && unlink($p), $written);
        throw $e;
    }
}

function queue_photo(int $photoId, bool $isNew): void
{
    query('INSERT INTO play_events (photo_id, is_new, created_at) VALUES (?, ?, ?)', [$photoId, (int) $isNew, time()]);
}

function replay_photos(int $visitorId): void
{
    write_transaction(function () use ($visitorId): void {
        foreach (visitor_photos($visitorId) as $photo) {
            queue_photo((int) $photo['id'], false);
        }
    });
}

/**
 * Events after $after. A display that has just started passes -1 and receives
 * only the last $recentSeconds, not the whole history.
 */
function events_after(int $after, int $recentSeconds = 120): array
{
    $where = $after < 0 ? 'p_e.created_at >= ?' : 'p_e.id > ?';
    $rows = query(
        "SELECT p_e.id, p_e.photo_id, p_e.is_new, v.name FROM play_events p_e
         JOIN photos p ON p.id = p_e.photo_id
         JOIN visitors v ON v.id = p.visitor_id
         WHERE $where ORDER BY p_e.id LIMIT 100",
        [$after < 0 ? time() - $recentSeconds : $after]
    )->fetchAll();
    return array_map(fn (array $r): array => [
        'id' => (int) $r['id'], 'photo' => (int) $r['photo_id'],
        'isNew' => (bool) $r['is_new'], 'name' => $r['name'],
    ], $rows);
}

function latest_event_id(): int
{
    return (int) query('SELECT COALESCE(MAX(id), 0) FROM play_events')->fetchColumn();
}

function delete_photo(int $photoId): void
{
    $filename = query('SELECT filename FROM photos WHERE id = ?', [$photoId])->fetchColumn();
    if ($filename === false) {
        return;
    }
    query('DELETE FROM photos WHERE id = ?', [$photoId]);
    $path = storage_dir() . '/photos/' . $filename;
    if (is_file($path)) {
        unlink($path);
    }
}

function delete_visitor(int $visitorId): void
{
    foreach (visitor_photos($visitorId) as $photo) {
        delete_photo((int) $photo['id']);
    }
    query('DELETE FROM visitors WHERE id = ?', [$visitorId]);
}

/** Delete photos past the retention period, and visitors left with nothing. */
function purge_expired(int $days): void
{
    $cutoff = time() - $days * 86400;
    foreach (query('SELECT id FROM photos WHERE created_at < ?', [$cutoff])->fetchAll() as $photo) {
        delete_photo((int) $photo['id']);
    }
    query(
        'DELETE FROM visitors WHERE consented_at < ? AND id NOT IN (SELECT visitor_id FROM photos)',
        [$cutoff]
    );
}
