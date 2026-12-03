# Assumptions

| Gap | Choice | Why / trade-off |
|---|---|---|
| Identifying a returning visitor | Random token in an HttpOnly cookie; an 8-character return code for another device | Names repeat and can be typed by anyone. No email, phone or face data is collected. Losing both cookie and code means starting again. |
| Name | Display label only, 1-40 characters, fixed after first upload | It is not proof of identity. |
| Using a return code | Signs out the previous device | One active device keeps the model simple. |
| Shared device (kiosk) | "Not you? Sign out" button | Without it the next person would inherit the cookie. A kiosk-only setup should sign out automatically (not built). |
| "Visiting again" | Replay happens on a new upload, or on "Show my photos" | Merely opening the page should not put photos on a public screen without an action. |
| Consent | Required checkbox on every upload, checked on the server | Covers display, replay, retention and other people pictured. `consented_at` records the first consent only. |
| Children | Not verified; assume staff supervise and a guardian consents | Age checks are out of scope. |
| Moderation | Photos show immediately; staff can remove them afterwards | The brief asks for immediate playback. Risk: unsuitable content is visible until removed. Use only where supervised. |
| Who can view photos | Unlocked display, admin, or the owner | Photos live outside the web root. |
| Metadata | Every image is re-encoded to JPEG | Removes GPS and camera data. |
| Retention | 30 days from upload; purged when the site or screen is next used | No cron needed. An idle server purges late. |
| File types | JPEG, PNG, WebP, checked by content | HEIC and GIF are rejected. iPhones usually convert to JPEG on web upload, but this is untested here. |
| Limits | 8 MB and 25 MP per file, 5 per upload, 30 per visitor, 1920 px stored | Protects memory and disk. 48/50 MP camera originals are rejected. |
| One bad file in a batch | The whole batch is rejected | Simple and predictable. |
| Duration | 6 s per photo (`SLIDE_SECONDS`) | Long enough to look, short enough for a queue. |
| "As soon as upload completes" | Screen polls every 2 s; the current slide finishes first | An idle screen shows it in about 2 s; a busy one waits for the queue. |
| Several people at once | First come, first served; new uploads go before replays | Steady new uploads can delay replays indefinitely. |
| Screen restart | Picks up events from the last 2 minutes | Avoids replaying all history. Older queued items are lost. |
| Idle screen | "Waiting for photos" | No endless loop of people's faces. |
| Multiple screens | Each keeps its own position | All show the same queue. |
| Rate limits | Per IP: 60 uploads and 10 code attempts per 10 minutes | Everyone on venue Wi-Fi, or behind one reverse proxy, shares a limit. |
| Scale | One venue, one server | SQLite is enough; not designed for multiple servers. |
