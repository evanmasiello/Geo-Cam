# RFC: Move the flat-file JSON store to SQLite

> **Status: implemented 2026-12-03.** The cutover ran with about one second of
> downtime (see Outcome). The design changed in one respect: records are stored as
> JSON documents with keys and positions, not as normalised tables. See Outcome.
>
> This RFC corrects one claim from `o1-post-lookups.md`. That document said
> SQLite would be the next large feed speedup. Measurements on the production
> host show the data work is a small share of request time. The case for
> SQLite is integrity, concurrency and scaling, not read latency.

## Why (corrected by measurement)

Production host, PHP 8.0.31, measured 2026-12-03:

| Measurement | Result |
|---|---|
| Tiny endpoint that reads only `sessions.json`, median of 6 requests | 167 ms |
| Feed endpoint that reads `posts.json` and `users.json`, median of 6 | 177 ms |
| `json_decode` of `posts.json` (495 KB), per read | about 2.4 ms |
| SQLite primary-key lookup, per row | about 0.03 ms |
| SQLite feed-style query (50 newest rows), per call | about 0.06 ms |
| Insert of 3,343 synthetic posts in one transaction | 5 ms |

Most of each request is network, Cloudflare and PHP startup. The feed's data
work is about 10 ms of 177 ms.

SQLite is still worth doing for these reasons:

1. **Integrity.** Writers are serialised only by `status.txt`, which is taken
   over after 10 seconds. A stalled writer can be overtaken, and two
   read-modify-write cycles can then lose an update.
2. **Write cost.** Each like rewrites about 1 MB across `posts.json` and
   `users.json`. Each comment does the same. These costs grow with the data.
3. **Scaling.** The feed loops over every post on each request. Read and parse
   cost grows linearly with the file.
4. **Data model.** Comments are JSON strings inside post records. Likes are JSON
   arrays inside user records, and each post also keeps a separate like
   counter that can drift from them. Comment ids are unique only within a post.

## Host facts (verified on the production host)

- PHP 8.0.31, with `pdo_sqlite` and `sqlite3` loaded. SQLite 3.34.1.
- `PRAGMA journal_mode = WAL` works.
- A database under `php/` in a directory with `.htaccess` `Require all denied`
  is not downloadable. `probe.sqlite`, its `-wal` file and `.htaccess` each
  returned 403 from the public web. The probe's own files were then removed.
- About 590 GB free on the account.

CI lints on PHP 8.1 and local tests ran on PHP 8.4, but the host runs 8.0.
Phase 1 adds a PHP 8.0 job to CI, and all new code stays 8.0 compatible.

## Data model

| Today | Proposed table | Notes |
|---|---|---|
| `users.json` user record | `users` | `id` primary key. Username unique, case-insensitive. Keeps the existing password hash, bcrypt or legacy SHA-256. |
| `users[].likes` (JSON array of post ids) | `user_likes(user_id, post_id)` | Primary key on both columns. |
| `users[].followed` (JSON array of user ids) | `follows(follower_id, followed_id)` | |
| `users[].blocked` (JSON array of user ids) | `blocks(blocker_id, blocked_id)` | |
| `posts.json` post record | `posts` | `id`, `user_id`, `lat`, `long`, `time`, `visibility`, `hidden`, `image`. |
| `posts[].likes` (counter) | derived from `user_likes` | Kept only if the importer checks it against `user_likes`. |
| `posts[].comments` (JSON string) | `comments(post_id, seq, user_id, body, time, hidden)` | Primary key `(post_id, seq)` keeps the existing per-post comment ids. |
| `sessions.json` | `sessions(key_hash, user_id, time)` | Keeps SHA-256 of random tokens. Expired rows are pruned. |
| `mailKeys.json`, `forgotKeys.json` | `verification_keys(key_hash, user_id, kind, time)` | |
| `flags.json`, `commentFlags.json` | `flags` | |
| `blockedWords.json` | `blocked_words` | |
| `status.txt`, `logStatus.txt` | retired | Transactions replace them. |
| `logs/*.txt`, `discord.txt`, `accessCode.txt` | unchanged | Not part of the store. |

Photos and thumbnails stay as files under `posts/`.

## Phases and gates

**Phase 1: import and validation (no production change).** Add a database
helper that opens the file with WAL, `busy_timeout` and foreign keys. Add a
schema file and an importer that reads a copy of the JSON. The importer checks
row counts, per-table checksums, the number of comments per post, the like and
follow sets, and the like counters against `user_likes`. Gate: maintainer
approval.

