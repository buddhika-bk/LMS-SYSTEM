# Game Module Add-on — Development Reference

Source: [AI_Mathematics_Platform_Game_Module_AddOn_Architecture_Report.pdf](AI_Mathematics_Platform_Game_Module_AddOn_Architecture_Report.pdf) (v1.0, 23 Nov 2026).
This file condenses that report for day-to-day development. The PDF is the authority when the two differ.

## Non-negotiable rules

1. **The quiz is mandatory and can never be skipped.** No skip button, route, endpoint or `skipped` quiz state.
2. **The mini-game is optional and can be skipped at any time.** Skipping never revokes a quiz pass or blocks the next level.
3. **Level complete = quiz submitted AND score ≥ configured pass %.** The next level unlocks from the saved quiz result only.
4. **Laravel is authoritative** for eligibility, marking, pass/fail, XP, coins, purchases and unlocks. Never trust client-sent marks, correctness, XP, coins, balances, unlock flags or completion.
5. **No answer keys or marking snapshots** in student API responses, Phaser, or local storage.
6. **Additive only.** Reuse existing auth, users, students, grades, classes, teacher assignment, question bank, curriculum, assessment, analytics and AI tutor. No duplicate core entities.
7. **Only teacher-approved questions** enter the game pool. AI may suggest revision content but never creates or publishes questions.
8. Cosmetics never affect marks, difficulty, hints, timers or progression.

## Confirmed design

| Area | Decision |
| --- | --- |
| Integration | Game Mode inside the existing platform (student dashboard + teacher/admin Game Management) |
| Frontend | Existing React + TypeScript; **Phaser 3** for 2D scenes only |
| Backend | Existing Laravel modular monolith; new `Game` domain |
| Database | Existing MySQL |
| Worlds | Grade 6–11, one world each, 20 configurable levels per world |
| Characters | Male/female base (changeable later), full layered customization, one profile per student per grade |
| Content | Teacher-created/approved questions mapped to the Sri Lankan curriculum |

## Current codebase vs. the report (gaps to handle)

- The platform today is **Grade 6 only**; the game targets Grades 6–11. Check how grades are modelled before adding worlds.
- Frontend is flat (`apps/web/src/*.tsx`), not `src/features/...`. Put the game under `apps/web/src/features/game/` as the report suggests, or adapt to the existing style — decide in Phase 0.
- Backend `apps/api/app/Domain/` holds flat classes (`Progress.php`, `WorkspaceAccess.php`, …). Add `app/Domain/Game/` as a sub-folder.
- Local native dev uses SQLite; Docker uses MySQL 8.4. Migrations must work on both.
- `phaser` is not installed yet.

## Layers and trust boundaries

| Layer | Does | Must not |
| --- | --- | --- |
| React shell | Navigation, map panels, quiz UI, avatar/wardrobe, teacher/admin pages, accessible alternatives | Calculate official marks, coins or unlocks |
| Phaser runtime | Render 2D maps, movement, matching/puzzle mechanics | Access the DB or hold answer keys |
| Laravel Game domain | Question selection, snapshots, marking, progression, rewards, inventory | Trust client scores/XP/coins/completion |
| Existing Question domain | Question content, approvals, topics, curriculum mapping | Be duplicated |
| MySQL | Profiles, attempts, snapshots, progress, ledger | Be reached from the browser |
| AI service | Optional revision suggestions / grounded explanations | Publish unapproved questions |

React mounts Phaser only on map/mini-game routes. Phaser talks to React via an adapter/event bus; the adapter calls authenticated Laravel endpoints.

## Student journey

1. Open Game Mode → load current grade world + grade profile
2. Choose character (male/female base, customize, save)
3. Map: 20 nodes — locked / available / in-progress / completed
4. Start level → Laravel creates/resumes attempt and snapshots randomized questions
5. Answer quiz (save, pause/resume; no skip)
6. Submit → server-side marking, pass/fail
7. Pass → unlock next level · Fail → stays locked, show revision + retry
8. Result page: **Play Bonus Game** / **Skip for Now**
9. Rewards awarded once; mini-game reward only after validated completion
10. Next grade → new profile, old profile/history kept

Mini-game status: `not_started | in_progress | completed | skipped | abandoned` (independent of quiz).

## Grade worlds

| Grade | World | Style |
| --- | --- | --- |
| 6 | Wonderwood Discovery Island | Colourful forest/island, rounded shapes, large nodes |
| 7 | Mountain Expedition | Cartoon mountains, caves, bridges, observatory |
| 8 | Ocean Research Archipelago | Islands, underwater labs, navigation routes |
| 9 | Desert Research Route | Semi-realistic city, grid, map legend |
| 10 | Modern Engineering City | Mature urban map, transit, construction |
| 11 | Advanced Science Region | Research campus, terrain contours, final challenge |

