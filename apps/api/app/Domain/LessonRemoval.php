<?php

namespace App\Domain;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Removes one grade's earlier lessons when a new syllabus replaces them: keeps the lessons whose slug starts with
 * $keepPrefix and deletes every other lesson of the grade with its textbooks, questions, tutes, assignments, practice
 * papers and the work students did on them, plus the game levels that belong to those lessons.
 *
 * Without a prefix (removeGrade) the whole grade goes, except its textbooks: lessons, game world and empty classes.
 *
 * Students' game history stays: a question they already met in a quiz is archived under a hidden lesson instead of
 * deleted (the quiz record points to it), and a removed level somebody has played is archived.
 */
final class LessonRemoval
{
    public const HOLDER = 'removed-lessons-g';

    /** @return array<string, int> what was (or, without $apply, would be) removed */
    public static function run(int $institutionId, int $grade, string $keepPrefix, bool $apply): array
    {
        if ($keepPrefix === '') {
            throw new RuntimeException('Give the slug prefix of the lessons to keep, so nothing is removed by accident.');
        }

        return self::remove($institutionId, $grade, $keepPrefix, $apply);
    }

    /**
     * Removes a grade the system no longer teaches. Its textbooks (files, and the pages imported for the math tutor)
     * stay unless $withTextbooks is set.
     *
     * @return array<string, int>
     */
    public static function removeGrade(int $institutionId, int $grade, bool $apply, bool $withTextbooks = false): array
    {
        if (in_array($grade, Grades::ALL, true)) {
            throw new RuntimeException("Grade $grade is one of the grades this system teaches, so it was not removed.");
        }
        $students = DB::table('class_members')->join('classes', 'classes.id', '=', 'class_members.class_id')->join('users', 'users.id', '=', 'class_members.user_id')
            ->where('classes.institution_id', $institutionId)->where('classes.grade', $grade)->where('users.role', 'student')->count();
        if ($students) {
            throw new RuntimeException("Grade $grade still has $students student(s) in its classes. Move them to another class first; nothing was removed.");
        }

        return self::remove($institutionId, $grade, null, $apply, $withTextbooks);
    }