**Phase 2: golden tests.** For each read endpoint, run the same synthetic
fixture through the JSON code and the SQLite code, and require identical JSON
responses. Start with the feed endpoints. Existing tests keep running.

**Phase 3: convert endpoints.** Group the work so each group can be reviewed
alone:

- Authentication: `signIn`, `createUser`, `checkSession`, password endpoints,
  email confirmation.
- Feed reads: `newGetPost`, `getGlobalFeed`, `getAllUserPosts`,
  `getPostAdmin`, `getAllPosts`, `getPostsComments`, `getDashboardData`.
- Post writes: `createJsonPost`, `deletePost`, `hidePosts`, `changePostVis`,
  `likePost`, `unlikePost`.
- Social: follow and block endpoints, `getFollowedMe`, `getFollowedLiked`,
  `getUsersBlockedMe`, `getUserLikes`, `updateUserLikes`.
- Comments and moderation: `addComment`, `deleteComment`, `flagPost`,
  `flagComment`, `deleteUser`.

All groups read the store through one switch, `DATA_BACKEND` (`json` or
`sqlite`), so the JSON path stays available until the cutover is proven.

**Phase 4: cutover (short maintenance window).** Hold the writers with
`status.txt` set to `OPEN`. Copy the JSON files to a backup folder. Import on
the server and run the validator. Flip `DATA_BACKEND` to `sqlite`. Smoke-test
the feed, sign-in, a post, a like and a comment. Rollback is flipping the flag
back. The JSON files are never modified by the cutover.

**Phase 5: cleanup.** After a stable period, remove the JSON code paths. Keep
the JSON backups, protected by the existing `.htaccess` rules.

## Operations

- **Backups.** The deploy's backup job currently downloads the JSON files. For
  SQLite it should download a consistent snapshot made with `VACUUM INTO`, not
  the raw `.sqlite` and `-wal` files, which can be copied mid-write.
- **Deploys.** Exclude the database directory and its `-wal` and `-shm` files
  from the FTP sync and from the snapshot workflow. Clean-slate deletes stay
  disabled.
- **Locking.** Retire `status.txt` once every writer uses a transaction
  (`BEGIN IMMEDIATE` for read-modify-write). Keep it until the cutover.
- **Compatibility.** Add a PHP 8.0 lint job to CI.

## Risks

- **Migration correctness** (nested comments, id gaps, counter drift). Handled
  by the validator, the golden tests, and keeping the JSON files.
- **Deploy ordering.** Handled by one cutover behind `DATA_BACKEND`.
- **Size of the change.** About 60 endpoints. Handled by the groups above, each
  with its own tests.

## Decisions needed

1. Approve the phases. Phase 1 starts after approval.
2. Choose a maintenance window for the cutover. It should take a few minutes,
   and low traffic is best.
3. Keep the JSON backups indefinitely. Recommended.
4. Keep every API response shape identical. Recommended, because the client
   depends on those shapes.

## Outcome

- **Shape.** Each collection is a table `c_<name>(pos, k, doc)`. `doc` is the
  record as JSON, `k` is its identifying field (or a position fallback), and
  `pos` keeps its place in the original array. Responses are unchanged, which
  is why the design stayed close to the JSON shapes. Normalising hot tables
  (for example posts, likes and follows) into real columns is future work, one
  table at a time, behind the same tests.
- **Locking.** One write lock per request, taken on first access. `BEGIN
  IMMEDIATE` on SQLite and `flock` in json mode. `status.txt` is retired.
- **Verification.** Golden test (30 requests, both backends, identical
  responses and stored data). Endpoint sweep (every endpoint on empty and bogus
  input). Dry run on live data: all eight collections identical to JSON (2,439
  users, 3,343 posts, 8 sessions, 2,878 mail keys, 40 reset keys, 15 blocked
  words).
- **Cutover.** Freeze, import with verification, unfreeze. The frozen window was
  under one second of step time. The backend flag is `php/db/backend`.
- **Rollback.** Freeze, `Store::maintenance('rollback')` (exports SQLite back
  to the JSON files and sets the flag to json), unfreeze. The export writes the
  newest data, so nothing written since the cutover is lost.
- **Backups.** The deploy backup job downloads a checksum-verified,
  integrity-checked database snapshot whenever the flag says sqlite.