Grades 6–8 playful but uncluttered; 9–11 mature (legends, grids, scale, restrained effects). Mobile pan/zoom, touch-sized nodes, accessible list alternative, legend not reliant on colour alone.

## Character customization

Categories: base (male/female), hair (styles + colours), face, clothing, outerwear, shoes, accessories (glasses, sunglasses, hats, bags, badges), profile background. Live preview, reset, save, cancel. Persist equipped item IDs per student-grade profile.

Layered sprite parts with shared anchors and z-order. Equip only owned + compatible items. Free starter outfits. Switching base keeps owned items (incompatible ones unequipped temporarily).

## Levels and question selection

Default question counts (configurable, not hard-coded):

| Levels | Questions |
| --- | --- |
| 1–5 | 10, 11, 12, 13, 14 |
| 6–10 | 15, 16, 17, 18, 20 |
| 11–15 | 21, 22, 23, 24, 25 |
| 16–20 | 27, 29, 31, 33, 35 |

- Map each question to grade, curriculum version, topic, learning outcome, difficulty, type, marks, marking scheme.
- Pool target: 2–3× required count (35-question level → 70–90 approved candidates). Too small → warn/block publish.
- Randomize **at level start**, not on refresh. Balance topic/difficulty quotas, no duplicates in an attempt, prefer not-recently-seen.
- Immutable attempt snapshot: content/version, marking version, marks, display order. Edits to source questions never change history.
- Difficulty rises through reasoning steps and topic integration, not just question count.

## Mini-games (original designs only)

| Game | Mechanic | Focus | Grades |
| --- | --- | --- | --- |
| Number Runner | Pick correct gates / collect target values on a route | Operations, integers, fractions, estimation | 6–8 (occ. 9) |
| Equation Match | Swap tiles matching by maths rule (equivalent value, factor pair, target sum) | Factors, fractions, patterns, algebra | 6–10 |
| Shape Builder | Rotate/place pieces to hit shape/angle/area target | Angles, symmetry, area, congruence | 6–9 |
| Treasure Logic Grid | Clues + elimination to find a place | Sets, logic, coordinates, probability | 7–11 |
| Bridge Builder | Calculate dimensions before building | Perimeter, area, ratio, Pythagoras, trig | 7–11 |
| Route Planner | Plan by distance/time/scale/cost | Scale, graphs, rates, coordinates | 8–11 |
| Data Detective | Interpret charts, pick evidence-based conclusions | Statistics, probability | 8–11 |
| Algebra Lock | Solve multi-step expressions to open doors | Equations, inequalities, algebraic fractions | 8–11 |
| Strategy Arena | Turn-based tactical board | Sequences, matrices, transformations, probability | 9–11 |
| Math Duel | Non-violent puzzle guardian/robot; reasoning unlocks moves | Mixed | 6–11 |

Do not copy Candy Crush or any commercial game's names, art, sounds, characters, layouts or UI. Math Duel: no weapons or realistic violence.

Mix by grade band — 6–8: 60% visual/creative, 25% logic/building, 15% light strategy · 9: 35/35/30 logic, multi-step/route, strategy/data · 10–11: 15% simple visual, 45% advanced reasoning, 40% strategy/data/integrated.

## Curriculum mapping

Store curriculum version, textbook edition, chapter/topic and learning outcome on every level/question mapping; teacher/subject specialist approves. Verify current syllabus (especially the Grade 6 transition) against e-Thaksalawa:
- Index: https://e-thaksalawa.moe.gov.lk/lcms/course/index.php?categoryid=29
- Course IDs — G6: 288 · G7: 451 · G8: 531 · G9: 817 · G10: 842 · G11: 799 (`/lcms/course/view.php?id=<id>`)

Illustrative topics per grade are in PDF §9.

## UI pages

Game dashboard · World map · Level briefing · Quiz player (no skip control) · Quiz result · Mini-game (pause, mute, reduced motion, Skip Game) · Character setup · Wardrobe · Achievements · Teacher management. Mobile level details in a bottom sheet. Quiz UI stays outside the canvas.

## Frontend structure (suggested)

```
src/features/game/
  pages/       GameDashboardPage, WorldMapPage, LevelBriefingPage, LevelQuizPage, QuizResultPage,
               MiniGamePage, CharacterSetupPage, WardrobePage, AchievementsPage
  components/  GameLayout, WorldMapPanel, LevelNode, LevelDetailsSheet, XPProgressBar, AvatarPreview, QuizQuestionCard
  engine/      GameCanvas.tsx, GameEngineFactory.ts, GameEventBus.ts, assetManifest.ts
    scenes/    Boot, Preload, WorldMap, NumberRunner, EquationMatch, ShapeBuilder, TreasureLogic,
               BridgeBuilder, RoutePlanner, StrategyArena
    systems/   Input, Animation, Audio, SessionReporter
  services/gameApi.ts  hooks/  stores/  types/  utils/
```
Lazy-load Phaser; one instance per active route, destroyed on unmount. Lazy-load only the active world's assets. Test Sinhala glyphs on Android/desktop.

