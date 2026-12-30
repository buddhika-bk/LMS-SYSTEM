<?php

namespace App\Domain\Game;

use App\Http\Controllers\Game\CurriculumController;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Loads one grade's textbook structure and draft questions from database/curriculum/grade-N/:
 * - manifest.json: curriculum version, textbook edition and which chapters each level covers
 * - chapter-XX.json: chapter titles (si/en), learning outcomes and bilingual draft questions
 *
 * Effects, all idempotent:
 * - upserts one game_only topic per chapter (organises the game question bank by lesson)
 * - creates any levels the manifest has that the world doesn't (as drafts), so a 100-level plan can be loaded
 * - retitles levels after their chapters (and part of the chapter), links them (game_level_topics) and fills the
 *   curriculum mapping with the learning outcomes that level covers
 * - adds each question once (provenance.importKey) as a DRAFT by the given teacher, mapped to its level; when a
 *   level lists its "questions" keys, only those are mapped and other imported questions are unlinked from it
 *   (questions teachers added themselves are never unlinked)
 *
 * A chapter from a term module instead of the textbook has its own "slug" (with "label", "topicTitle", "source" and
 * versions). Its "lessonNumber" is its place in the grade; leave it out while the grade still has textbook chapters with
 * those numbers. A level can have its own "focus" name (si/en), used instead of "Part 2".
 *
 * Nothing reaches students until a teacher approves the drafts and publishes the level. Level status is never changed.
 */
