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
- **2026-11-28 — Phase 2 (World map).** API: `GET game/worlds/{id}/map`, `GET game/levels/{id}`, `GET teacher/game/worlds/{id}`, `PATCH teacher/game/levels/{id}`, `POST admin/game/worlds`, `PATCH admin/game/worlds/{id}`; `App\Domain\Game\GameProgress` derives locked/available/in_progress/completed from saved quiz results only. Level publish is blocked until the approved choice/number pool ≥ question count. UI in `apps/web/src/game/` (lazy-loaded): dashboard, map with legend/zoom/bottom sheet, accessible list view, level briefing (Start Quiz disabled until Phase 4), staff Game management. The map is SVG/HTML for now; a Phaser `WorldMapScene` can replace the art layer in Phase 5. Suite: 29 passed; web build passes; checked in browser as student (desktop + mobile) and teacher.
- **2026-11-28 — Phase 3 (Character).** API: `GET/PUT game/character`, `GET game/avatar-items`, `PUT game/avatar-equipment/{category}`; `App\Domain\Game\AvatarCatalog`. First setup per grade grants starter items and equips a default outfit; only owned + rig-compatible items equip; switching base keeps owned items and progress, unequips misfits and refills required slots. Seeder catalogue: 28 items across 8 categories (priced items stay locked until Phase 7 purchases). UI: `Avatar.tsx` layered SVG renderer (placeholder art keyed by `asset_key`, shared anchors and layer order), character setup page, wardrobe with tabs, live preview, reset, save, cancel; dashboard shows the character. Limitation: one item per category, so only one accessory at a time. Suite: 34 passed; web build passes; setup → wardrobe → base switch → reload checked in browser.
- **2026-11-28 — Phase 4 (Quiz).** API: `POST game/levels/{id}/quiz-attempts` (Idempotency-Key), `GET game/quiz-attempts/{id}`, `PUT …/answers/{questionId}`, `POST …/submit`; teacher `GET/POST teacher/game/levels/{id}/questions`, `PATCH …/questions/{questionId}`. `App\Domain\Game\QuizService`: topic-balanced random selection at start (recently seen pushed back), immutable content + marking snapshots, server marking via shared `App\Domain\AnswerMarker` (assignments use it too), pass/fail updates progress and unlocks the next level; resubmits are idempotent; no skip route (tested). Student responses never include answers, explanations or marking snapshots. `GameDemoContentSeeder` (local env only, not tests) adds 144 synthetic questions and publishes levels 1–3 for demos. UI: quiz player (autosave, resume, palette, submit confirmation with unanswered warning, no skip), result page (score, pass/fail, topic feedback with lesson links, retry, Play Bonus Game/Skip for Now placeholder), teacher question-mapping page. XP is not awarded yet (Phase 7 ledger). Suite: 40 passed; web build passes; full Level 1 quiz and mapping checked in browser.
- **2026-11-28 — Phase 5 (Mini-game runtime).** `phaser@^3.90` (MIT) added, lazy-loaded in its own chunk (~340 KB gzip) only on `/game/levels/:id/bonus`; `optimizeDeps.include` pre-bundles it in dev. API: `POST game/levels/{id}/mini-game-attempts` (start, or `{skip:true}` to record a skip), `POST game/mini-game-attempts/{id}/skip`, `POST …/complete`; teacher `PUT teacher/game/levels/{id}/mini-game`. `App\Domain\Game\MiniGameService`: opens only after the level's quiz is passed; opaque token (hash stored), 120-minute window, server-generated Equation Match board (6 pairs, distinct values) and pair-by-pair validation of completion evidence; skips never touch quiz results or unlocks; a completed bonus stays completed on the map. Migration `2026_11_28_000002` marks Equation Match playable. Engine: `engine/GameEventBus`, `GameCanvas` (one Phaser instance per route, destroyed on unmount), `AudioSystem` (synth cues, mute), `equationMatch.ts` shared rules, `EquationMatchScene`. Bonus page with pause, mute, reduced motion, accessible HTML board and Skip Game; result page's Play Bonus Game / Skip for Now now live; teacher bonus-game column. Bonus XP/coins are shown but not credited until Phase 7. Suite: 46 passed; web build passes; canvas play, completion, accessible board and skip → next level still open checked in browser.
- **2026-11-28 — Phase 6 (Mini-games).** Pluggable `App\Domain\Game\MiniGames\{MiniGameDefinition, MiniGames, EquationMatch, NumberRunner, ShapeBuilder, StrategyArena, Rational}`; `MiniGameService` now generates `config` (to browser) + `secret` (server only) per game and validates `evidence` per game; complete endpoint takes `{sessionToken, evidence, mistakes}`. Migration `2026_11_28_000003` activates the three new games. Grade mechanics: **Number Runner** 6–9 (G6 whole-number ops; G7–8 integers and percentages; G9 adds powers/roots; ≥6/8 gates); **Shape Builder** 6–9 (G6 area; G7 area+perimeter; G8 squares and right triangles; G9 triangles + area/perimeter rectangles; any valid shape accepted); **Strategy Arena** 9–11 (transformation cards; G9 translations + axis reflections, G10 + 90° rotation, G11 + 180° rotation and y = x; generated from a real solution; maxMoves = solution + 1). Equation Match adds powers at G9+. Client: `engine/values.ts` (mirrors server evaluators), `engine/arena.ts`, generic `GameCanvas` (scene key + setup/live registry data), three new scenes, `games.tsx` (each game with an accessible HTML version), generic bonus page. Tests: `tests/Unit/Game/MiniGameDefinitionsTest.php` (repeated generation per grade, one-correct-gate, solvability via search, validation) + feature end-to-end. Suite: 53 passed; build passes; Strategy Arena (G9), Shape Builder and Number Runner (G6) completed in browser. Not re-played in browser this phase: Equation Match after the evidence-format change (covered by feature tests).
- **2026-11-28 — Phase 7 (Rewards).** `App\Domain\Game\RewardLedger` (append-only XP + coin ledger in `game_transactions`; idempotency key unique per profile; profile row locked; overdraw rejected; caches updated with each row) and `Achievements` (criteria per grade profile; each reward paid once). Awards: first pass of a level → level `xp_reward` XP + 10 coins (`level-pass:{level}`); first completion of a level's bonus game → its bonus XP/coins (`bonus:{level}`); skips and failed quizzes pay nothing; achievements from migration `2026_11_28_000004` (first_level, five_levels, ten_levels, perfect_quiz, bonus_trio, world_complete). `POST game/avatar-items/{id}/purchase` (balance check, debit and grant in one locked transaction; `purchase:{item}` key prevents double spend), `GET game/achievements`, `GET teacher/game/reports` (students, levels, topic gaps, hardest questions; class-scoped), dashboard `recentAchievements`, quiz/bonus responses report rewards and `newAchievements`. `php artisan game:reconcile-ledger` (scheduled daily 02:30 Asia/Colombo) compares caches to ledger sums. UI: reward summaries on quiz result and bonus finish, Achievements page, wardrobe Buy with confirm step, teacher Game reports page. Tests: `RewardsTest` (pay-once, resubmit/retry/replay, skip pays nothing, atomic purchase/no double spend, overdraw, reconcile tamper detection, report scope). Suite: 58 passed; build passes; reward, purchase, achievements and report checked in browser; reconcile clean on the preview database.
- **2026-11-28 — Phase 8 (Curriculum tooling).** Migration `2026_11_28_000005` adds per-level curriculum version, textbook edition, chapter, learning outcomes and sign-off fields. `CurriculumController`: save → submit (checklist: all fields, pool ≥ question count, every active mapped question tagged with difficulty + learning outcome) → review by a **different teacher or an administrator** (approve, or request changes with a note); edits, new mapped questions or tag changes send a signed-off mapping back to draft; all actions audited (`game.curriculum.*`). Publishing a level requires an approved mapping (`GAME_REQUIRE_CURRICULUM_SIGNOFF`, default true). `QuestionContentController`: question difficulty/outcome tagging (content untouched, snapshots unaffected); CSV import (all-or-nothing, per-line errors, ≤500 rows, choice/number only, drafts) and author bulk-approve. UI: curriculum panel with checklist, sign-off and history on each level page; inline question tagging; Import questions page with template; curriculum status column. Guide: [game-curriculum-guide.md](game-curriculum-guide.md). Tests: `CurriculumTest`. Suite: 63 passed; build passes; import, tagging, submit and admin sign-off checked in browser. **Exit condition (subject-specialist sign-off of real content) is a human task and is not done** — only synthetic demo content exists.
- **2026-11-29 — Phase 9 (Production readiness).** Per-institution rollout (`institutions.game_enabled`, migration `000006`, `GameRollout`, `php artisan game:rollout <id> on|off|default`, audited). Operations commands moved to `routes/game-console.php`: `game:reconcile-ledger` (02:30), `game:health [--fix]` (02:45: ledger, pool shortfall, sign-off drift, empty worlds, stale and expired sessions), `game:student-data <id> --export=… --delete [--force]`. Monitoring: `game.reward_anomaly` (`GAME_DAILY_COIN_ALERT`), `POST game/client-errors` → `game.client_error` (called by `GameCanvas` on load or scene failure). MySQL portability: removed raw-JSON comparisons (seeder idempotency check, tests); CI now runs the full suite on MySQL 8.4 as well as migrate/rollback. CSP: Phaser bundle has no `eval`; `new Function` fallback is unreachable. Accessibility: WAI-ARIA keyboard tabs in the wardrobe. All six game migrations roll back and re-apply on SQLite. Docs: [game-operations-runbook.md](game-operations-runbook.md), [game-release-checklist.md](game-release-checklist.md). Tests: `OperationsTest`. Suite: 67 passed; build passes. **Not done:** test suite on MySQL (no MySQL run here; CI will run it), human sign-offs in the checklist.

