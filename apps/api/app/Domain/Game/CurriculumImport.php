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
 * - retitles levels after their chapters, links them (game_level_topics) and fills the curriculum mapping
 * - adds each question once (provenance.importKey) as a DRAFT by the given teacher, mapped to its level
 *
 * Nothing reaches students until a teacher approves the drafts and publishes the level.
 * Level status, published levels' question counts and existing mappings are never changed.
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
                $slug = sprintf('g%d-ch%02d', $grade, $number);
                $outcomes = array_values($chapter['outcomes'] ?? []);
                $values = [
                    'grade' => $grade, 'subject' => 'mathematics', 'language' => 'si',
                    'title' => $chapter['title'], 'title_en' => $chapter['titleEn'], 'subtitle' => $chapter['titleEn'],
                    'description' => implode("\n", $outcomes),
                    'chapter' => sprintf('පාඩම %d · %s', $number, $chapter['title']),
                    'chapter_number' => $number, 'textbook_part' => (int) ($chapter['part'] ?? 1),
                    'reading' => '', 'example' => '', 'approved' => true, 'game_only' => true,
                    'curriculum_version' => $version ?: null,
                ];
                $existing = DB::table('topics')->where(['institution_id' => $institutionId, 'slug' => $slug])->value('id');
                if ($existing) {
                    DB::table('topics')->where('id', $existing)->update($values);
                    $topicIds[$number] = $existing;
                } else {
                    $topicIds[$number] = DB::table('topics')->insertGetId([...$values, 'institution_id' => $institutionId, 'slug' => $slug]);
                }
            }

            $levels = 0;
            $added = 0;
            $skipped = 0;
            foreach ($manifest['levels'] ?? [] as $entry) {
                $level = DB::table('game_levels')->where(['world_id' => $world->id, 'level_number' => (int) $entry['number']])->first();
                $numbers = array_map('intval', $entry['chapters'] ?? []);
                if (! $level || ! $numbers || array_diff($numbers, array_keys($topicIds))) {
                    throw new RuntimeException("Level {$entry['number']} or one of its chapters is missing.");
                }
                $parts = array_map(fn ($n) => $chapters[$n], $numbers);
                $update = [
                    'title' => mb_substr(implode(' · ', array_column($parts, 'title')), 0, 160),
                    'title_en' => mb_substr(implode(' · ', array_column($parts, 'titleEn')), 0, 160),
                    'topic_summary' => implode("\n", array_merge(...array_map(fn ($c) => $c['outcomesEn'] ?? [], $parts))),
                    'curriculum_version' => $version ?: $level->curriculum_version,
                    'textbook_edition' => $edition ?: $level->textbook_edition,
                    'chapter' => mb_substr(implode(', ', array_map(fn ($n) => "Chapter {$n} (Part ".($chapters[$n]['part'] ?? 1).')', $numbers)), 0, 160),
                    'learning_outcomes' => json_encode(array_merge(...array_map(fn ($c) => $c['outcomes'] ?? [], $parts)), JSON_UNESCAPED_UNICODE),
                    'updated_at' => now(),
                ];
                if ($level->status === 'draft' && isset($entry['questionCount'])) {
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
                foreach ($numbers as $number) {
                    foreach ($chapters[$number]['questions'] ?? [] as $index => $item) {
                        $key = (string) ($item['key'] ?? sprintf('g%d-ch%02d-q%02d', $grade, $number, $index + 1));
                        if (DB::table('questions')->where('institution_id', $institutionId)->where('provenance->importKey', $key)->exists()) {
                            $skipped++;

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
                                'file' => basename($directory), 'curriculumVersion' => $version,
                                'note' => 'Draft written to align with the official textbook chapter. Teacher review required.',
                            ], JSON_UNESCAPED_UNICODE),
                        ]);
                        DB::table('game_level_questions')->insert([
                            'level_id' => $level->id, 'question_id' => $id, 'topic_id' => $topicIds[$number],
                            'difficulty_weight' => $columns['difficulty'] ?? 1, 'is_active' => true,
                        ]);
                        $added++;
                        $mapped = true;
                    }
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
