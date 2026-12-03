# Photo Wall: Visitor Photo Slideshow

Visitors enter their name, agree to public display and upload photos. The photos appear in a slideshow
on a smart TV or computer. Returning visitors also see their earlier photos replayed.

**Stack:** PHP 8.1+, SQLite, GD, plain HTML/CSS/JavaScript. No framework, Composer or build step.

**Deployed link:** not deployed yet.

## Setup
Needs PHP with `pdo_sqlite`, `gd` (JPEG, PNG, WebP), `fileinfo` and `mbstring`; tests also need `curl`.
On Windows with XAMPP, enable these in `php.ini`.

    cp .env.example .env      # then set DISPLAY_KEY and ADMIN_KEY to your own secrets
    ./serve.sh                # http://127.0.0.1:8000

Keys that still start with `change-me` are rejected on purpose.

Windows (no `sh`; one worker only):

    php -d upload_max_filesize=8M -d post_max_size=45M -d memory_limit=256M -S 127.0.0.1:8000 -t public

| Page | Who | URL |
|---|---|---|
| Upload | visitors | `/` |
| Slideshow | the TV (enter display key once, press F11) | `/display.php` |
| Moderation | staff (admin key) | `/admin.php` |

For phones on the same Wi-Fi: `./serve.sh 0.0.0.0:8000`, then open `http://<computer-ip>:8000`.
Use this only on a trusted network; it is plain HTTP.

## Deployment
Point the web root at `public/` only, serve over HTTPS and keep `STORAGE_DIR` outside the web root.
A `Dockerfile` is included (**not yet built or tested**). It needs a persistent volume at `/data`,
and `DISPLAY_KEY` and `ADMIN_KEY` set as environment variables.
If your host terminates HTTPS at a proxy, see the rate-limit note in ASSUMPTIONS.md.

## Tests
    php tests/run.php
See [TESTING.md](TESTING.md) for results and manual checks.
