# Game levels and lesson games, Grades 6–11

Each grade has **100 levels** that follow the textbook lesson order. Every lesson is divided into 2–7 levels (more for longer lessons, by textbook page count); the lesson's last level is a **review** of the whole lesson. Every level has:

- a **quiz of 10 questions**, drawn from a pool of 12: the lesson's hand-written textbook questions shared out across its levels, plus bilingual questions generated from the lesson's topics (`"generated": true` in the chapter files, learning outcome "Lesson: practice (topic)"). The quiz is required to unlock the next level (pass mark 60%).
- **levels 1–10 of every grade have a question bank of 50** (later levels: 12). Quizzes rotate through the bank (`QuizService::select`): a student gets the questions they have seen least first, so five tries cover all 50 before any repeats; among those, questions handed out least to other students of the level come first, so classmates get different sets; ties are random.
- **its own lesson game** (optional bonus: 20 XP and 10 coins the first time), built from the lesson's topics. Styles rotate: balloon pop, treasure chests, lane runner, card match, rocket launch, sorting bins. Questions are new on every play and the server checks every move.
- XP for passing: 52 at level 1, rising by 2 per level to 250 at level 100.

## How it is built

1. `php artisan game:plan-levels [grades]` divides the lessons into 100 levels and writes the plan to `apps/api/database/curriculum/grade-N/manifest.json` (levels, their questions and games) and the generated questions into the `chapter-XX.json` files. Re-running keeps existing generated questions and their keys. Code: `app/Domain/Game/LevelPlanner.php` (lesson → topic map in `CHAPTER_TOPICS`), question makers in `app/Domain/Game/MiniGames/LessonTopics.php`.
2. `php artisan game:import-curriculum <grade> --institution=<id> --author=<teacher id>` loads the plan: creates missing levels, titles them ("Fractions · Part 2", "Fractions · Review"), maps each level's 12 questions as drafts and unlinks imported questions the plan moved elsewhere (teachers' own questions stay).
3. `php artisan game:ready-levels <grade> --levels=1-10 --institution=<id> --reviewer=<admin id> --textbook-only` approves those levels' questions, signs off the curriculum mapping, assigns the lesson game and publishes them.

In the demo workspace, levels 1–10 of every grade are published; levels 11–100 are ready as drafts (questions mapped, games assigned) — publish more with step 3, for example `--levels=11-20`.

Teachers can review and edit every question in Game management → Write questions.


## Grade 6

