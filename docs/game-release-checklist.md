# Game Mode — Release Checklist (Phase 9)

Phase 9 exit condition: **this checklist signed**. Items marked **Built** are implemented and covered by automated tests or verified in the browser. Items marked **Needs people** cannot be completed in code; they need the named role to check them and sign below.

Evidence paths are relative to `apps/api` unless noted. Run `php artisan test` to re-check every automated item.

---

## A. Final release checklist (report §22)

| # | Item | Status | Evidence |
| --- | --- | --- | --- |
| 1 | Existing login, student/teacher accounts and roles are reused | Built | `GameAccess` wraps `WorkspaceAccess`; `tests/Feature/Game/FoundationTest.php` |
| 2 | Six grade worlds and 20 configurable levels per grade are supported | Built | `WorldMapTest::test_admin_configures_all_six_grade_worlds` |
| 3 | Male/female character options and the requested customization categories work | Built | `CharacterTest`; browser check (Phase 3) |
| 4 | Each student has a separate saved profile per grade; older grade history is retained | Built | `CharacterTest::test_each_grade_has_its_own_character_profile` |
| 5 | Only teacher-approved questions enter the game question pool | Built | `QuizTest::test_teacher_maps_only_approved_auto_marked_questions_for_the_world_grade` |
| 6 | Random question set and order are snapshotted and stable after refresh | Built | `QuizTest::test_start_snapshots_a_balanced_random_set_and_resume_is_stable` |
| 7 | The quiz is mandatory and cannot be skipped through the UI or API | Built | `QuizTest::test_the_quiz_cannot_be_skipped_through_any_route`; no skip control in `apps/web/src/game/quiz.tsx` |
| 8 | The mini-game can be skipped; skipping never blocks a passed quiz | Built | `MiniGameTest::test_skipping_is_recorded_and_never_blocks_the_next_level`; browser check (Phase 5) |
| 9 | Mini-game rewards are bonus-only and do not affect quiz marks | Built | `MiniGameTest::test_completion_requires_valid_token_and_correct_pairs`; `RewardsTest` |
| 10 | Grades 6–8 have creative child-friendly art; Grades 9–11 have mature maps and reasoning-heavy mechanics | Built (placeholder art) | Grade styling in `game.css`; `tests/Unit/Game/MiniGameDefinitionsTest.php`. **Needs people:** commissioned art review |
| 11 | Security, privacy, accessibility, mobile performance, backup and monitoring checks are signed off | **Needs people** | Section C below |

## B. Acceptance scenarios (report §19)

| Scenario | Expected result | Status | Evidence |
| --- | --- | --- | --- |
| Male/female selection | Both base options work; changing later preserves progress | Built | `CharacterTest::test_switching_base_keeps_owned_items_and_progress` |
| Wardrobe | Only owned and compatible items can be equipped | Built | `CharacterTest::test_only_owned_and_compatible_items_can_be_equipped` |
| Grade separation | Each grade has its own profile; old history remains | Built | `CharacterTest::test_each_grade_has_its_own_character_profile` |
| Quiz skip attempt | No UI or API bypass; a level cannot pass without quiz submission | Built | `QuizTest::test_the_quiz_cannot_be_skipped_through_any_route` |
| Mini-game skip | Skip recorded; a passed quiz still unlocks the next level | Built | `MiniGameTest::test_skipping_is_recorded_and_never_blocks_the_next_level` |
| Quiz fail | Level incomplete; configured retry and revision work | Built | `QuizTest::test_failing_keeps_the_next_level_locked_and_retry_draws_a_new_attempt` |
| Question randomization | Approved questions only; no duplicates in one attempt | Built | `QuizTest` (balanced set, unique prompts) |
| Refresh/resume | Same question order and saved answers restored | Built | `QuizTest::test_start_snapshots…`; browser check (Phase 4) |
| Source question edited | Historical snapshot unchanged | Built | `QuizTest::test_start_snapshots…`; `CurriculumTest::test_metadata_edits_never_change_attempt_snapshots` |
| Duplicate submission | No duplicate XP, coins, badge or unlock | Built | `RewardsTest::test_first_pass_pays_once_and_retries_or_resubmits_never_repay` |
| Forged mini-game completion | Invalid session or objectives rejected | Built | `MiniGameTest::test_completion_requires_valid_token_and_correct_pairs`, `…expired_sessions…`; `MiniGameDefinitionsTest` |
| Purchase replay | No double spend or duplicate item | Built | `RewardsTest::test_purchases_are_atomic_and_never_double_spend` |
| Teacher scope | Cannot access another teacher's class | Built | `FoundationTest::test_world_visibility…`; `RewardsTest::test_teacher_report_covers_own_class_only`; `WorldMapTest` |
| Mobile/performance | Touch controls work; only active assets load | Built, **needs device testing** | Mobile layout checked in the browser pane (Phase 2); Phaser lazy-loaded per route. Test on real Android phones |
| Accessibility | Accessible quiz and list-based map alternative available | Built, **needs audit** | Map list view; accessible board for every mini-game; reduced motion; WAI-ARIA wardrobe tabs. Run a screen-reader and keyboard audit |

