# Game Mode — Curriculum Content Guide (Phase 8)

For teachers, subject specialists and administrators preparing Game Mode levels. This is the human part of the roadmap: the software checks the rules, but **people write, check and sign off the mathematics**.

Reference: [game-module-architecture.md](game-module-architecture.md) §7 (levels and question bank) and §9 (Sri Lankan curriculum mapping).

---

## 1. What "ready" means for one level

A level can be published when all of these are true:

| Requirement | Where it is checked |
| --- | --- |
| Curriculum version, textbook/module edition, chapter/topic and at least one learning outcome are recorded | Level page → **Curriculum mapping** |
| At least as many approved **choice** or **number** questions as the level asks are mapped (aim for 2–3×, e.g. 70–90 for a 35-question level) | Level page → pool count |
| Every mapped question has a **difficulty (1–5)** and a **learning outcome** | Level page → "Needs tags" |
| A **second teacher or an administrator** has signed the mapping off | Level page → **Sign off** |

Free-text questions are not used in Game Mode because they need teacher marking; keep using them in Assignments.

Editing an approved mapping, adding questions to it, or changing a mapped question's tags sends it back to **Draft** for a new review. A level that is already published stays published while it is re-reviewed.

> Administrators can switch the sign-off requirement off with `GAME_REQUIRE_CURRICULUM_SIGNOFF=false`. Leave it on for real classes.

## 2. Step by step

1. **Check the syllabus.** Open the official e-Thaksalawa course for the grade (links below) and the textbook or module edition your school is authorised to use. Check for curriculum transition notices, especially Grade 6.
2. **Write questions.** Either one at a time in **Question bank**, or many at once with **Game management → Import questions** (CSV, below). Every imported question starts as a draft.
3. **Approve your questions.** Only the author can approve their own drafts — read each one carefully, including the answer.
4. **Map questions to a level.** Game management → choose the world → **Questions** on the level. Select approved questions; spread them across the level's topics.
5. **Tag every mapped question** with difficulty and learning outcome (**Tag** button next to each question).
6. **Fill in the curriculum mapping** at the top of the level page and press **Save**.
7. **Submit for sign-off.** The checklist shows anything still missing.
8. **Reviewer signs off.** A different teacher (or an administrator) opens the level, checks the mapping and questions against the syllabus, and presses **Sign off** — or **Request changes** with a note.
9. **Publish** the level from the world's level table.

## 3. CSV import format

Download the template from the import page, or use this header row (column names are not case-sensitive):

```
topic,type,prompt,options,answer,explanation,marks,difficulty,learning_outcome
```

| Column | Required | Rules |
| --- | --- | --- |
| `topic` | yes | Topic slug (e.g. `fractions`) or the exact topic title as shown in Math lessons |
| `type` | yes | `choice` or `number` |
| `prompt` | yes | Up to 1800 characters. Sinhala is fine. Use quotes if the prompt contains commas or line breaks |
| `options` | choice only | 2–8 different options separated by `|` |
| `answer` | yes | For choice: exactly one of the options. For number: a number, decimal or fraction (`12`, `0.5`, `3/4`); equivalent forms are accepted when marking |
| `explanation` | no | Worked solution, up to 2500 characters (not shown to students in Game Mode) |
| `marks` | no | 1–50, default 1 |
| `difficulty` | yes | 1 (easiest) to 5 |
| `learning_outcome` | yes | Up to 255 characters, ideally the outcome wording from the syllabus |

Save the file as **CSV UTF-8** so Sinhala text is kept. Up to 500 questions per file. **Check file** lists every problem with its line number; nothing is imported until the whole file is valid.

Example:

```
topic,type,prompt,options,answer,explanation,marks,difficulty,learning_outcome
numbers,number,25 + 14 හි අගය කීයද?,,39,එකේ ස්ථාන 5 + 4 = 9; දහයේ ස්ථාන 20 + 10 = 30,1,1,Add two-digit whole numbers
geometry,choice,සෘජු කෝණයක අංශක ගණන කීයද?,45|90|180,90,,1,1,Identify right angles
fractions,number,1/4 + 2/4 ගණනය කරන්න.,,3/4,,1,2,Add fractions with equal denominators
```

## 4. Difficulty guide

Difficulty should rise through reasoning steps, topic integration and independence — not only the number of questions (report §7).

| Level | Meaning |
| --- | --- |
| 1 | One step, directly practised in the lesson |
| 2 | One step with a small variation (different representation or context) |
| 3 | Two steps, or combining two ideas from the same chapter |
| 4 | Multi-step, or combining topics |
| 5 | Unfamiliar context; the student chooses the method |

## 5. Official references (report §9)

- e-Thaksalawa Mathematics index: https://e-thaksalawa.moe.gov.lk/lcms/course/index.php?categoryid=29
- Grade 6: https://e-thaksalawa.moe.gov.lk/lcms/course/view.php?id=288
- Grade 7: https://e-thaksalawa.moe.gov.lk/lcms/course/view.php?id=451
- Grade 8: https://e-thaksalawa.moe.gov.lk/lcms/course/view.php?id=531
- Grade 9: https://e-thaksalawa.moe.gov.lk/lcms/course/view.php?id=817
- Grade 10: https://e-thaksalawa.moe.gov.lk/lcms/course/view.php?id=842
- Grade 11: https://e-thaksalawa.moe.gov.lk/lcms/course/view.php?id=799

The report's per-grade topic lists are planning aids only, not an official level-by-level syllabus. The subject specialist decides.

## 6. Sign-off record

Every save, submission, sign-off and change request is written to the audit log (`game.curriculum.*`) and shown under **History** on the level page, with who did it and when. Administrators can also see these in **Audit log**.

## 7. Demo data

The local demo (`APP_ENV=local`) seeds 144 **synthetic** questions so levels 1–3 can be played. They are marked `provenance.synthetic` and are not curriculum content. Do not use them for real classes.