| Levels | Lesson | පාඩම | Parts | Game topics | Games |
|---|---|---|---|---|---|
| 1–2 | 1. Circles | වෘත්ත | 2 | circle | Balloon pop, Treasure chests |
| 3–6 | 2. Place Value | ස්ථානීය අගය | 4 | placevalue | Lane runner, Card match, Rocket launch |
| 7–11 | 3. Mathematical Operations on Whole Numbers | පූර්ණ සංඛ්‍යා මත ගණිත කර්ම | 5 | wholeops | Balloon pop, Treasure chests, Lane runner, Card match, Rocket launch |
| 12–18 | 4. Time | කාලය | 7 | time | Card match, Balloon pop, Treasure chests, Lane runner, Rocket launch |
| 19–22 | 5. Number Line | සංඛ්‍යා රේඛාව | 4 | rounding, placevalue | Balloon pop, Treasure chests, Lane runner, Card match |
| 23–25 | 6. Estimation and Rounding Off | නිමානය හා වටැයීම | 3 | rounding | Rocket launch, Card match, Balloon pop |
| 26–28 | 7. Angles | කෝණ | 3 | angles | Treasure chests, Lane runner |
| 29–33 | 8. Directions | දිශා | 5 | directions, angles | Rocket launch, Sorting bins, Balloon pop, Treasure chests, Lane runner |
| 34–40 | 9. Fractions | භාග | 7 | fractions | Card match, Rocket launch, Sorting bins, Balloon pop, Treasure chests, Lane runner |
| 41–42 | 10. Selecting | තේරීම | 2 | sets | Rocket launch, Card match |
| 43–48 | 11. Factors and Multiples | සාධක හා ගුණාකාර | 6 | factors | Balloon pop, Treasure chests, Lane runner, Card match, Rocket launch, Sorting bins |
| 49–51 | 12. Rectilinear Plane Figures | සරල රේඛීය තල රූප | 3 | planefig | Balloon pop, Treasure chests, Lane runner |
| 52–56 | 13. Decimals | දශම | 5 | decimals | Card match, Rocket launch, Sorting bins, Balloon pop, Treasure chests |
| 57–60 | 14. Types of Numbers and Number Patterns | සංඛ්‍යා වර්ග හා සංඛ්‍යා රටා | 4 | patterns, factors | Lane runner, Card match, Rocket launch, Sorting bins |
| 61–66 | 15. Length | දිග | 6 | length | Balloon pop, Treasure chests, Lane runner, Card match, Rocket launch |
| 67–70 | 16. Liquid Measurements | ද්‍රව මිනුම් | 4 | volume | Balloon pop, Treasure chests, Lane runner, Card match |
| 71–75 | 17. Solids | ඝන වස්තු | 5 | solids | Rocket launch, Sorting bins, Balloon pop, Treasure chests, Lane runner |
| 76–77 | 18. Algebraic Symbols | වීජීය සංකේත | 2 | algebra | Card match, Rocket launch |
| 78–79 | 19. Constructing Algebraic Expressions and Substitution | වීජීය ප්‍රකාශන ගොඩනැගීම හා ආදේශය | 2 | algebra | Card match, Balloon pop |
| 80–83 | 20. Mass | ස්කන්ධය | 4 | mass | Treasure chests, Lane runner, Card match, Rocket launch |
| 84–87 | 21. Ratio | අනුපාත | 4 | ratio | Card match, Balloon pop, Treasure chests, Lane runner |
| 88–91 | 22. Data Collection and Representation | දත්ත රැස් කිරීම හා නිරූපණය | 4 | data | Card match, Rocket launch, Balloon pop |
| 92–94 | 23. Data Interpretation | දත්ත අර්ථකථනය | 3 | data | Treasure chests, Lane runner, Card match |
| 95–96 | 24. Indices | දර්ශක | 2 | indices | Rocket launch, Card match |
| 97–100 | 25. Area | වර්ගඵලය | 4 | area, perimeter | Balloon pop, Treasure chests, Lane runner, Card match |

## Grade 7

