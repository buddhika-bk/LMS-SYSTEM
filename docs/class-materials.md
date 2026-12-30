# Class materials, parent monitoring and reminders

The system teaches mathematics for **Grades 9, 10 and 11** (`App\Domain\Grades`, and `GRADES` in `apps/web/src/api.ts`).

| What | Teacher | Student | Parent |
|---|---|---|---|
| Lesson videos | Lesson files → Videos: a YouTube link, or an MP4/WebM file | Lesson → Videos | – |
| Online classes | Online classes: Zoom or Meet link for a grade or one class | Home and Online classes | – |
| Handed-in files | Student documents: by class, then by assignment, tute or student | Assignments; after a tute exercise, "Your written work" | Submitted work |
| Game report | Game management → Reports | Game Mode → My game report | Game report |

- **Video size:** `VIDEO_MAX_MB` (default 200) or the server's own upload limit, whichever is lower. On hosting with little space, use YouTube links.
- **Games are separate:** they never count in progress reports, the weekly summary or the day streak.
- **Reminders:** `learning:assignment-reminders` runs daily at 7:00 am and tells parents 1 and 4 days after the due date (`Submissions::REMIND_AFTER_DAYS`) that an assignment was not handed in. It never repeats a reminder. It needs the scheduler (`schedule:run`).
- **Email:** parents who turned email notifications on also get the reminder and the weekly summary by email, once `MAIL_*` is set in `.env`.
- **Removing a grade:** `php artisan grades:remove 6 7 8` shows what would go; add `--textbooks` to remove the grade's textbooks and tutor pages too, and `--force` after a backup. It refuses a grade that is still taught or has students.
- **Grades 6–8 archive:** their lessons, questions and tute are in `archive/grades-6-8/`, their textbooks in `textbooks/archive-grades-6-8/` (not in git).
