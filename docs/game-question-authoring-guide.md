# Writing Game Mode questions — teacher guide

This page explains how teachers add quiz questions to Game Mode, lesson by lesson, in Sinhala and English.

**Where:** sign in as a teacher → **Game management** → **Write questions** (`/game/manage/questions`).

---

## 1. Choose the grade and lesson

1. **Grade** — choose 6, 7, 8, 9, 10 or 11. A grade shows "(no world yet)" until an administrator creates its game world (Game management → Create world). You only see grades you teach.
2. **Lesson (level)** — lessons are listed in textbook order, for example *Level 7 · Chapter 9: Fractions*. Each game level covers one textbook chapter. Where Grade 6 has more chapters than levels, one level covers two short chapters (5 + 6, 7 + 8, 15 + 16, 18 + 19, 22 + 23), and each chapter appears as its own lesson in the list.

The line under the pickers shows the level's status, how many **approved** questions it has against how many a quiz needs, and how many drafts are waiting for approval.

## 2. Write the question

| Field | What to enter |
| --- | --- |
| **Question type** | **Multiple choice** (four options A–D), **True / False**, or **Numeric answer** (the student types a number). |
| **Question (Sinhala)** and **Question (English)** | Both are required. Students see the language they chose in the app. |
| **Answer Option A–D** | For multiple choice: each option in Sinhala and English, side by side. All four must be filled in and different. |
| **Correct answer** | Click the round button next to the correct option (it turns green and says *Correct*). For True / False choose True or False. For a numeric answer type the value, e.g. `12`, `0.75`, `3/4` or `-4`. |
| **Explanation, difficulty, learning outcome** | Optional, under *Explanation and extra details*. Explanations are for teachers and reports; students never see answer keys. |

**Formatting.** Above each question box there is a small toolbar:
- **B** makes the selected words bold (they appear between `**` marks, e.g. `**circle**`).
- Symbol buttons insert × ÷ − = ≠ < > ≤ ≥ ² ³ √ π ° ½ ¼ ¾ at the cursor.
- Press Enter for a new line.

The **How students see it** box previews the formatted question.

**Good practice**
- Keep one idea per question and use words from the textbook.
- Make the wrong options believable (common mistakes), not silly.
- Check that the English and Sinhala say the same thing and that the options are in the same order (A in Sinhala = A in English).
- Do not rely on pictures; questions are text only for now.
- Open-ended questions that a teacher must mark do not belong in Game Mode, because a passed quiz unlocks the next level immediately. Put them in the normal Question bank for practice or assignments.

## 3. Save, check and approve

1. **Save as draft.** New questions are always drafts. Students never see drafts.
2. Read the question in the list on the right. It shows the question in both languages, its type, difficulty and the correct answer.
3. **Edit** fixes a draft (only the author can edit, and only while it is a draft).
4. **Approve.** Tick your drafts (or **Select my drafts**) and press **Approve selected**. Approved questions join the level's question pool straight away.

An approved question cannot be edited, so past quiz results stay accurate. To replace one, write a corrected question, approve it, and deactivate the old one on the level's **Level question pool** page.

## 4. How questions reach students

- When a student starts a level, the server picks the level's quiz questions at random from its **approved, active** pool, spread across the level's chapters, and shuffles multiple-choice options. Aim for at least twice the quiz length in the pool so retries feel fresh.
- A level can be published only when its pool has enough approved questions and, in production, a second teacher or an administrator has signed off the curriculum mapping (see [game-curriculum-guide.md](game-curriculum-guide.md)).
- Students answer in Sinhala or English; marking is identical in both.

## 5. Starter content for Grade 6 (draft)

A starter set of **375 bilingual draft questions** (15 per chapter, all 25 Grade 6 chapters) was written to follow the official NIE syllabus and the Educational Publications Department Grade 6 Mathematics textbooks, Parts I and II. It mixes multiple choice, true/false and numeric questions at three difficulty levels.

They are **drafts written by the development team, not by a subject specialist**. Before students use them, a teacher must read each question, correct anything that does not match the textbook's wording or method, and approve it.

Load them into a school with:

```powershell
php artisan game:import-curriculum 6 --institution=<id> --author=<teacher user id>
```