final class CurriculumImport
{
    /** @return array{topics: int, levels: int, questions: int, skipped: int} */
    public static function run(string $directory, int $institutionId, int $authorId): array
    {
        $manifest = self::json($directory.'/manifest.json');
        $grade = (int) ($manifest['grade'] ?? 0);
        $world = DB::table('game_worlds')->where(['institution_id' => $institutionId, 'grade' => $grade])->first()
            ?? throw new RuntimeException("Create the Grade {$grade} world for this institution first (Game management → Create world).");
        $author = DB::table('users')->where(['id' => $authorId, 'institution_id' => $institutionId, 'role' => 'teacher'])->first()
            ?? throw new RuntimeException('The author must be a teacher in this institution.');

        $chapters = collect(glob($directory.'/chapter-*.json') ?: [])->sort()->map(fn ($file) => self::json($file))->keyBy('number');
        $version = (string) ($manifest['curriculumVersion'] ?? '');
        $edition = (string) ($manifest['textbookEdition'] ?? '');

        return DB::transaction(function () use ($manifest, $grade, $world, $author, $chapters, $version, $edition, $institutionId, $directory) {
            $topicIds = [];
            foreach ($chapters as $number => $chapter) {
                $slug = $chapter['slug'] ?? sprintf('g%d-ch%02d', $grade, $number);
                $outcomes = array_values($chapter['outcomes'] ?? []);
                $values = [
                    'grade' => $grade, 'subject' => 'mathematics', 'language' => 'si',
                    'title' => $chapter['topicTitle'] ?? $chapter['title'], 'title_en' => $chapter['topicTitleEn'] ?? $chapter['titleEn'], 'subtitle' => $chapter['topicTitleEn'] ?? $chapter['titleEn'],
                    'description' => implode("\n", $outcomes),
                    'chapter' => $chapter['label'] ?? sprintf('පාඩම %d · %s', $number, $chapter['title']),
                    'chapter_number' => isset($chapter['slug']) ? ($chapter['lessonNumber'] ?? null) : $number, 'textbook_part' => isset($chapter['slug']) ? null : (int) ($chapter['part'] ?? 1),
                    'reading' => '', 'example' => '', 'approved' => true, 'game_only' => true,
                    'curriculum_version' => ($chapter['curriculumVersion'] ?? $version) ?: null,
                ];
                $existing = DB::table('topics')->where(['institution_id' => $institutionId, 'slug' => $slug])->value('id');
                if ($existing) {
                    DB::table('topics')->where('id', $existing)->update($values);
                    $topicIds[$number] = $existing;
                } else {
                    $topicIds[$number] = DB::table('topics')->insertGetId([...$values, 'institution_id' => $institutionId, 'slug' => $slug]);
                }
            }

            // A term module has fewer levels than a new world starts with: drop the empty ones that are left over.
            if (isset($manifest['handPlannedLevels'])) {
                DB::table('game_levels')->where(['world_id' => $world->id, 'status' => 'draft'])->whereNotIn('level_number', array_column($manifest['levels'], 'number'))
                    ->whereNotIn('id', DB::table('game_level_topics')->select('level_id'))->whereNotIn('id', DB::table('game_level_questions')->select('level_id'))->delete();
            }

            $levels = 0;
            $added = 0;
            $skipped = 0;
            $questionIds = [];
            foreach ($manifest['levels'] ?? [] as $entry) {
                $levelNumber = (int) $entry['number'];
                if ($levelNumber >= 1 && ! DB::table('game_levels')->where(['world_id' => $world->id, 'level_number' => $levelNumber])->exists()) {
                    DB::table('game_levels')->insert([
                        'institution_id' => $institutionId, 'world_id' => $world->id, 'level_number' => $levelNumber, 'title' => "Level $levelNumber",
                        'question_count' => (int) ($entry['questionCount'] ?? GameDefaults::questionCount($levelNumber)),
                        'pass_percentage' => GameDefaults::PASS_PERCENTAGE, 'xp_reward' => GameDefaults::xpReward($levelNumber),
                        'status' => 'draft', 'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
                $level = DB::table('game_levels')->where(['world_id' => $world->id, 'level_number' => $levelNumber])->first();
                $numbers = array_map('intval', $entry['chapters'] ?? []);
                if (! $level || ! $numbers || array_diff($numbers, array_keys($topicIds))) {
                    throw new RuntimeException("Level {$entry['number']} or one of its chapters is missing.");
                }
                $parts = array_map(fn ($n) => $chapters[$n], $numbers);
                // A lesson split over several levels: "Fractions · Part 2", and its last level "Fractions · Review".
                [$suffix, $suffixEn] = ($entry['parts'] ?? 1) > 1
                    ? (! empty($entry['review']) ? [' · පුනරීක්ෂණය', ' · Review'] : [" · {$entry['part']} කොටස", " · Part {$entry['part']}"]) : ['', ''];
                if (isset($entry['focus'])) {
                    [$suffix, $suffixEn] = [' · '.$entry['focus']['si'], ' · '.$entry['focus']['en']];
                }
                $levelVersion = $parts[0]['curriculumVersion'] ?? $version;
                $levelEdition = $parts[0]['textbookEdition'] ?? $edition;
                $pick = fn (array $list) => isset($entry['outcomes']) ? array_values(array_intersect_key($list, array_flip($entry['outcomes']))) : $list;
                $update = [
                    'title' => mb_substr(implode(' · ', array_column($parts, 'title')).$suffix, 0, 160),
                    'title_en' => mb_substr(implode(' · ', array_column($parts, 'titleEn')).$suffixEn, 0, 160),
                    'topic_summary' => implode("\n", array_merge(...array_map(fn ($c) => $pick($c['outcomesEn'] ?? []), $parts))),
                    'curriculum_version' => $levelVersion ?: $level->curriculum_version,
                    'textbook_edition' => $levelEdition ?: $level->textbook_edition,
                    'chapter' => mb_substr(implode(', ', array_map(fn ($n) => $chapters[$n]['source'] ?? "Chapter {$n} (Part ".($chapters[$n]['part'] ?? 1).')', $numbers)), 0, 160),
                    'learning_outcomes' => json_encode(array_merge(...array_map(fn ($c) => $pick($c['outcomes'] ?? []), $parts)), JSON_UNESCAPED_UNICODE),
                    'updated_at' => now(),
                ];
                // A planned level (it lists its questions) always takes the plan's quiz length.
                if (isset($entry['questions'])) {
                    $update['xp_reward'] = GameDefaults::xpReward($levelNumber);
                }
                if (isset($entry['questionCount']) && ($level->status === 'draft' || isset($entry['questions']))) {
                    $update['question_count'] = (int) $entry['questionCount'];
                }
                $changed = $level->title !== $update['title'] || $level->chapter !== $update['chapter'];
                DB::table('game_levels')->where('id', $level->id)->update($update);
                foreach ($numbers as $sequence => $number) {
                    DB::table('game_level_topics')->updateOrInsert(
                        ['level_id' => $level->id, 'topic_id' => $topicIds[$number]], ['sequence' => $sequence + 1]);
                }
                $levels++;

                $mapped = false;
                $planned = isset($entry['questions']) ? array_map('strval', $entry['questions']) : null;
                $keep = [];
                foreach ($numbers as $number) {
                    foreach ($chapters[$number]['questions'] ?? [] as $index => $item) {
                        $key = (string) ($item['key'] ?? sprintf('g%d-ch%02d-q%02d', $grade, $number, $index + 1));
                        $existing = $questionIds[$key] ??= DB::table('questions')->where('institution_id', $institutionId)->where('provenance->importKey', $key)->value('id');
                        if ($existing) {
                            $skipped++;
                            if ($planned !== null && in_array($key, $planned, true)) {
                                $keep[] = $existing;
                                if (! DB::table('game_level_questions')->where(['level_id' => $level->id, 'question_id' => $existing])->exists()) {
                                    DB::table('game_level_questions')->insert([
                                        'level_id' => $level->id, 'question_id' => $existing, 'topic_id' => $topicIds[$number],
                                        'difficulty_weight' => $item['difficulty'] ?? 1, 'is_active' => true,
                                    ]);
                                    $mapped = true;
                                }
                            }

                            continue;
                        }
                        try {
                            $columns = GameQuestionDraft::columns($item);
                        } catch (ValidationException $error) {
                            throw new RuntimeException("Question {$key}: ".collect($error->errors())->flatten()->implode(' '));
                        }
                        $id = DB::table('questions')->insertGetId([
                            ...$columns, 'institution_id' => $institutionId, 'topic_id' => $topicIds[$number],
                            'author_id' => $author->id, 'status' => 'draft',
                            'provenance' => json_encode([
                                'source' => 'curriculum_import', 'importKey' => $key, 'grade' => $grade, 'chapter' => $number,
                                'file' => basename($directory), 'curriculumVersion' => $chapters[$number]['curriculumVersion'] ?? $version,
                                ...(! empty($item['generated']) ? ['generated' => $item['topic'] ?? true] : []),
                                'note' => ! empty($item['generated']) || isset($chapters[$number]['slug'])
                                    ? 'Generated from the chapter topics for practice. Teacher review required.'
                                    : 'Draft written to align with the official textbook chapter. Teacher review required.',
                            ], JSON_UNESCAPED_UNICODE),
                        ]);
                        $questionIds[$key] = $id;
                        $added++;
                        if ($planned !== null && ! in_array($key, $planned, true)) {
                            continue;
                        }
                        $keep[] = $id;
                        DB::table('game_level_questions')->insert([
                            'level_id' => $level->id, 'question_id' => $id, 'topic_id' => $topicIds[$number],
                            'difficulty_weight' => $columns['difficulty'] ?? 1, 'is_active' => true,
                        ]);
                        $mapped = true;
                    }
                }
                if ($planned !== null) {
                    // Unlink imported questions the plan moved to other levels; teachers' own questions stay.
                    $stale = DB::table('game_level_questions')->join('questions', 'questions.id', '=', 'game_level_questions.question_id')
                        ->where('game_level_questions.level_id', $level->id)->whereNotIn('game_level_questions.question_id', $keep ?: [0])
                        ->where('questions.provenance->source', 'curriculum_import')->pluck('game_level_questions.question_id');
                    DB::table('game_level_questions')->where('level_id', $level->id)->whereIn('question_id', $stale)->delete();
                    DB::table('game_level_topics')->where('level_id', $level->id)
                        ->whereNotIn('topic_id', array_map(fn ($n) => $topicIds[$n], $numbers))->whereIn('topic_id', array_values($topicIds))->delete();
                    $mapped = $mapped || $stale->isNotEmpty();
                }
                if (($mapped || $changed) && ($reset = CurriculumController::resetFields($level))) {
                    DB::table('game_levels')->where('id', $level->id)->update($reset);
                }
            }
            DB::table('audit_logs')->insert([
                'institution_id' => $institutionId, 'actor_id' => $author->id, 'action' => 'game.curriculum_imported',
                'resource' => "game_world:{$world->id}", 'created_at' => now(),
            ]);

            return ['topics' => count($topicIds), 'levels' => $levels, 'questions' => $added, 'skipped' => $skipped];
        });
    }

    private static function json(string $file): array
    {
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (! is_array($data)) {
            throw new RuntimeException("Cannot read {$file}: ".(is_file($file) ? json_last_error_msg() : 'file not found'));
        }

        return $data;
    }
}