## Backend structure (suggested)

```
app/Domain/Game/
  Models/ Policies/ DTOs/ Events/ Listeners/ Jobs/ Exceptions/
  Actions/   CreateWorld, PublishLevel, StartQuizAttempt, SelectAttemptQuestions, SaveQuizAnswer,
             SubmitQuizAttempt, SkipMiniGame, CompleteMiniGame, CompleteLevel, UnlockNextLevel,
             AwardXp, AwardCoins, PurchaseAvatarItem, EquipAvatarItem
  Services/  QuestionSelectionService, CurriculumEligibilityService, AttemptSnapshotService,
             GameProgressService, MiniGameSessionService, RewardLedgerService, AvatarCatalogService
tests/Feature/Game/  tests/Unit/Game/
```
Thin controllers; Form Requests, Policies, Actions, Services, Events/Jobs, DB transactions. Enforce class scope and ownership in Policies.

## New tables

| Table | Key columns / constraints |
| --- | --- |
| game_worlds | grade_id FK, name, slug UNIQUE, curriculum_version_id, theme_config JSON, status, published_at |
| game_levels | world_id FK, level_number, title, topic_summary, question_count, pass_percentage, xp_reward, status; UNIQUE(world_id, level_number) |
| game_level_questions | level_id FK, question_id FK, topic_id, difficulty_weight, is_active; UNIQUE(level_id, question_id) |
| game_mini_games | code UNIQUE, title, game_type, config_schema JSON, asset_manifest, status |
| game_level_mini_games | level_id FK, mini_game_id FK, launch_config JSON, bonus_xp, bonus_coins, is_active |
| student_game_profiles | student_id FK, world_id FK, base_presentation, character_name, character_config JSON, total_xp, coin_balance_cache, status; UNIQUE(student_id, world_id) |
| student_game_progress | profile_id FK, level_id FK, state, best_score, completed_at; UNIQUE(profile_id, level_id) |
| game_attempts | profile_id FK, level_id FK, attempt_number, status, total_questions, score, percentage, started_at, submitted_at, idempotency_key |
| game_attempt_questions | attempt_id FK, question_id FK, content_snapshot JSON, marking_snapshot JSON, display_order, marks_available; UNIQUE(attempt_id, display_order) |
| game_attempt_answers | attempt_question_id FK, answer_payload JSON, awarded_marks, is_correct, answered_at; UNIQUE(attempt_question_id) |
| game_mini_game_attempts | profile_id FK, level_id FK, mini_game_id FK, status, session_token_hash, objective_state JSON, started_at, completed_at, skipped_at |
| game_avatar_items | item_code UNIQUE, category, compatibility JSON, asset_key, price_coins, unlock_rule JSON, status |
| student_avatar_items | profile_id FK, item_id FK, acquired_at, source_type; UNIQUE(profile_id, item_id) |
| student_avatar_equipment | profile_id FK, category, item_id FK; UNIQUE(profile_id, category) |
| game_rewards | reward_code UNIQUE, reward_type, reward_value JSON, unlock_rule JSON, status |
| student_game_rewards | profile_id FK, reward_id FK, source_type, source_id, awarded_at |
| game_transactions | profile_id FK, transaction_type, amount, balance_after, source_type, source_id, idempotency_key (unique per profile) |
| game_achievements | code UNIQUE, criteria JSON, reward_id FK, status |
| student_achievements | profile_id FK, achievement_id FK, achieved_at; UNIQUE(profile_id, achievement_id) |
| game_audit_logs | actor_user_id, action, target_type, target_id, metadata JSON, created_at |

Index profile/level IDs, attempt status, timestamps. Restrictive FKs on historical attempts. Archive published content instead of deleting. Coin ledger append-only; balance cache must reconcile to ledger totals.

## API (`/api/v1`)