- **Teacher question authoring (2026-11-29):** Game management → Write questions. Teachers pick grade → textbook lesson (level/chapter) and write bilingual questions (Sinhala + English) as multiple choice A–D, true/false or numeric, with bold and maths-symbol formatting. Questions are drafts until the author approves them. Migration `2026_11_29_000001` adds `topics.title_en/chapter_number/textbook_part/game_only`, `questions.prompt_en/options_en/explanation_en/format`, `game_levels.title_en` and `game_level_topics`. Quiz snapshots carry English text, so students read either language, and marking is unchanged (a choice answer is still the Sinhala option). `game:import-curriculum {grade}` loads `database/curriculum/grade-N/`. Grade 6: 25 chapters (EPD textbooks Parts I–II, downloaded to the gitignored `/textbooks/`) → 20 levels, 375 bilingual drafts. Open-ended questions stay out of Game Mode (decision D5); they belong in the question bank. See [game-question-authoring-guide.md](game-question-authoring-guide.md).
- **Grade 7 content (2026-11-29):** EPD Grade 7 textbooks downloaded to `/textbooks/grade-7/`. `database/curriculum/grade-7/`: 29 chapters → 20 levels (nine two-chapter levels), 435 bilingual drafts. Imported locally into a new Grade 7 world (created as the demo admin). Covered by `AuthoringTest::test_grade_7_curriculum_imports_into_a_new_grade_7_world`.
- **Grades 8–11 content (2026-11-29):** textbooks in `/textbooks/grade-8…11/` (Sinhala and English Part I from the user's files; English Parts II/III downloaded with approval). `database/curriculum/grade-8…11/`: 30/28/32/25 chapters → 20 levels each, 450/420/480/375 bilingual drafts, imported locally into new worlds with a demo class per grade. Every numeric answer is checked to mark itself correct. Covered by `AuthoringTest::test_grades_8_to_11_import_every_chapter_into_twenty_levels` (data provider, one case per grade). All six grades (6–11) now have starter content; every draft still needs teacher approval.
- **Levels 1–5 playable (2026-11-29):** new `game:ready-levels` command (`App\Domain\Game\LevelReadiness`) approves a level's imported textbook drafts, optionally unlinks non-textbook questions, signs off the mapping when the checklist passes, assigns a bonus game and publishes the level and world. Every step is audited under the administrator. Run locally for Grades 6–11, levels 1–5, with `--textbook-only`: 30 published levels and 690 approved textbook questions. `CurriculumController::checklist` is now public static so the command reuses it. Covered by two `AuthoringTest` cases.
- **Wardrobe v2 (2026-11-30):** original cartoon character art (`apps/web/src/game/Avatar.tsx`), with an outlined chibi style, expressive eyes and a full body. New categories: skin tone (required), headwear and bottoms (optional; every top has default trousers or a skirt). 37 new items (`AvatarCatalog::WARDROBE_V2_ITEMS`), including school corridor and maths classroom scenes. The explorer hat moved to headwear. The wardrobe is a dress-up screen: character stage between two columns of item tiles, a category bar, try-on before buying, and Surprise me. Setup now also picks skin, hair and background. Migration `2026_11_30_000001` upgrades existing installs: new starters are granted and default skin equipped; it does nothing on a fresh install, where GameSeeder adds the items. Covered by two `CharacterTest` cases.
- **Wardrobe v3 (2026-11-30):** the boy and girl now look like separate characters (girls: arched brows, lashes, softer cheeks; boys: bold straight brows), each with their own suggested starting look on the setup page (hair, outfit, shoes, pet). New optional slots: lipstick (`makeup`), sunglasses (`eyewear`), necklaces (`neckwear`), watches (`wrist`) and `pet` (dogs and cats drawn beside the character). 65 new items (`AvatarCatalog::WARDROBE_V3_ITEMS`): modern hair (quiff, fade, spiky, straight, space buns, afro), caps, T-shirts, shirts, frocks (girl rig only), denims, sneakers, gaming headsets and six new scenes. **Pro tier:** new `game_avatar_items.tier` column (`standard` or `pro`); 20 Pro items cost 55–90 coins, are never free starters, and get gold tiles, a PRO badge and a Pro collection filter in the wardrobe. Like all cosmetics they never affect marks. Migration `2026_11_30_000002` adds the column, inserts the items, grants the new free starters to existing characters (nothing is equipped for them) and moves the glasses and sunglasses from accessories to eyewear. Covered by two `CharacterTest` cases.
- **Road maps (2026-11-30):** the world map is now a tall winding road (`apps/web/src/game/RoadMap.tsx`), with level 1 at the bottom and a castle goal at the top. Each grade has its own original theme, matching its world name: 6 jungle island (palms, ponds, crystals), 7 snowy mountains (peaks, pines, cabins, tents), 8 ocean islands joined by boardwalks (boats, lighthouses), 9 desert (pyramids, oases, cacti), 10 engineering city (highway, towers, cranes, wind turbines, solar panels), 11 science region in space (neon road, planets, rockets, labs). Scenery is placed with a seeded generator, so it looks the same on every visit and never covers the road. Level pins are numbered banners with a 3-star row (3 stars at 90%+, 2 at 75%+, 1 for a pass). The student's character stands at the current level, the map opens scrolled there, and the bonus-game gem and List view are kept.
- **Lesson games (2026-11-30):** every Grade 6–11 level (120 in all) now has its own bonus game built from that lesson's topics; the full list is in `docs/game-lesson-games.md`. One catalogue entry, `lesson_game`, with each level's name, style and topics in `game_level_mini_games.launch_config` (`MiniGames/LessonCatalog.php`). About 70 topic question makers (`MiniGames/LessonTopics.php`) create fresh, grade-tuned questions in Sinhala and English on every play. Six play styles (balloon pop, lane runner, treasure chests, rocket launch, card match, sorting bins) are drawn in `apps/web/src/game/lessongame.tsx` with plain buttons, so they work by keyboard and screen reader. Every move goes to `POST /game/mini-game-attempts/{id}/moves`. The server records the first answer per round and judges completion only from those records, so the answer key never reaches the browser. Migration `2026_11_30_000003` switches every level to its lesson game; earlier assignments are kept but turned off, and `down()` restores them. `game:ready-levels` and the teacher "Lesson game" choice keep the right lesson. Covered by `LessonGameTest`, which builds boards for all 120 levels.
- **100 levels per grade (2026-12-01):** every Grade 6–11 world now has 100 levels (600 in all) in textbook lesson order. Each lesson has 2–7 levels by page count, ending with a review level. Each level asks 10 questions from a pool of 12, mixing the textbook questions with 4,227 bilingual questions generated from the lesson topics and marked `generated` in the chapter files, and each level has its own lesson game. XP for passing a level is 50 + 2 × level. `game:plan-levels` (`LevelPlanner`) writes the plan into `database/curriculum/grade-N/`. `game:import-curriculum` creates missing levels and maps each level's planned questions, and `game:ready-levels` accepts levels up to 100. `LessonCatalog` reads the games from the manifests. Locally, levels 1–10 of every grade are published (backup: `database-before-100-levels.sqlite`). Level briefings show the level's own curriculum outcomes in Sinhala or English. See [game-lesson-games.md](game-lesson-games.md).
- **Question banks and rotation (2026-12-01):** levels 1–10 of every grade (60 levels) now have a bank of 50 questions each, built by `LevelPlanner::BANK_POOL`. Richer makers for circle, symmetry, real numbers, logarithms, indices, binary, square roots and patterns supply them; index laws stay gated to Grade 7+ and negative indices to Grade 9+. `QuizService::select` rotates questions: a student's least-seen questions come first, so a retry never repeats until the bank is used up, and the questions given least to other students of the level come first, so classmates get different sets. Covered by `QuestionBankTest`. Local backup: `database-before-question-banks.sqlite`.
- **10-minute quiz time limit (2026-12-01):** every level quiz in Grades 6–11 must be finished within 10 minutes (`GameDefaults::QUIZ_TIME_LIMIT_SECONDS`). Each attempt stores its own deadline (`game_attempts.expires_at`, migration `2026_12_03_000001`), so the server owns the clock. Answers that arrive after the deadline plus 5 seconds' grace are refused with 409 and `timeUp`, and the quiz is submitted with the answers saved in time. An attempt left open past its time is submitted the next time the student opens the quiz, the level, the map or the dashboard, and `game_attempts.timed_out` records it. The quiz page shows a separate countdown that turns amber at 2 minutes and red at 1 minute, with screen-reader announcements at 5 and 1 minutes and at 30 seconds. It submits by itself at 0:00, and the result explains that time ran out. Level pages show "Time limit 10 min". Covered by `QuizTest`.
