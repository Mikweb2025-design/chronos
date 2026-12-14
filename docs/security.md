# Security

## What Chronos protects

A sealed capsule is unreadable for **everyone**, including the owner and the
server administrator, until the server clock passes `unlockAt`. That is the
whole point of the app, so the content is encrypted at rest and never indexed.

## Vault layout

```
appdata_<instance>/chronos/vault/<capsuleId>/
    <item>.chunk0000
    <item>.chunk0001
```

- Items are encrypted with libsodium `secretstream` (XChaCha20-Poly1305).
- Every file starts with the 4-byte magic `CHR1` and a JSON header holding the
  stream header, format version and item id.
- The content key is random per capsule (32 bytes) and stored in the database
  wrapped by an envelope: `KeyEnvelope` derives a key from the instance secret
  and the capsule id, then encrypts the content key. The envelope alone is
  useless without the instance secret (`config.php` → `secret`).
- `format_version` is stored per capsule. An unknown version is refused, never
  guessed.
- Chunks are authenticated; a flipped byte raises
  `Vault integrity check failed` and the capsule is marked `broken` rather
  than silently returning garbage.

## Unlock rule

- `UnlockRule::toTimestamp()` resolves `fixed` and `birthday` rules in the
  rule's IANA timezone and stores a UTC timestamp.
- 29 February is clamped to 28 February in non-leap years.
- The client never decides the date: `CapsuleService::openForUser()` compares
  `unlockAt` with `ITimeFactory::getTime()`, and the API answers
  `423 Locked` (`SealedException`) before that.
- Time travel for tests uses the injected `ITimeFactory`, never a request
  parameter.

## Public links

- Tokens are 192 bit random values; only `sha256(token)` is stored.
- `PublicCapsuleService` checks the capsule state before decrypting. A `broken`
  capsule is refused for public visitors.
- Optional password: `password_hash()` (argon2id via PHP defaults), verified
  with `password_verify()`.
- Both info/unlock and download run under `#[BruteForceProtection]` plus
  `IThrottler::registerAttempt()` and `sleepDelayOrThrowOnMax()`.
- A password-protected link stores `chronos_public_<sha256(token)>` in the
  session after a successful unlock; the download route checks it before
  streaming.
- Responses are `no-store`-ish (direct streaming), and the token never appears
  in a log line: only the first 8 characters are used as throttle metadata.

## Plaintext boundaries

- `MediaIndexService` only stores metadata (file id, timestamps, dimensions,
  quality, pHash, favourite flag). No pixel leaves the instance.
- Templates never print the vault path.
- The SPA receives `downloadUrl` only; the letter text appears in the payload
  only when the capsule is actually open.
- Renderer jobs read decrypted temp files, render, and delete the directory in
  a `finally` block.
- `occ chronos:capsules:verify` re-reads every sealed capsule chunk and reports
  broken ones without printing their content.

## Operational advice

- Back up `config.php` (or at least `secret`) with the database. Without the
  secret the key envelopes cannot be opened and sealed capsules are lost.
- Keep `appdata_*/chronos/vault` in the same backup set as the database; a
  matching pair is required for a restore.
- Use HTTPS. There is no confidentiality benefit in a capsule link sent over
  plain HTTP.
