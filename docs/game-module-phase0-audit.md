# Game Module — Phase 0 Audit and Integration Plan

Date: 2026-11-28 · Spec: [game-module-architecture.md](game-module-architecture.md)
Baseline: backend `php artisan test` — **17 passed (307 assertions)**. No frontend tests exist.

Phase 0 exit condition: *no duplicate core entities; integration plan approved.* The decisions marked **D1–D8** below need sign-off before Phase 1 starts.

---

## 1. What exists today

### Stack
| Part | Actual |
| --- | --- |
| Backend | Laravel 12, PHP 8.2, **query builder only** (`DB::table`), one Eloquent model (`User`) |
| Auth | Session cookie + CSRF (`/api/v1/auth/csrf`, `auth` middleware). **Not bearer tokens** |
| Authorisation | `App\Domain\WorkspaceAccess` — role check + tenant + class scoping. No Laravel Policy classes, no Form Request classes (inline `$request->validate`) |
| Routes | `routes/web.php` under `api/v1`, plus split files (`profile.php`, `lesson-files.php`, …) required inside the `auth` group |
| DB | SQLite (native dev, tests) and MySQL 8.4 (Docker) |
| Frontend | React 19, React Router 7, Vite 6, TS 5.8. Flat `src/*.tsx`. No state library, no data-fetching library — `useState` + `api.ts` fetch wrapper. One `/workspace` payload loads most data |
| Tests | 5 PHPUnit feature files. No frontend/E2E tests. CI (`.github/workflows/checks.yml`) runs web build, `php artisan test`, Python tests, compose config |

### Core entities (reuse — do not duplicate)
| Report term | Actual implementation |
| --- | --- |
| users | `users` (+ `institution_id`, `role`, `locale`, `status`, profile fields) |
| students / teachers / guardians | **No separate tables.** `users.role` ∈ `student, teacher, parent, admin` |
| institution / tenant | `institutions`; every tenant table has `institution_id` |
| grades | **No grades table.** `classes.grade` and `topics.grade` are `unsignedTinyInteger` |
| classes / enrolment / teacher assignment | `classes`, `class_members(class_id, user_id)` — students and teachers both in `class_members` |
| curriculum / topics | `topics` (grade, chapter, page, language, `approved`). **No curriculum version, learning outcome or textbook-edition link on topics** |
| question bank | `questions` (topic_id, type `choice|number|text`, options JSON, answer, explanation, marks, status `draft|approved`, provenance) |
| assessments | `assignments` → `assignment_questions.snapshot` JSON → `attempts` → `responses` |
| audit | `audit_logs(institution_id, actor_id, action, resource, created_at)` via `WorkspaceAccess::audit()` |
| notifications | `notifications` + `App\Domain\Notifications::send()` (idempotent by `event_key`) |
| AI | `AiGateway` → FastAPI service; question drafts are created as `draft` and need teacher approval ✔ |

### Patterns worth reusing
- **Snapshots** already exist: `AssessmentsController::snapshot()` copies prompt/type/options/answer/explanation/marks into JSON. Game attempt snapshots should use the same shape.
- **Auto-marking**: `AttemptsController::evaluate()` marks `choice` exactly and `number` with `BigRational` equivalence (½ = 0.5 = 2/4). `text` returns `null` → teacher review.
- **Concurrency**: `lockForUpdate()` inside `DB::transaction` and `insertOrIgnore` + unique keys are already the norm.
- **Tests**: feature tests seed via the demo seeder and hit HTTP routes — follow the same style in `tests/Feature/Game/`.

---

## 2. Gaps between the report and the codebase

| # | Gap | Impact |
| --- | --- | --- |
| G1 | Platform is Grade 6 only (seeder, topics default 6, UI copy) | Worlds 7–11 can be created but have no topics/questions yet |
| G2 | No `grades` table — grade is an integer | `game_worlds.grade_id FK` → use `grade` tinyint instead |
| G3 | No `students` table | `student_game_profiles.student_id` → FK to `users.id` |
| G4 | No curriculum version / learning outcome / difficulty on questions or topics | Level mapping needs these fields (report §7, §9) |
| G5 | `text` questions can't be auto-marked | A game quiz with text questions couldn't produce instant pass/fail |
| G6 | Only the question's author can approve it | Fine for game use; pool = all `approved` questions in tenant for the world's grade |
| G7 | No Policies / Form Requests | Report asks for them; codebase uses `WorkspaceAccess` |
| G8 | Session auth, not bearer | Report's example header `Authorization: Bearer` doesn't apply |
| G9 | No `features/` folder, no Phaser, no state library | Need a home for game code |
| G10 | No feature-flag mechanism | Needed for gradual rollout (report §21) |
| G11 | No frontend tests | Report recommends Playwright |
| G12 | Existing `audit_logs` table | Report's `game_audit_logs` would duplicate it |
| G13 | Existing `users.avatar_key` is the profile photo | Must not be confused with the game character |

---

## 3. Decisions needing approval