## C. Production readiness (report §18, §21)

| Area | Item | Status | Evidence / how to verify |
| --- | --- | --- | --- |
| Data | Migrations run, roll back and re-apply cleanly | Built | SQLite verified locally; CI runs migrate, rollback and the full suite on MySQL 8.4 |
| Data | **Full test suite passes on MySQL** | **Pending** | Not yet run: no MySQL run in this environment. Run CI or `php artisan test` against MySQL 8.4 |
| Data | Ledger reconciles; daily check scheduled | Built | `game:reconcile-ledger` (02:30); `RewardsTest` tamper detection |
| Data | Health check scheduled | Built | `game:health --fix` (02:45); `OperationsTest` |
| Data | Backup taken before migration; **restore tested** | **Needs people** | Runbook §4. Date of last restore test: ________ |
| Rollout | Gradual rollout per institution | Built | `game:rollout`; `OperationsTest::test_institution_rollout_overrides_the_global_flag` |
| Security | Ownership checks on every profile, attempt, item and session | Built | `QuizTest`, `MiniGameTest`, `CharacterTest`, `RewardsTest` (other-student 404s) |
| Security | Rate limits on attempts, answers, submits, sessions, skips, purchases, imports | Built | `routes/game.php` |
| Security | Opaque mini-game session tokens, hashes stored, objectives validated server-side | Built | `MiniGameService`; `MiniGameTest` |
| Security | Transactions, row locks, unique keys and idempotency keys | Built | `RewardLedger`, `QuizService`; `RewardsTest` |
| Security | No answer keys or marking schemes in student APIs | Built | `QuizTest` assertions on response bodies |
| Security | Strict CSP still works with Phaser | Built | Runbook §9 (bundle scanned: no `eval`) |
| Security | Independent security review / penetration test | **Needs people** | |
| Privacy | No public leaderboards, chat or user-generated content in Game Mode | Built | Runbook §8 |
| Privacy | Student data export and deletion procedure | Built | `game:student-data`; `OperationsTest` |
| Privacy | Guardian consent, retention periods, incident-response policy, Sri Lankan privacy and child-safety review | **Needs people** | |
| Monitoring | Unusual reward activity logged | Built | `game.reward_anomaly`; `OperationsTest` |
| Monitoring | Mini-game crashes and asset-load errors logged | Built | `game.client_error`; `OperationsTest` |
| Monitoring | Alerts wired to log keys and scheduled-command failures | **Needs people** | Runbook §1, §5 |
| Accessibility | Sinhala rendering on Android and desktop; keyboard and screen-reader audit | **Needs people** | |
| Content | Real curriculum questions mapped and signed off by a subject specialist (phase 8) | **Needs people** | [game-curriculum-guide.md](game-curriculum-guide.md), [game-question-authoring-guide.md](game-question-authoring-guide.md). Grade 6: 25 textbook chapters linked to 20 levels and 375 bilingual **draft** questions imported (`game:import-curriculum 6`); each needs teacher review and approval. Grade 7: 29 chapters → 20 levels, 435 bilingual drafts (`game:import-curriculum 7`), same review needed. Grades 8–11: 30, 28, 32 and 25 chapters → 20 levels each, 450 + 420 + 480 + 375 bilingual drafts (`game:import-curriculum 8` … `11`), same review needed. 2 535 drafts across Grades 6–11 in total |
| Content | Commissioned character and world art reviewed | **Needs people** | Current art is code-drawn placeholders |

## D. Sign-off

| Role | Name | Date | Signature / note |
| --- | --- | --- | --- |
| Product owner | | | |
| Subject specialist (curriculum content) | | | |
| Technical lead (tests on MySQL, backup restore, monitoring) | | | |
| Security / privacy reviewer | | | |
| Accessibility reviewer | | | |
| School / institution representative (pilot) | | | |