| Levels | Lesson | පාඩම | Parts | Game topics | Games |
|---|---|---|---|---|---|
| 1–4 | 1. Symmetry | සමමිතිය | 4 | symmetry | Balloon pop, Treasure chests, Lane runner |
| 5–6 | 2. Sets | කුලක | 2 | sets | Rocket launch, Card match |
| 7–9 | 3. Operations on Whole Numbers | පූර්ණ සංඛ්‍යා මත ගණිත කර්ම | 3 | wholeops | Balloon pop, Treasure chests, Lane runner |
| 10–15 | 4. Factors and Multiples | සාධක හා ගුණාකාර | 6 | factors | Card match, Rocket launch, Sorting bins, Balloon pop, Treasure chests, Lane runner |
| 16–17 | 5. Indices | දර්ශක | 2 | indices | Card match, Rocket launch |
| 18–20 | 6. Time | කාලය | 3 | time | Card match, Balloon pop, Treasure chests |
| 21–23 | 7. Parallel Straight Lines | සමාන්තර සරල රේඛා | 3 | parallel | Lane runner, Card match, Rocket launch |
| 24–26 | 8. Directed Numbers | සදිශ සංඛ්‍යා | 3 | integers | Sorting bins, Balloon pop, Treasure chests |
| 27–32 | 9. Angles | කෝණ | 6 | complementary, angles | Lane runner, Card match, Rocket launch, Sorting bins, Balloon pop, Treasure chests |
| 33–39 | 10. Fractions | භාග | 7 | fractions | Lane runner, Card match, Rocket launch, Sorting bins, Balloon pop, Treasure chests |
| 40–43 | 11. Decimals | දශම | 4 | decimals | Card match, Rocket launch, Sorting bins, Balloon pop |
| 44–50 | 12. Algebraic Expressions | වීජීය ප්‍රකාශන | 7 | algebra | Treasure chests, Lane runner, Card match, Rocket launch, Balloon pop |
| 51–54 | 13. Mass | ස්කන්ධය | 4 | mass | Lane runner, Card match, Rocket launch |
| 55–57 | 14. Rectilinear Plane Figures | සරල රේඛීය තල රූප | 3 | planefig, triangles | Balloon pop, Treasure chests, Lane runner |
| 58–60 | 15. Equations and Formulae | සමීකරණ සහ සූත්‍ර | 3 | equations | Card match, Rocket launch |
| 61–64 | 16. Length | දිග | 4 | length, perimeter | Balloon pop, Treasure chests, Lane runner, Card match |
| 65–67 | 17. Area | වර්ගඵලය | 3 | area | Rocket launch, Card match, Balloon pop |
| 68–69 | 18. Circles | වෘත්ත | 2 | circle | Treasure chests, Lane runner |
| 70–72 | 19. Volume | පරිමාව | 3 | volume | Card match, Rocket launch |
| 73–75 | 20. Liquid Measurements | ද්‍රව මිනුම් | 3 | volume | Balloon pop, Treasure chests, Lane runner |
| 76–78 | 21. Ratios | අනුපාත | 3 | ratio | Card match, Rocket launch |
| 79–80 | 22. Percentages | ප්‍රතිශත | 2 | percentage | Balloon pop, Treasure chests |
| 81–82 | 23. Cartesian Plane | කාටීසීය තලය | 2 | cartesian | Lane runner, Card match |
| 83–84 | 24. Construction of Rectilinear Plane Figures | සරල රේඛීය තල රූප නිර්මාණය | 2 | triangles, planefig | Rocket launch, Sorting bins |
| 85–86 | 25. Solids | ඝන වස්තු | 2 | solids | Balloon pop, Treasure chests |
| 87–89 | 26. Data Representation and Interpretation | දත්ත නිරූපණය හා අර්ථකථනය | 3 | data | Lane runner, Card match, Rocket launch |
| 90–91 | 27. Scale Diagrams | පරිමාණ රූප | 2 | scale | Card match, Balloon pop |
| 92–93 | 28. Tessellation | ටෙසලාකරණය | 2 | tessellation, polygon | Treasure chests, Lane runner |
| 94–100 | 29. Likelihood of an Event Occurring | සිදුවීමක විය හැකියාව | 7 | probability | Card match, Rocket launch, Sorting bins, Balloon pop, Treasure chests, Lane runner |

## Grade 8