- Running the command again never duplicates questions.
- It names each level after its chapter(s), links the chapters, and fills the level's curriculum version, textbook edition, chapter and learning outcomes.
- It never publishes a level or approves a question.
- The source files are in `apps/api/database/curriculum/grade-6/`: `manifest.json` lists the levels and chapters, and `chapter-XX.json` holds each chapter's questions.

## 6. Starter content for Grade 7 (draft)

**435 bilingual draft questions** (15 per chapter, all 29 Grade 7 chapters), written from the EPD Grade 7 Mathematics textbooks, Parts I and II. Grade 7 has 29 chapters for 20 levels, so nine levels cover two neighbouring chapters (1 + 2, 3 + 4, 5 + 6, 16 + 17, 19 + 20, 21 + 22, 23 + 24, 26 + 27, 28 + 29).

An administrator first creates the Grade 7 world (Game management → Create world), then:

```powershell
php artisan game:import-curriculum 7 --institution=<id> --author=<teacher user id>
```

The authoring screen shows a grade only to teachers who have a class in that grade. The author named in the command must teach a Grade 7 class to review and approve these drafts on screen.

## 7. Starter content for Grades 8–11 (draft)

Every grade has 15 hand-written bilingual drafts per chapter, a mix of multiple choice, true/false and numeric questions. Since 2026-12-01 each grade has 100 levels (2–7 per lesson, ending with a review level) of 10 questions each; the planner adds bilingual multiple-choice questions generated from the lesson topics (`"generated": true`) so every level has a pool of 12. See [game-lesson-games.md](game-lesson-games.md).

| Grade | Chapters | Textbooks | Two-chapter levels | Drafts |
| --- | --- | --- | --- | --- |
| 8 | 30 | Parts I–II | 2 + 3, 4 + 5, 6 + 7, 10 + 11, 13 + 14, 15 + 16, 17 + 18, 20 + 21, 23 + 24, 28 + 29 | 450 |
| 9 | 28 | Parts I–III | 3 + 4, 5 + 6, 9 + 10, 11 + 12, 16 + 17, 21 + 22, 24 + 25, 26 + 27 | 420 |
| 10 | 32 | Parts I–II | 1 + 2, 3 + 4, 6 + 7, 8 + 9, 10 + 11, 12 + 13, 16 + 17, 19 + 20, 22 + 23, 25 + 26, 27 + 28, 31 + 32 | 480 |
| 11 | 25 | Parts I–III | 2 + 3, 4 + 5, 6 + 7, 19 + 20, 23 + 24 | 375 |

For each grade, an administrator creates the world, then:

```powershell
php artisan game:import-curriculum <grade> --institution=<id> --author=<teacher user id>
```

The author must teach a class in that grade to see the drafts on screen. Running the import again is safe: questions already imported are skipped.

**Check these before approving:**
- Some Sinhala lesson titles were not taken from a Sinhala book: Grade 10 chapters 19–32 and all of Grade 11 use standard Sinhala textbook terms, written from the English books (the Sinhala Parts II/III were not downloaded). Compare them with your Sinhala-medium book and correct them in the drafts.
- Numeric answers are marked exactly. Where a question needs rounding, the prompt says so, for example "to 2 decimal places".
- Questions that rely on a diagram in the textbook were rewritten to give the facts in words.

## 8. Making the first levels playable quickly

To open the first levels of a grade from its imported textbook questions without approving them one by one, an administrator runs:

```powershell
php artisan game:ready-levels <grade> --levels=1-5 --institution=<id> --reviewer=<administrator id> --textbook-only
```

For each listed level, the command:
1. approves the level's imported textbook drafts;
2. with `--textbook-only`, unlinks any other questions from the level's quiz (they stay in the question bank);
3. signs off the curriculum mapping, but only if the checklist passes;
4. adds a bonus game if the level has none, rotating through the games allowed for that grade;
5. publishes the level, and publishes the world if it was still a draft.

Every step is recorded in the audit log under the named administrator. Running it again changes nothing. Teachers can still edit, unlink or archive any of these questions afterwards.

**Current state (2026-11-29, local database):** levels 1–5 of Grades 6–11 are published and use only textbook questions (690 approved). Grade 11 has only one bonus game, Strategy Arena, for all five levels, because it is the only active game for Grade 11. Levels 6–20 are still drafts.
