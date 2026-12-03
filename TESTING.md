# Testing

## Automated (`php tests/run.php`, PHP 8.3, Linux)
```
-- validation
PASS accepts JPEG
PASS converts PNG and downscales to 1920
PASS rejects script renamed .jpg
PASS rejects GIF
PASS rejects oversize file
PASS rejects empty file
PASS rejects truncated image
PASS rejects huge dimensions
PASS applies EXIF rotation
PASS strips metadata
-- identity and queue
PASS blank name rejected
PASS long name rejected
PASS same name gives separate visitors
PASS cookie identifies visitor
PASS forged cookie rejected
PASS return visit queues new then previous
PASS over quota rejected
PASS rejected batch leaves no files
PASS return code works, forgiving of format
PASS claim revokes old cookie
PASS wrong code rejected
PASS placeholder key never unlocks
-- deletion and retention
PASS expired photo purged
PASS delete removes files and queue
-- HTTP end to end
PASS feed is locked without key
PASS upload without consent refused
PASS upload without CSRF token refused
PASS file over PHP limit gives clear error
PASS request over post_max_size gives clear error
PASS valid upload redirects
PASS shows return code and escapes name
PASS upload reaches the display feed
PASS screen can load photo
PASS owner can load photo
PASS stranger cannot load photo
-- concurrent uploads
PASS 12 simultaneous uploads all succeed
PASS each is queued exactly once
PASS delete needs confirmation
PASS confirmed delete succeeds
PASS deleted photo is gone from screen

40 passed, 0 failed
```

## Manual / browser checks
| Check | Result |
|---|---|
| Upload on a 390 px viewport appears on a 1280x720 display (headless Chromium) | Pass |
| Deleting data removes the photo from the display | Pass |
| No browser console errors in that run | Pass |
| 5.7 MB PNG through `serve.sh` | Pass |
| Return code stays on one line after the CSS fix | Not yet re-checked |
| Real smart TV browser | Not tested |
| Real phones (Android, iPhone, HEIC, rotation) | Not tested |
| Windows / XAMPP | Not tested |
| Docker image | Not tested |