| Levels | Lesson | පාඩම | Parts | Game topics | Games |
|---|---|---|---|---|---|
| 1–3 | 1. Number Patterns | සංඛ්‍යා රටා | 3 | patterns | Balloon pop, Treasure chests, Lane runner |
| 4–5 | 2. Perimeter | පරිමිතිය | 2 | perimeter | Card match, Rocket launch |
| 6–10 | 3. Angles | කෝණ | 5 | angles, complementary | Sorting bins, Balloon pop, Treasure chests, Lane runner, Card match |
| 11–13 | 4. Directed Numbers | සදිශ සංඛ්‍යා | 3 | integers | Rocket launch, Sorting bins, Balloon pop |
| 14–17 | 5. Algebraic Expressions | වීජීය ප්‍රකාශන | 4 | algebra | Treasure chests, Lane runner, Card match, Rocket launch |
| 18–20 | 6. Solids | ඝන වස්තු | 3 | solids | Sorting bins, Balloon pop, Treasure chests |
| 21–23 | 7. Factors | සාධක | 3 | factors | Lane runner, Card match, Rocket launch |
| 24–26 | 8. Square Root | වර්ගමූලය | 3 | sqrt | Sorting bins, Balloon pop, Treasure chests |
| 27–29 | 9. Mass | ස්කන්ධය | 3 | mass | Lane runner, Card match, Rocket launch |
| 30–34 | 10. Indices | දර්ශක | 5 | indices | Card match, Balloon pop, Treasure chests, Lane runner |
| 35–36 | 11. Symmetry | සමමිතිය | 2 | symmetry | Rocket launch, Treasure chests |
| 37–40 | 12. Triangles and Quadrilaterals | ත්‍රිකෝණ | 4 | triangles, polygon | Balloon pop, Treasure chests, Lane runner, Card match |
| 41–43 | 13. Fractions I | භාග I | 3 | fractions | Rocket launch, Sorting bins, Balloon pop |
| 44–50 | 14. Fractions II | භාග II | 7 | fractions | Treasure chests, Lane runner, Card match, Rocket launch, Sorting bins, Balloon pop |
| 51–53 | 15. Decimals | දශම | 3 | decimals | Lane runner, Card match, Rocket launch |
| 54–56 | 16. Ratios | අනුපාත | 3 | ratio | Card match, Balloon pop, Treasure chests |
| 57–58 | 17. Equations | සමීකරණ | 2 | equations | Lane runner, Card match |
| 59–60 | 18. Percentages | ප්‍රතිශත | 2 | percentage | Rocket launch, Sorting bins |
| 61–62 | 19. Sets | කුලක | 2 | sets | Balloon pop, Treasure chests |
| 63–69 | 20. Area | වර්ගඵලය | 7 | area | Lane runner, Card match, Rocket launch, Balloon pop, Treasure chests |
| 70–73 | 21. Time | කාලය | 4 | time | Card match, Rocket launch, Balloon pop |
| 74–75 | 22. Volume and Capacity | පරිමාව හා ධාරිතාව | 2 | volume | Treasure chests, Lane runner |
| 76–77 | 23. Circle | වෘත්තය | 2 | circle | Card match, Rocket launch |
| 78–79 | 24. Location of a Place | ස්ථානයක පිහිටීම | 2 | bearing, directions | Card match, Balloon pop |
| 80–82 | 25. Number Line and Cartesian Plane | සංඛ්‍යා රේඛාව හා කාටීසීය තලය | 3 | cartesian, integers | Treasure chests, Lane runner, Card match |
| 83–84 | 26. Triangle Constructions | ත්‍රිකෝණ නිර්මාණය | 2 | triangles | Rocket launch, Sorting bins |
| 85–88 | 27. Data Representation and Interpretation | දත්ත නිරූපණය හා අර්ථකථනය | 4 | data | Balloon pop, Treasure chests, Lane runner, Card match |
| 89–90 | 28. Scale Drawings | පරිමාණ රූප | 2 | scale | Rocket launch, Card match |
| 91–93 | 29. Probability | සම්භාවිතාව | 3 | probability | Balloon pop, Treasure chests, Lane runner |
| 94–100 | 30. Tessellation | ටෙසලාකරණය | 7 | tessellation, polygon | Card match, Rocket launch, Sorting bins, Balloon pop, Treasure chests, Lane runner |

## Grade 9

