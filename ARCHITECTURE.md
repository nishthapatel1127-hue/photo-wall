# Architecture

## Stack
- **PHP, no framework:** required language; small enough that every line can be explained.
- **SQLite:** no database server; transactions handle simultaneous uploads. Single-server only.
- **GD:** validates and re-encodes images.
- **Polling, not WebSockets:** works on ordinary PHP hosting and simple TV browsers; costs up to 2 s delay.

## Components
```mermaid
flowchart LR
  Phone[Visitor browser] -->|name, consent, photos| Index[index.php]
  Index --> Check[images.php: validate and re-encode]
  Check --> Files[(storage/photos)]
  Index --> DB[(SQLite)]
  TV[Display browser] -->|every 2 s| Feed[feed.php]
  Feed --> DB
  TV --> Photo[photo.php: access check]
  Photo --> Files
  Staff[Staff browser] --> Admin[admin.php]
  Admin --> DB
```

## Upload sequence
```mermaid
sequenceDiagram
  participant V as Visitor
  participant S as PHP
  participant D as SQLite
  participant T as TV
  V->>S: POST photos + consent + CSRF token
  S->>S: validate all files, re-encode
  S->>D: BEGIN IMMEDIATE, quota check, insert photos and events, COMMIT
  S-->>V: redirect (and return code if new)
  T->>S: feed.php?after=cursor
  S-->>T: new events
  T->>S: photo.php?id=n
```

## Data model
```mermaid
erDiagram
  visitors ||--o{ photos : owns
  photos ||--o{ play_events : queued_as
  visitors { int id PK
    text name
    text token_hash
    text code_hash
    int consented_at }
  photos { int id PK
    int visitor_id FK
    text filename
    int created_at }
  play_events { int id PK
    int photo_id FK
    int is_new
    int created_at }
```
`attempts(bucket, created_at)` supports rate limiting.

## Concurrency
`BEGIN IMMEDIATE` takes the write lock before the quota check, so two requests cannot both pass it.
Writers wait up to 10 s. WAL lets the screen read during writes. Event ids only increase, so a display
needs to remember one number. Image processing happens before the lock is taken.

## Security
CSRF tokens, escaped output, prepared statements, Content Security Policy, hashed tokens and codes,
random filenames, and keys that fail closed. Known limits: moderation is after the fact, there is no
audit log, and play_events rows last as long as their photo.
