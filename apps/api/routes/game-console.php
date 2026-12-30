<?php

use App\Domain\Game\RewardLedger;
use App\Domain\Game\GameProgress;
use App\Domain\Game\MiniGameService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

/*
 * Game Mode operations (report §18, §21). Required from routes/console.php.
 */

Artisan::command('game:reconcile-ledger', function () {
    // Report §13: the cached XP and coin balances must always equal the append-only ledger.
    $mismatches = RewardLedger::mismatches();
    if (! $mismatches) {
        $this->info('All game profiles reconcile with the ledger.');

        return 0;
    }
    $this->table(['Profile', 'XP cache', 'XP ledger', 'Coin cache', 'Coin ledger'], array_map(fn ($row) => array_values($row), $mismatches));
    $this->error(count($mismatches).' profile(s) do not match the ledger.');

    return 1;
})->purpose('Check Game Mode XP and coin caches against the transaction ledger');

Artisan::command('game:rollout {institution : Institution id} {state : on, off or default}', function () {
    $state = strtolower($this->argument('state'));
    if (! in_array($state, ['on', 'off', 'default'], true)) {
        $this->error('State must be on, off or default.');

        return 1;
    }
    $institution = DB::table('institutions')->find((int) $this->argument('institution'));
    if (! $institution) {
        $this->error('No institution with that id.');

        return 1;
    }
    $value = ['on' => true, 'off' => false, 'default' => null][$state];
    DB::transaction(function () use ($institution, $value, $state) {
        DB::table('institutions')->where('id', $institution->id)->update(['game_enabled' => $value]);
        DB::table('audit_logs')->insert([
            'institution_id' => $institution->id, 'actor_id' => null, 'action' => "game.rollout.$state",
            'resource' => 'institution:'.$institution->id, 'created_at' => now(),
        ]);
    });
    $global = config('learning.game_enabled') ? 'on' : 'off';
    $this->info("Game Mode for \"{$institution->name}\" is now ".($value === null ? "following the global setting ($global)" : $state).'.');

    return 0;
})->purpose('Turn Game Mode on or off for one institution, or follow GAME_ENABLED');

Artisan::command('game:health {--fix : Abandon expired bonus-game sessions}', function () {
    $critical = 0;
    $rows = [];

    $mismatches = count(RewardLedger::mismatches());
    $rows[] = ['Ledger reconciles', $mismatches ? "FAIL: $mismatches profile(s)" : 'ok'];
    $critical += $mismatches ? 1 : 0;

    $published = DB::table('game_levels')->where('status', 'published')->get();
    $pools = GameProgress::poolSizes($published->pluck('id'));
    $short = $published->filter(fn ($level) => ($pools[$level->id] ?? 0) < $level->question_count);
    $rows[] = ['Published levels with enough questions', $short->isEmpty() ? 'ok' : 'FAIL: levels '.$short->pluck('id')->implode(', ')];
    $critical += $short->isEmpty() ? 0 : 1;

    $review = $published->where('mapping_status', '!=', 'approved');
    $rows[] = ['Published levels with signed-off curriculum', $review->isEmpty() ? 'ok' : 'WARN: '.$review->count().' need (re-)review'];

    $emptyWorlds = DB::table('game_worlds')->where('status', 'published')
        ->whereNotIn('id', DB::table('game_levels')->where('status', 'published')->select('world_id'))->count();
    $rows[] = ['Published worlds with playable levels', $emptyWorlds ? "WARN: $emptyWorlds world(s) have none" : 'ok'];

    $stale = DB::table('game_attempts')->where('status', 'in_progress')->where('started_at', '<', now()->subDays(14))->count();
    $rows[] = ['Quiz attempts left open over 14 days', $stale ? "info: $stale" : 'none'];

    $expired = DB::table('game_mini_game_attempts')->where('status', 'in_progress')
        ->where('started_at', '<', now()->subMinutes(MiniGameService::SESSION_MINUTES));
    $expiredCount = (clone $expired)->count();
    if ($expiredCount && $this->option('fix')) {
        $expired->update(['status' => 'abandoned', 'session_token_hash' => null]);
        $rows[] = ['Expired bonus-game sessions', "fixed: $expiredCount abandoned"];
    } else {
        $rows[] = ['Expired bonus-game sessions', $expiredCount ? "info: $expiredCount (run with --fix)" : 'none'];
    }

    $this->table(['Check', 'Result'], $rows);
    if ($critical) {
        $this->error("$critical critical problem(s) found.");

        return 1;
    }
    $this->info('Game Mode health checks passed.');

    return 0;
})->purpose('Check Game Mode data health: ledger, question pools, sign-off, stale sessions');