| Levels | Lesson | පාඩම | Parts | Game topics | Games |
|---|---|---|---|---|---|
| 1–3 | 1. Number Patterns | සංඛ්‍යා රටා | 3 | patterns, ap | Balloon pop, Treasure chests, Lane runner |
| 4–5 | 2. Binary Numbers | ද්වීමය සංඛ්‍යා | 2 | binary | Card match, Rocket launch |
| 6–11 | 3. Fractions | භාග | 6 | fractions | Sorting bins, Balloon pop, Treasure chests, Lane runner, Card match, Rocket launch |
| 12–14 | 4. Percentages | ප්‍රතිශත | 3 | percentage | Sorting bins, Balloon pop, Treasure chests |
| 15–16 | 5. Algebraic Expressions | වීජීය ප්‍රකාශන | 2 | algebra | Lane runner, Card match |
| 17–18 | 6. Factors of Algebraic Expressions | වීජීය ප්‍රකාශනවල සාධක | 2 | factorquad, algebra | Rocket launch, Card match |
| 19–21 | 7. Axioms | ප්‍රත්‍යක්ෂ | 3 | axioms | Balloon pop, Treasure chests, Lane runner |
| 22–26 | 8. Angles Related to Straight Lines and Parallel Lines | සරල රේඛා, සමාන්තර රේඛා ආශ්‍රිත කෝණ | 5 | parallel | Card match, Rocket launch, Sorting bins, Balloon pop, Treasure chests |
| 27–31 | 9. Liquid Measurements | ද්‍රව මිනුම් | 5 | volume | Lane runner, Card match, Rocket launch, Balloon pop |
| 32–33 | 10. Direct Proportions | අනුලෝම සමානුපාත | 2 | ratio | Treasure chests, Lane runner |
| 34–38 | 11. The Calculator | ගණක යන්ත්‍රය | 5 | calculator | Card match, Rocket launch, Balloon pop, Treasure chests |
| 39–40 | 12. Indices | දර්ශක | 2 | indices | Lane runner, Card match |
| 41–45 | 13. Rounding Off and Scientific Notation | වටැයීම හා විද්‍යාත්මක අංකනය | 5 | scinot, rounding | Rocket launch, Card match, Balloon pop, Treasure chests, Lane runner |
| 46–49 | 14. Loci and Constructions | පථ හා නිර්මාණ | 4 | loci | Card match, Rocket launch, Balloon pop |
| 50–51 | 15. Equations | සමීකරණ | 2 | equations | Treasure chests, Lane runner |
| 52–54 | 16. Angles of a Triangle | ත්‍රිකෝණයක කෝණ | 3 | triangles | Card match, Rocket launch, Sorting bins |
| 55–56 | 17. Formulae | සූත්‍ර | 2 | algebra, equations | Balloon pop, Treasure chests |
| 57–58 | 18. Circumference of a Circle | වෘත්තයක පරිධිය | 2 | circumference | Lane runner, Card match |
| 59–63 | 19. Pythagoras Relation | පයිතගරස් සම්බන්ධය | 5 | pythagoras | Rocket launch, Sorting bins, Balloon pop, Treasure chests, Lane runner |
| 64–68 | 20. Graphs | ප්‍රස්තාර | 5 | graphs | Card match, Rocket launch, Sorting bins, Balloon pop, Treasure chests |
| 69–70 | 21. Inequalities | අසමානතා | 2 | inequalities | Lane runner, Treasure chests |
| 71–75 | 22. Sets | කුලක | 5 | sets | Rocket launch, Card match, Balloon pop, Treasure chests, Lane runner |
| 76–80 | 23. Area | වර්ගඵලය | 5 | area, circumference | Card match, Rocket launch, Balloon pop, Treasure chests |
| 81–85 | 24. Probability | සම්භාවිතාව | 5 | probability | Lane runner, Card match, Rocket launch, Sorting bins, Balloon pop |
| 86–87 | 25. Angles of Polygons | බහුඅස්‍රවල කෝණ | 2 | polygon | Treasure chests, Lane runner |
| 88–92 | 26. Algebraic Fractions | වීජීය භාග | 5 | algfrac | Card match, Rocket launch, Balloon pop, Treasure chests |
| 93–95 | 27. Scale Diagrams | පරිමාණ රූප | 3 | scale | Lane runner, Card match, Rocket launch |
| 96–100 | 28. Data Representation and Interpretation | දත්ත නිරූපණය හා අර්ථකථනය | 5 | data, frequency | Card match, Balloon pop, Treasure chests, Lane runner |

## Grade 10