    /** @return array<string, int> */
    private static function remove(int $institutionId, int $grade, ?string $keepPrefix, bool $apply, bool $withTextbooks = false): array
    {
        $topics = DB::table('topics')->where('institution_id', $institutionId)->where('grade', $grade)->get(['id', 'slug', 'subject', 'language']);
        $keep = $topics->filter(fn ($topic) => $keepPrefix !== null && str_starts_with($topic->slug, $keepPrefix))->pluck('id');
        if ($keepPrefix !== null && $keep->isEmpty()) {
            throw new RuntimeException("No Grade $grade lesson starts with \"$keepPrefix\", so nothing was removed. Import the new lessons first.");
        }
        $old = $topics->reject(fn ($topic) => $keep->contains($topic->id) || $topic->slug === self::HOLDER.$grade)->pluck('id');
        $files = collect();
        $counts = [];

        DB::beginTransaction();
        try {
            // Practice papers (assignments made of questions) and the answers students gave.
            $papers = DB::table('assignments')->whereIn('topic_id', $old)->pluck('id');
            $attempts = DB::table('attempts')->whereIn('assignment_id', $papers)->pluck('id');
            $files = $files->concat(DB::table('responses')->whereIn('attempt_id', $attempts)->pluck('object_key'));
            DB::table('attempts')->whereIn('id', $attempts)->delete();
            $counts['practice papers'] = DB::table('assignments')->whereIn('id', $papers)->delete();
            $counts['student papers'] = $attempts->count();

            $tasks = DB::table('lesson_assignments')->whereIn('topic_id', $old)->pluck('id');
            $files = $files->concat(DB::table('lesson_assignments')->whereIn('id', $tasks)->pluck('guide_key'))
                ->concat(DB::table('lesson_assignment_submissions')->whereIn('assignment_id', $tasks)->pluck('object_key'));
            DB::table('lesson_assignment_submissions')->whereIn('assignment_id', $tasks)->delete();
            $counts['assignments'] = DB::table('lesson_assignments')->whereIn('id', $tasks)->delete();

            $sheets = DB::table('lesson_worksheets')->whereIn('topic_id', $old)->pluck('id');
            $files = $files->concat(DB::table('lesson_worksheets')->whereIn('id', $sheets)->pluck('object_key'))
                ->concat(DB::table('lesson_worksheets')->whereIn('id', $sheets)->pluck('object_key_en'))
                ->concat(DB::table('tute_exercise_submissions')->whereIn('worksheet_id', $sheets)->pluck('object_key'));
            DB::table('tute_exercise_submissions')->whereIn('worksheet_id', $sheets)->delete();
            $counts['tutes and worksheets'] = DB::table('lesson_worksheets')->whereIn('id', $sheets)->delete();

            $videos = DB::table('lesson_videos')->whereIn('topic_id', $old)->pluck('id');
            $files = $files->concat(DB::table('lesson_videos')->whereIn('id', $videos)->pluck('object_key'));
            $counts['lesson videos'] = DB::table('lesson_videos')->whereIn('id', $videos)->delete();

            $booksStay = $keepPrefix === null && ! $withTextbooks;
            if ($booksStay) {
                // Textbooks stay; they are no longer attached to a lesson.
                DB::table('textbooks')->whereIn('topic_id', $old)->update(['topic_id' => null]);
            }
            $books = DB::table('textbooks')->where('institution_id', $institutionId)
                ->where(fn ($query) => $query->whereIn('topic_id', $old)->orWhere(fn ($query) => $query->whereNull('topic_id')->where('grade', $grade)))->pluck('id');
            if ($booksStay) {
                $books = collect();
            }
            $files = $files->concat(DB::table('textbooks')->whereIn('id', $books)->pluck('object_key'));
            $counts['textbooks'] = DB::table('textbooks')->whereIn('id', $books)->delete();
            if ($withTextbooks) {
                $counts['textbook pages in the math tutor'] = DB::table('syllabus_pages')->where('grade', $grade)->delete();
                DB::table('syllabus_chapters')->where('grade', $grade)->delete();
            }

            // Game levels: only those of the kept lessons stay.
            $levels = DB::table('game_levels')->join('game_worlds', 'game_worlds.id', '=', 'game_levels.world_id')
                ->where('game_worlds.institution_id', $institutionId)->where('game_worlds.grade', $grade)->pluck('game_levels.id');
            $kept = DB::table('game_level_topics')->whereIn('level_id', $levels)->whereIn('topic_id', $keep)->pluck('level_id')->unique();
            $removed = $levels->diff($kept)->values();
            $played = collect(['game_attempts', 'student_game_progress', 'game_mini_game_attempts'])
                ->flatMap(fn ($table) => DB::table($table)->whereIn('level_id', $removed)->pluck('level_id'))->unique();
            $counts['game levels'] = $removed->count();
            DB::table('game_level_questions')->whereIn('topic_id', $old)->delete();
            DB::table('game_level_topics')->whereIn('topic_id', $old)->delete();
            DB::table('game_levels')->whereIn('id', $played)->update(['status' => 'archived', 'updated_at' => now()]);
            DB::table('game_levels')->whereIn('id', $removed->diff($played))->delete();

            // Questions, except those a quiz record still points to.
            $counts['practice answers'] = DB::table('practice_answers')->whereIn('topic_id', $old)->delete();
            $questions = fn () => DB::table('questions')->whereIn('topic_id', $old);
            $counts['questions'] = $questions()->count();
            $used = fn ($query) => $query->whereIn('id', DB::table('game_attempt_questions')->select('question_id'))
                ->orWhereIn('id', DB::table('assignment_questions')->select('question_id'));
            if ($questions()->where($used)->exists()) {
                $holder = DB::table('topics')->where(['institution_id' => $institutionId, 'slug' => self::HOLDER.$grade])->value('id')
                    ?? DB::table('topics')->insertGetId([
                        'institution_id' => $institutionId, 'grade' => $grade, 'slug' => self::HOLDER.$grade, 'title' => 'ඉවත් කළ පාඩම්',
                        'title_en' => 'Removed lessons', 'subtitle' => 'Removed lessons', 'description' => 'Questions of removed lessons that past quizzes refer to.',
                        'chapter' => '', 'reading' => '', 'example' => '', 'approved' => false, 'game_only' => true,
                    ]);
                $counts['of these, archived for quiz history'] = $questions()->where($used)->update(['topic_id' => $holder, 'status' => 'archived']);
            }
            $questions()->delete();

            // Math Tutor: the old textbook pages, and chats that name an old lesson number.
            DB::table('tutor_conversations')->where('institution_id', $institutionId)->where('grade', $grade)->whereIn('topic_id', $old)
                ->update(['topic_id' => null, 'chapter_number' => null]);

            // Notifications that open a removed lesson.
            DB::table('notifications')->whereIn('path', $old->map(fn ($id) => "/topics/$id"))->delete();

            $counts['lessons'] = DB::table('topics')->whereIn('id', $old)->delete();
            if ($keepPrefix === null) {
                $worlds = DB::table('game_worlds')->where('institution_id', $institutionId)->where('grade', $grade)->pluck('id');
                $usedWorlds = DB::table('student_game_profiles')->whereIn('world_id', $worlds)->pluck('world_id')
                    ->merge(DB::table('game_levels')->whereIn('world_id', $worlds)->pluck('world_id'))->unique();
                DB::table('game_worlds')->whereIn('id', $usedWorlds)->update(['status' => 'archived', 'updated_at' => now()]);
                DB::table('game_worlds')->whereIn('id', $worlds->diff($usedWorlds))->delete();
                $counts['game worlds'] = $worlds->count();
                $classes = DB::table('classes')->where('institution_id', $institutionId)->where('grade', $grade)->pluck('id');
                DB::table('class_members')->whereIn('class_id', $classes)->delete();
                $counts['classes without students'] = DB::table('classes')->whereIn('id', $classes)->delete();
            }
            if ($apply) {
                DB::table('audit_logs')->insert(['institution_id' => $institutionId, 'actor_id' => null, 'action' => 'lessons.removed',
                    'resource' => "grade:$grade", 'created_at' => now()]);
            }
            $apply ? DB::commit() : DB::rollBack();
        } catch (\Throwable $error) {
            DB::rollBack();
            throw $error;
        }
        $files = $files->filter()->unique();
        $counts['uploaded files'] = $files->count();
        if ($apply) {
            $files->each(fn ($key) => PrivateUploads::disk()->delete($key));
        }

        return $counts;
    }
}