**D1 — Grade key.** `game_worlds.grade` = `unsignedTinyInteger` (6–11), unique per institution. No new `grades` table.
**D2 — Student key.** All `student_id`/`profile_id` owners point at `users.id` (role `student`). Access checked through `WorkspaceAccess`.
**D3 — Tenancy.** Every game content table (`game_worlds`, `game_levels`, avatar items, rewards, achievements) carries `institution_id`, matching every other table. Global catalogue items (mini-game definitions) have no tenant.
**D4 — Question metadata.** Add nullable columns to existing `questions`: `difficulty` (1–5), `learning_outcome` (string). Add to `topics`: `curriculum_version` (string, e.g. `2015-rev`), and use existing `textbooks.edition` for edition. Additive, nullable, no change to current flows. *(Alternative: keep metadata only on `game_level_questions` — rejected because it splits the source of truth.)*
**D5 — Auto-markable only.** Game quizzes draw only `choice` and `number` questions so pass/fail is instant and server-side. `text` questions stay in assignments with teacher review. Pool-size checks count only eligible types.
**D6 — Authorisation style.** Keep `WorkspaceAccess` as the entry point and add a `GameAccess` class (or methods) for profile/attempt ownership and teacher class scope. Use Laravel Form Requests only if it stays consistent; no wholesale Policy migration.
**D7 — Audit.** Reuse `audit_logs` with `game.*` action names. Drop `game_audit_logs` from the plan.
**D8 — Feature flag.** Add `config/learning.php` key `game_enabled` (env `GAME_ENABLED`, default `false`), checked in a route middleware and exposed in `/workspace` so the UI hides Game Mode when off.

Smaller conventions (no sign-off needed unless you disagree):
- Backend code in `app/Domain/Game/` (Actions, Services) + `app/Http/Controllers/Game/`; routes in `routes/game.php` required inside the `auth` group, like `profile.php`.
- Frontend code in `apps/web/src/game/` (one folder, not a `features/` restructure of the existing app). Phaser lazy-loaded with `import()` so the main bundle doesn't grow.
- No Zustand; component state + the existing `api` helper, as elsewhere.
- Idempotency: `Idempotency-Key` header stored on `game_attempts` and `game_transactions`, unique per profile.
- Migrations must pass on SQLite and MySQL (no MySQL-only JSON functions in queries).
- Opaque IDs in responses: keep numeric IDs (like the rest of the API) but always scope lookups to the owner.

---

## 4. Adjusted table plan (vs. report §13)

| Report table | Change |
| --- | --- |
| game_worlds | `grade_id FK` → `institution_id` + `grade` tinyint; UNIQUE(institution_id, grade); `curriculum_version` string |
| game_levels | + `institution_id` (denormalised for tenant queries) |
| game_level_questions | `topic_id` copied from question for quota balancing |
| game_mini_games | Global catalogue (no tenant) |
| student_game_profiles | `student_id` → `users.id` |
| game_attempt_questions | `question_id` → `questions.id`; snapshot shape = existing assignment snapshot |
| game_avatar_items, game_rewards, game_achievements | + `institution_id` nullable (null = platform default) |
| game_audit_logs | **Removed** — use `audit_logs` |
| everything else | As in the report |

Existing table changes (additive, nullable): `questions.difficulty`, `questions.learning_outcome`, `topics.curriculum_version`.

---

## 5. Risks

| Risk | Mitigation |
| --- | --- |
| Small question pools (Grade 6 demo has few approved questions; 35-question levels need 70–90) | Level publish blocked when pool < required; seed a synthetic Grade 6 pool for dev; start levels at the low end |
| Grades 7–11 have no content | Worlds exist but stay unpublished until topics/questions are added |
| Sinhala text inside Phaser canvas | Keep all text (quiz, briefing, labels) in React/HTML; canvas shows art and numbers only |
| Bundle size | Phaser loaded only on game routes; world assets lazy-loaded by manifest |
| Art assets | None exist. Use placeholder shapes for the first slice; commission/produce layered sprites separately |
| Regression in existing flows | Additive migrations only; run full suite each phase; flag off by default |

---

## 6. Phase 1 plan (Foundation) — after approval

1. Migration `2026_11_28_000001_create_game_module.php` with all game tables (adjusted per §4) + the nullable columns on `questions`/`topics`.
2. `config/learning.php` `game_enabled`; `EnsureGameEnabled` middleware; `routes/game.php` wired into `web.php`.
3. `app/Domain/Game/GameAccess.php` (profile ownership, teacher class scope, admin tenant scope).
4. Seeder: Grade 6 world "Wonderwood Discovery Island", 20 draft levels with the default question counts, global mini-game catalogue rows, free starter avatar items.
5. `tests/Feature/Game/FoundationTest.php`: migration runs, flag off → 404, flag on → dashboard for student, teacher can't see other institutions' worlds.
6. Exit check: full suite green (17 existing + new).

Then Phase 2–7 follow the Grade 6 vertical slice in the spec.

---

## Status

- **2026-11-28 — D1–D8 approved.** Phase 1 implemented: migration `2026_11_28_000001_create_game_module.php`, `GAME_ENABLED` flag + `EnsureGameEnabled`, `routes/game.php` (`GET game/dashboard`, `GET game/worlds`), `App\Domain\Game\{GameAccess, GameDefaults}`, `GameSeeder`, `tests/Feature/Game/FoundationTest.php`. Suite: 24 passed. Migrate/rollback verified on SQLite; MySQL not yet run.
