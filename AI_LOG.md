# AI Log

Tool: Claude (Anthropic). The first version was built in one AI session on 3 December 2026.
Only one prompt was written by a person; the other entries are the AI's own steps and checks.
**Add your own prompts below as you review and change the project.**

## Interactions
1. **Prompt (person):** pasted the full assignment and asked: "give me website using this information in php language".
2. **Design (AI):** rejected name-based identification; chose device cookie plus return code.
3. **Design (AI):** chose SQLite with an event queue and polling instead of WebSockets.
4. **Check (AI):** wrote and ran validation, queue and HTTP tests, including 12 simultaneous uploads.
5. **Check (AI):** walked through upload, display and deletion in a headless browser with screenshots.
6. **Check (AI):** reviewed feed timing and server limits, then fixed the problems below.

## Where the AI was wrong
All were found by the AI's own review, not by a person. All 37 tests had passed with them present.
The fixes are in the commit "Fix feed timing races...".

### 1. Upload limit did not match the page
- **Wrong:** limits were put only in `public/.user.ini`, which `php -S` ignores. The page promised 8 MB
  but this machine's PHP allowed 2 MB.
- **Noticed:** reviewing how the local server reads settings, then printing PHP's defaults.
- **Fix:** `serve.sh` passes the limits; a 5.7 MB upload then succeeded.

### 2. Return code broke across two lines
- **Wrong:** on a 390 px screen the code wrapped after the hyphen, easy to copy wrongly.
- **Noticed:** looking at the browser screenshot.
- **Fix:** `white-space: nowrap` on the code.

### 3. An upload could be skipped by a newly started screen
- **Wrong:** `feed.php` read events, then the latest id. An upload between the two moved the cursor past it.
- **Noticed:** code review (not reproduced).
- **Fix:** read the latest id first.

### 4. A deletion check could skip the wrong slide
- **Wrong:** the reply about one photo could arrive after the screen had moved to another.
- **Noticed:** code review (not reproduced).
- **Fix:** act only if the same photo is still showing.

### A false alarm
A memory test failed because the test script had the wrong path, not because of the app.