Artisan::command('game:student-data {user : Student user id} {--export= : Write a JSON export to this path} {--delete : Permanently delete the student\'s Game Mode data} {--force : Skip the confirmation prompt}', function () {
    $student = DB::table('users')->where('role', 'student')->find((int) $this->argument('user'));
    if (! $student) {
        $this->error('No student with that id.');

        return 1;
    }
    $profiles = DB::table('student_game_profiles')->where('student_id', $student->id)->get();
    $ids = $profiles->pluck('id');
    $attempts = DB::table('game_attempts')->whereIn('profile_id', $ids)->get();
    $attemptQuestions = DB::table('game_attempt_questions')->whereIn('attempt_id', $attempts->pluck('id'))->get();

    if ($path = $this->option('export')) {
        $export = [
            'student' => ['id' => $student->id, 'name' => $student->name], 'exportedAt' => now()->toIso8601String(),
            'profiles' => $profiles, 'progress' => DB::table('student_game_progress')->whereIn('profile_id', $ids)->get(),
            'quizAttempts' => $attempts->map(fn ($attempt) => [
                ...(array) $attempt,
                'questions' => $attemptQuestions->where('attempt_id', $attempt->id)->map(fn ($question) => [
                    'displayOrder' => $question->display_order, 'content' => json_decode($question->content_snapshot, true),
                    'answer' => DB::table('game_attempt_answers')->where('attempt_question_id', $question->id)->first(),
                ])->values(),
            ]),
            // Bonus-game boards (including server-side answers) are omitted; only outcomes are exported.
            'bonusGames' => DB::table('game_mini_game_attempts')->whereIn('profile_id', $ids)
                ->get(['id', 'profile_id', 'level_id', 'mini_game_id', 'status', 'started_at', 'completed_at', 'skipped_at']),
            'ledger' => DB::table('game_transactions')->whereIn('profile_id', $ids)->orderBy('id')->get(),
            'items' => DB::table('student_avatar_items')->whereIn('profile_id', $ids)->get(),
            'equipment' => DB::table('student_avatar_equipment')->whereIn('profile_id', $ids)->get(),
            'achievements' => DB::table('student_achievements')->whereIn('profile_id', $ids)->get(),
        ];
        file_put_contents($path, json_encode($export, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        $this->info("Exported Game Mode data for student {$student->id} to $path.");
    }

    if ($this->option('delete')) {
        if (! $this->option('force') && ! $this->confirm("Permanently delete all Game Mode data for {$student->name} ({$profiles->count()} profile(s))? This cannot be undone.")) {
            $this->warn('Nothing deleted.');

            return 1;
        }
        DB::transaction(function () use ($student, $ids, $attempts, $attemptQuestions) {
            DB::table('game_attempt_answers')->whereIn('attempt_question_id', $attemptQuestions->pluck('id'))->delete();
            DB::table('game_attempt_questions')->whereIn('attempt_id', $attempts->pluck('id'))->delete();
            foreach (['game_attempts', 'game_mini_game_attempts', 'student_game_progress', 'student_avatar_equipment', 'student_avatar_items',
                'student_game_rewards', 'student_achievements', 'game_transactions'] as $table) {
                DB::table($table)->whereIn('profile_id', $ids)->delete();
            }
            DB::table('student_game_profiles')->whereIn('id', $ids)->delete();
            DB::table('audit_logs')->insert([
                'institution_id' => $student->institution_id, 'actor_id' => null, 'action' => 'game.student_data_deleted',
                'resource' => 'user:'.$student->id, 'created_at' => now(),
            ]);
        });
        $this->info("Deleted Game Mode data for student {$student->id}.");
    }

    if (! $this->option('export') && ! $this->option('delete')) {
        $this->line("Student {$student->id} has {$profiles->count()} game profile(s) and {$attempts->count()} quiz attempt(s). Use --export=path and/or --delete.");
    }

    return 0;
})->purpose('Export or delete one student\'s Game Mode data (access and deletion requests)');

Schedule::command('game:reconcile-ledger')->dailyAt('02:30')->timezone('Asia/Colombo');
Schedule::command('game:health --fix')->dailyAt('02:45')->timezone('Asia/Colombo');

Artisan::command('game:import-curriculum {grade : Grade 9–11} {--institution= : Institution id} {--author= : Teacher user id who owns the draft questions}', function () {
    $directory = database_path('curriculum/grade-'.(int) $this->argument('grade'));
    $institution = (int) $this->option('institution');
    $author = (int) $this->option('author');
    if (! $institution || ! $author) {
        $this->error('Pass --institution=<id> and --author=<teacher id>. Teachers:');
        $this->table(['Id', 'Institution', 'Name'], DB::table('users')->where('role', 'teacher')->orderBy('institution_id')
            ->get(['id', 'institution_id', 'name'])->map(fn ($row) => (array) $row)->all());

        return 1;
    }
    try {
        $result = \App\Domain\Game\CurriculumImport::run($directory, $institution, $author);
    } catch (\RuntimeException $error) {
        $this->error($error->getMessage());

        return 1;
    }
    $this->info("Chapters: {$result['topics']} · Levels linked: {$result['levels']} · Draft questions added: {$result['questions']} · Already imported: {$result['skipped']}");
    $this->line('The questions are drafts. The author approves them in Game management → Write questions before levels can use them.');

    return 0;
})->purpose('Import a grade\'s textbook chapters and bilingual draft questions for Game Mode');

Artisan::command('game:ready-levels {grade : Grade 9–11} {--levels=1-5 : Level numbers, e.g. 1-5 or 1,2,4} {--institution= : Institution id} {--reviewer= : Administrator user id who signs off} {--textbook-only : Use only imported textbook questions in these levels\' quizzes}', function () {
    $institution = (int) $this->option('institution');
    $reviewer = (int) $this->option('reviewer');
    if (! $institution || ! $reviewer) {
        $this->error('Pass --institution=<id> and --reviewer=<administrator id>. Administrators:');
        $this->table(['Id', 'Institution', 'Name'], DB::table('users')->where('role', 'admin')->orderBy('institution_id')
            ->get(['id', 'institution_id', 'name'])->map(fn ($row) => (array) $row)->all());

        return 1;
    }
    $spec = (string) $this->option('levels');
    $numbers = preg_match('/^(\d+)-(\d+)$/', $spec, $range) ? range((int) $range[1], (int) $range[2]) : array_map('intval', explode(',', $spec));
    $numbers = array_values(array_filter($numbers, fn ($n) => $n >= 1 && $n <= \App\Domain\Game\GameDefaults::LEVELS_PER_WORLD));
    if (! $numbers) {
        $this->error('Give levels as a range (1-5) or a list (1,2,4).');

        return 1;
    }
    try {
        $rows = \App\Domain\Game\LevelReadiness::run((int) $this->argument('grade'), $numbers, $institution, $reviewer, (bool) $this->option('textbook-only'));
    } catch (\RuntimeException $error) {
        $this->error($error->getMessage());

        return 1;
    }
    $this->table(['Level', 'Lesson', 'Approved now', 'Quiz pool', 'Per quiz', 'Bonus game', 'Status'], array_map(fn ($row) => [
        $row['level'], $row['title'], $row['approved'], $row['pool'], $row['needed'], $row['miniGame'] ?? '—',
        $row['status'].($row['problems'] ? ' ('.implode(' ', $row['problems']).')' : ''),
    ], $rows));

    return collect($rows)->every(fn ($row) => $row['status'] === 'published') ? 0 : 1;
})->purpose('Approve imported textbook questions, sign off, add bonus games and publish a grade\'s first levels');

Artisan::command('game:plan-levels {grade?* : Grades 9–11 (default: all)}', function () {
    $grades = array_map('intval', $this->argument('grade') ?: \App\Domain\Grades::ALL);
    $rows = [];
    foreach ($grades as $grade) {
        if (! $this->argument('grade') && \App\Domain\Game\LevelPlanner::handPlanned(database_path("curriculum/grade-$grade"))) {
            $this->warn("Grade $grade: skipped, because some of its levels were planned by hand from a term module.");

            continue;
        }
        try {
            $result = \App\Domain\Game\LevelPlanner::write($grade, database_path("curriculum/grade-$grade"));
        } catch (\RuntimeException $error) {
            $this->error("Grade $grade: ".$error->getMessage());

            return 1;
        }
        $rows[] = [$grade, $result['chapters'], $result['levels'], $result['handwritten'], $result['generated']];
    }
    $this->table(['Grade', 'Lessons', 'Levels', 'Textbook questions', 'Generated questions'], $rows);
    $this->line('Load the plan with game:import-curriculum <grade>, then publish levels with game:ready-levels <grade> --levels=1-10.');

    return 0;
})->purpose('Divide each grade\'s textbook lessons into 100 game levels of 10 questions and a lesson game');