| Levels | Lesson | පාඩම | Parts | Game topics | Games |
|---|---|---|---|---|---|
| 1–5 | 1. Perimeter | පරිමිතිය | 5 | perimeter | Balloon pop, Treasure chests, Lane runner, Card match, Rocket launch |
| 6–7 | 2. Square Root | වර්ගමූලය | 2 | sqrt | Sorting bins, Balloon pop |
| 8–11 | 3. Fractions | භාග | 4 | fractions | Treasure chests, Lane runner, Card match, Rocket launch |
| 12–13 | 4. Binomial Expressions | ද්විපද ප්‍රකාශන | 2 | binomial | Card match, Balloon pop |
| 14–17 | 5. Congruence of Triangles | ත්‍රිකෝණ අංගසාම්‍යය | 4 | congruence, triangles | Treasure chests, Lane runner, Card match, Rocket launch |
| 18–19 | 6. Area | වර්ගඵලය | 2 | area | Card match, Balloon pop |
| 20–22 | 7. Factors of Quadratic Expressions | වර්ගජ ප්‍රකාශනවල සාධක | 3 | factorquad | Treasure chests, Lane runner, Card match |
| 23–25 | 8. Triangles I | ත්‍රිකෝණ I | 3 | triangles | Rocket launch, Sorting bins, Balloon pop |
| 26–28 | 9. Triangles II | ත්‍රිකෝණ II | 3 | triangles, congruence | Treasure chests, Lane runner, Card match |
| 29–30 | 10. Inverse Proportions | ප්‍රතිලෝම සමානුපාත | 2 | inverse | Rocket launch, Card match |
| 31–33 | 11. Data Representation | දත්ත නිරූපණය | 3 | data | Balloon pop, Treasure chests, Lane runner |
| 34–35 | 12. Least Common Multiple of Algebraic Expressions | වීජීය ප්‍රකාශනවල කුඩා ම පොදු ගුණාකාරය | 2 | lcmalg | Card match, Rocket launch |
| 36–37 | 13. Algebraic Fractions | වීජීය භාග | 2 | algfrac | Card match, Balloon pop |
| 38–40 | 14. Percentages | ප්‍රතිශත | 3 | percentage | Treasure chests, Lane runner, Card match |
| 41–43 | 15. Equations | සමීකරණ | 3 | equations | Rocket launch, Card match, Balloon pop |
| 44–45 | 16. Parallelograms I | සමාන්තරාස්‍ර I | 2 | parallelogram | Treasure chests, Lane runner |
| 46–47 | 17. Parallelograms II | සමාන්තරාස්‍ර II | 2 | parallelogram | Card match, Rocket launch |
| 48–52 | 18. Sets | කුලක | 5 | sets | Card match, Balloon pop, Treasure chests, Lane runner |
| 53–54 | 19. Logarithms I | ලඝුගණක I | 2 | logs | Rocket launch, Treasure chests |
| 55–56 | 20. Logarithms II | ලඝුගණක II | 2 | logs, indices | Balloon pop, Treasure chests |
| 57–61 | 21. Graphs | ප්‍රස්තාර | 5 | graphs | Lane runner, Card match, Rocket launch, Sorting bins, Balloon pop |
| 62–64 | 22. Rate | ශීඝ්‍රතාව | 3 | speed | Treasure chests, Lane runner, Card match |
| 65–66 | 23. Formulae | සූත්‍ර | 2 | algebra, equations | Rocket launch, Card match |
| 67–70 | 24. Arithmetic Progressions | සමාන්තර ශ්‍රේඪි | 4 | ap | Balloon pop, Treasure chests, Lane runner, Card match |
| 71–72 | 25. Algebraic Inequalities | වීජීය අසමානතා | 2 | inequalities | Rocket launch, Treasure chests |
| 73–75 | 26. Frequency Distributions | සංඛ්‍යාත ව්‍යාප්ති | 3 | frequency | Balloon pop, Treasure chests, Lane runner |
| 76–78 | 27. Chords of a Circle | වෘත්තයක ජ්‍යා | 3 | chords | Card match, Rocket launch |
| 79–81 | 28. Constructions | නිර්මාණ | 3 | loci | Balloon pop, Treasure chests, Lane runner |
| 82–85 | 29. Surface Area and Volume | පෘෂ්ඨ වර්ගඵලය හා පරිමාව | 4 | surface, volume | Card match, Rocket launch, Balloon pop |
| 86–90 | 30. Probability | සම්භාවිතාව | 5 | probability | Treasure chests, Lane runner, Card match, Rocket launch, Sorting bins |
| 91–96 | 31. Angles in a Circle | වෘත්තයක කෝණ | 6 | circleangles | Balloon pop, Treasure chests, Lane runner, Card match, Rocket launch |
| 97–100 | 32. Scale Diagrams | පරිමාණ රූප | 4 | scale | Balloon pop, Treasure chests, Lane runner, Card match |

## Grade 11