| Method | Endpoint | Purpose |
| --- | --- | --- |
| GET | /game/dashboard | Current grade profile, XP, coins, level, rewards |
| GET | /game/worlds | Worlds available to student |
| GET | /game/worlds/{worldId}/map | 20 nodes + states |
| GET | /game/levels/{levelId} | Level detail + eligibility |
| POST | /game/levels/{levelId}/quiz-attempts | Start/resume (Idempotency-Key) |
| GET | /game/quiz-attempts/{id} | Restore snapshot + saved answers |
| PUT | /game/quiz-attempts/{id}/answers/{questionId} | Save answer |
| POST | /game/quiz-attempts/{id}/submit | Server marking, pass/fail |
| POST | /game/levels/{levelId}/mini-game-attempts | Start optional game |
| POST | /game/mini-game-attempts/{id}/skip | Record skip |
| POST | /game/mini-game-attempts/{id}/complete | Validate completion evidence |
| GET/PUT | /game/character | Read/save grade character |
| GET | /game/avatar-items | Catalog + owned |
| POST | /game/avatar-items/{id}/purchase | Atomic purchase |
| PUT | /game/avatar-equipment/{category} | Equip owned compatible item |
| GET | /teacher/game/reports | Assigned-class progress |
| CRUD | /teacher/game/* | Teacher content in scope |
| CRUD | /admin/game/* | Global worlds, levels, rewards, items |

Start-quiz response includes `"can_skip": false`. After a mini-game skip the frontend re-fetches dashboard/map state.

## Rewards

| Source | Rule | Control |
| --- | --- | --- |
| Quiz completion | XP per level/result | Server-calculated, idempotent |
| First level pass | One-time XP/badge | Unique source reference |
| Mini-game completion | Optional bonus XP/coins | Validated session; skip earns nothing |
| Achievement | Milestones/consistency | Unique constraint |
| Cosmetic purchase | Spend coins | Balance check + debit + grant in one transaction with row locks |
| Grade completion | World badge | One-time; archive grade profile |

## Roles

Super-admin: global config. Institution admin: own content/users. Teacher: content + progress for assigned classes only. Student: own profile, attempts, inventory. Enforce in Laravel Policies.

Teacher/admin manage: worlds, levels (count, pass mark, retry, rewards), question mapping with pool/coverage view, mini-game config, character catalogue, unlock rules, student progress, reports.

## Security, privacy, accessibility

- Ownership check on every profile, attempt, item and mini-game session.
- Rate-limit attempt creation, answer saves, submits, mini-game sessions, skips, purchases.
- Opaque server-issued mini-game session tokens; store hashes; validate objectives server-side.
- Transactions, row locks, unique constraints, idempotency keys against replay/races.
- No public leaderboards by default (opt-in, class-only aliases if ever enabled). No open chat or unmoderated UGC.
- Guardian consent, retention/deletion, incident response; Sri Lankan privacy/child-safety review.
- Sinhala fonts, keyboard focus, screen-reader labels, reduced motion, mute, touch targets, accessible quiz/map alternatives. No mini-game is the only route to learning content.

## Acceptance tests

Male/female selection preserves progress on change · only owned/compatible items equip · per-grade profiles keep history · no UI/API quiz bypass · mini-game skip still unlocks after pass · quiz fail keeps level locked with retry · approved-only, no-duplicate randomization · refresh restores same order + answers · source edits don't change snapshots · duplicate submit gives no duplicate XP/coins/badge/unlock · forged mini-game completion rejected · purchase replay can't double-spend · teacher can't see other classes · touch works and only active assets load · accessible quiz and list map exist.

## Roadmap

| Phase | Work | Exit condition |
| --- | --- | --- |
| 0 Audit | Inspect repo, auth, models, question bank, curriculum, tests | No duplicate entities; integration plan approved |
| 1 Foundation | Migrations, Game domain, policies, feature flags | Existing regression tests pass |
| 2 World map | World/level records, dashboard, map, accessible list | Six worlds configurable |
| 3 Character | Bases, layered avatar, wardrobe, grade profiles | Customization persists |
| 4 Quiz | Mapping, random snapshot, marking, retry | Quiz unskippable; snapshots stable |
| 5 Mini-game runtime | Phaser shell, session adapter, skip/complete | Skip never blocks passed quiz |
| 6 Mini-games | Equation Match, Shape Builder, Number Runner, strategy | Grade mechanics tested |
| 7 Rewards | XP, coin ledger, achievements, cosmetics, reports | Ledger + idempotency pass |
| 8 Curriculum | Teacher-approved questions + level mapping | Subject specialist sign-off |
| 9 Production | Security, a11y, performance, monitoring, backup | Release checklist signed |

**First vertical slice:** Grade 6 dashboard, one map with 20 level slots, male/female character setup, wardrobe, mandatory quiz with immutable randomized snapshot, one Equation Match mini-game, Skip Game, XP/coin ledger, teacher mapping. Prototype a Grade 10/11 mature map in parallel.

## Deployment

Existing pipeline and DB; add only migrations, bundle assets, env config. Back up before migrating, have a rollback plan, roll out behind feature flags. Versioned assets on object storage/CDN with immutable names. Separate dev/staging/prod manifests. Monitor API failures, submit errors, mini-game crashes, asset-load errors, unusual reward transactions. Test MySQL restore. Audit teacher publishing, mapping, reward config and admin changes.
