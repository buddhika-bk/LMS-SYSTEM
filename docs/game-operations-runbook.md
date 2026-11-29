# Game Mode — Operations Runbook (Phase 9)

For whoever deploys and runs the platform. Reference: [game-module-architecture.md](game-module-architecture.md) §18 (security, privacy, accessibility) and §21 (deployment and operations).

---

## 1. Configuration

| Variable | Default | Meaning |
| --- | --- | --- |
| `GAME_ENABLED` | `false` | Global switch. Each institution can override it (see §2). |
| `GAME_REQUIRE_CURRICULUM_SIGNOFF` | `true` | Levels publish only after a second teacher or an administrator approves the curriculum mapping. Keep `true` in production. |
| `GAME_DAILY_COIN_ALERT` | `400` | Log `game.reward_anomaly` when one profile earns more coins than this in a day, or more than half of it in one credit. |

The scheduler must run (`php artisan schedule:work`, or the Docker scheduler service). Game Mode schedules:

| Command | When (Asia/Colombo) | Exit code 1 means |
| --- | --- | --- |
| `game:reconcile-ledger` | daily 02:30 | XP/coin caches differ from the ledger — investigate before the next school day |
| `game:health --fix` | daily 02:45 | A published level lacks enough questions, or the ledger mismatches. Also abandons expired bonus-game sessions |

Alert on a non-zero exit from either command.

## 2. Gradual rollout

1. Deploy with `GAME_ENABLED=false`.
2. Pilot one institution: `php artisan game:rollout <institution-id> on`
3. Widen: repeat per institution, or set `GAME_ENABLED=true` and opt institutions out with `php artisan game:rollout <id> off`.
4. Return an institution to the global setting: `php artisan game:rollout <id> default`

Each change is written to the audit log (`game.rollout.*`). Turning Game Mode off hides every game route (404) and the menu entry. No data is deleted, and turning it back on restores everything.

## 3. Deploying a release with migrations

Game migrations (`2026_11_28_000001` … `000006`) are additive and reversible.

1. **Back up first** (see §4) and record the backup file name in the release notes.
2. Put the platform in maintenance mode if the release window allows: `php artisan down`.
3. `php artisan migrate --force`
4. `php artisan game:health` — expect exit code 0.
5. `php artisan up`

**Rollback:** `php artisan migrate:rollback --step=<n>` reverses the last *n* migrations. Rolling back `000001` drops every Game Mode table, including student progress and the coin ledger. **Restore from backup instead** once real students have played. Prefer `game:rollout <id> off` or `GAME_ENABLED=false` to stop exposure without touching data.

Verified: all six migrations roll back and re-apply cleanly on SQLite with seeded data. CI runs migrate, rollback and the full test suite on MySQL 8.4 (`.github/workflows/checks.yml`).

## 4. Backup and restore (MySQL)

Game Mode lives in the main database. Historical attempts, their immutable question snapshots and the append-only coin ledger **must** be kept.

Backup (consistent, no table locks on InnoDB):

```powershell
mysqldump --single-transaction --routines --triggers --set-gtid-purged=OFF -h <host> -u <backup-user> -p <database> > ganitha-$(Get-Date -Format yyyyMMdd-HHmm).sql
```

Docker Compose:

```powershell
docker compose --env-file .env.compose exec -T mysql sh -c 'exec mysqldump --single-transaction -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' > ganitha-backup.sql
```

**Test the restore at least once per term** into a scratch database, never production:

1. Create an empty database, e.g. `ganitha_restore_test`.
2. `mysql -h <host> -u <user> -p ganitha_restore_test < ganitha-backup.sql`
3. Point a non-production copy of the API at it and run:
   - `php artisan game:reconcile-ledger` → must report all profiles reconcile
   - `php artisan game:health` → exit code 0
4. Record the date and result in the release checklist.

Private uploads (`storage/app/private`, or object storage) are backed up separately with the existing platform procedure.

## 5. Monitoring

Watch the application log (or your log platform) for these keys:

| Log entry | Level | Action |
| --- | --- | --- |
| `game.reward_anomaly` | warning | Check the profile's ledger (`game_transactions`). Repeated entries may mean a bug or abuse. |
| `game.client_error` (`canvas_load`, `scene_error`) | warning | A mini-game failed to load in a browser. Group by `scene` and `user_agent`. Students always have the accessible board and can skip. |
| Laravel exceptions on `api/v1/game/*` | error | Quiz submission or reward errors. The `X-Request-ID` response header matches the log entry. |
| 429 responses on game routes | — | Rate limits hit (quiz start 20/min, answers 240/min, submits 20/min, purchases 20/min, imports 20/min). |

A dedicated error tracker (Sentry or similar) is recommended by the report but not installed. If you add one, the places to hook are Laravel's exception handler and `reportClientError` in `apps/web/src/game/engine/GameCanvas.tsx`.

## 6. Incident response

| Situation | First step |
| --- | --- |
| Game Mode misbehaving for everyone | `GAME_ENABLED=false` (and clear the config cache), or `game:rollout <id> off` per institution |
| Wrong question or answer in a live level | Teacher deactivates the question on the level's Questions page (attempts already started keep their snapshot). For a level-wide problem, archive the level. |
| Coin or XP totals look wrong | `php artisan game:reconcile-ledger`. The ledger is the source of truth. Never edit `game_transactions` rows; post a correcting entry instead. |
| Suspected data exposure | Disable as above, keep the logs, follow the institution's incident-response and child-safety policy, and notify as required. |

## 7. Student data requests (access and deletion)

- **Access / export:** `php artisan game:student-data <user-id> --export=student-<id>-game.json` writes the student's profiles, progress, quiz attempts with question snapshots and answers, bonus-game outcomes, ledger, items and achievements. Bonus-game boards with server answers are left out.
- **Deletion:** `php artisan game:student-data <user-id> --delete`. You are asked to confirm; `--force` skips that for scripted use. This removes all Game Mode rows for that student, so the ledger reconciles afterwards, and writes `game.student_data_deleted` to the audit log. It does not delete the user account or non-game learning records; those follow the platform's own retention procedure.

Guardian consent, retention periods and the Sri Lankan privacy and child-safety review are organisational decisions. Record them in the release checklist.

## 8. Privacy and child-safety defaults (report §18)

- No public leaderboards, no chat and no user-generated content inside Game Mode.
- Character names: 2–30 letters, numbers or spaces. Students are told not to use full names or contact details. Names are shown only to the student.
- Teachers see Game Mode progress only for their own classes. Admins see their own institution only.
- Every mini-game can be skipped, and every canvas game has an accessible HTML alternative. No mini-game is the only way to reach learning content.

## 9. Assets and performance

- Mini-game art is drawn in code (vector shapes and text), so there are no image assets to host yet. When commissioned sprite atlases arrive, serve them from object storage or a CDN with versioned, immutable file names. Keep `img-src` in the CSP (`infra/nginx/default.conf`) in step.
- Phaser (~340 KB gzipped) loads only on bonus-game pages and is destroyed when the student leaves. All Game Mode pages are separate lazy-loaded chunks.
- The Phaser bundle contains no `eval`. Its only `new Function` is a fallback for browsers without `globalThis` and never runs in supported browsers, so the existing strict CSP works unchanged.
- The teacher report computes in memory per class. That is fine for class-sized groups; revisit with aggregate queries before very large institutions use it.