| Levels | Lesson | පාඩම | Parts | Game topics | Games |
|---|---|---|---|---|---|
| 1–3 | 1. Real Numbers | තාත්වික සංඛ්‍යා | 3 | real | Balloon pop, Treasure chests, Lane runner |
| 4–6 | 2. Indices and Logarithms I | දර්ශක හා ලඝුගණක I | 3 | indices, logs | Card match, Rocket launch |
| 7–11 | 3. Indices and Logarithms II | දර්ශක හා ලඝුගණක II | 5 | logs, indices | Balloon pop, Treasure chests, Lane runner, Card match, Rocket launch |
| 12–14 | 4. Surface Area of Solids | ඝන වස්තුවල පෘෂ්ඨ වර්ගඵලය | 3 | surface | Card match, Balloon pop, Treasure chests |
| 15–17 | 5. Volume of Solids | ඝන වස්තුවල පරිමාව | 3 | volume | Lane runner, Card match, Rocket launch |
| 18–19 | 6. Binomial Expressions | ද්විපද ප්‍රකාශන | 2 | binomial | Card match, Balloon pop |
| 20–21 | 7. Algebraic Fractions | වීජීය භාග | 2 | algfrac | Treasure chests, Lane runner |
| 22–27 | 8. Areas of Plane Figures between Parallel Lines | සමාන්තර රේඛා අතර තල රූපවල වර්ගඵලය | 6 | areaparallel | Card match, Rocket launch, Balloon pop, Treasure chests, Lane runner |
| 28–29 | 9. Percentages | ප්‍රතිශත | 2 | percentage, compound | Card match, Rocket launch |
| 30–32 | 10. Share Market | කොටස් වෙළඳපොළ | 3 | shares | Card match, Balloon pop, Treasure chests |
| 33–35 | 11. The Midpoint Theorem | මධ්‍ය ලක්ෂ්‍ය ප්‍රමේයය | 3 | midpoint | Lane runner, Card match, Rocket launch |
| 36–40 | 12. Graphs | ප්‍රස්තාර | 5 | graphs | Sorting bins, Balloon pop, Treasure chests, Lane runner, Card match |
| 41–44 | 13. Equations | සමීකරණ | 4 | equations, factorquad | Rocket launch, Card match, Balloon pop, Treasure chests |
| 45–49 | 14. Equiangular Triangles | සමකෝණී ත්‍රිකෝණ | 5 | similar | Lane runner, Card match, Rocket launch, Balloon pop |
| 50–55 | 15. Data Representation and Interpretation | දත්ත නිරූපණය හා අර්ථකථනය | 6 | data, frequency | Treasure chests, Lane runner, Card match, Rocket launch, Balloon pop |
| 56–61 | 16. Geometric Progressions | ගුණෝත්තර ශ්‍රේඪි | 6 | gp | Treasure chests, Lane runner, Card match, Rocket launch, Balloon pop |
| 62–64 | 17. Pythagoras' Theorem | පයිතගරස් ප්‍රමේයය | 3 | pythagoras | Treasure chests, Lane runner, Card match |
| 65–70 | 18. Trigonometry | ත්‍රිකෝණමිතිය | 6 | trig | Rocket launch, Card match, Balloon pop, Treasure chests, Lane runner |
| 71–76 | 19. Matrices | න්‍යාස | 6 | matrices | Rocket launch, Card match, Balloon pop, Treasure chests, Lane runner |
| 77–82 | 20. Inequalities | අසමානතා | 6 | inequalities | Rocket launch, Treasure chests, Balloon pop, Lane runner |
| 83–85 | 21. Cyclic Quadrilaterals | වෘත්ත චතුරස්‍ර | 3 | cyclic | Rocket launch, Card match, Balloon pop |
| 86–89 | 22. Tangents | ස්පර්ශක | 4 | tangents | Treasure chests, Lane runner, Card match, Rocket launch |
| 90–92 | 23. Constructions | නිර්මාණ | 3 | loci | Card match, Balloon pop, Treasure chests |
| 93–94 | 24. Sets | කුලක | 2 | sets | Lane runner, Card match |
| 95–100 | 25. Probability | සම්භාවිතාව | 6 | probability | Rocket launch, Sorting bins, Balloon pop, Treasure chests, Lane runner, Card match |
