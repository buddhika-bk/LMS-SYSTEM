<?php

use App\Domain\Notifications;
use App\Domain\Progress;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;

Artisan::command('learning:create-institution {name} {admin-email} {--admin-name=Administrator}', function () {
    $email = strtolower($this->argument('admin-email'));
    $password = $this->secret('New administrator password (12–64 characters)');
    $data = [
        'institution' => $this->argument('name'), 'email' => $email,
        'name' => $this->option('admin-name'), 'password' => $password,
    ];
    $validator = Validator::make($data, [
        'institution' => 'required|string|max:180|unique:institutions,name',
        'email' => 'required|email|max:255|unique:users,email', 'name' => 'required|string|max:120',
        'password' => 'required|string|min:12|max:64',
    ]);
    if ($validator->fails()) {
        $this->error($validator->errors()->first());

        return 1;
    }
    DB::transaction(function () use ($data) {
        $institution = DB::table('institutions')->insertGetId(['name' => $data['institution']]);
        $user = User::create([
            'name' => $data['name'], 'email' => $data['email'], 'password' => $data['password'],
            'role' => 'admin', 'institution_id' => $institution,
        ]);
        DB::table('audit_logs')->insert([
            'institution_id' => $institution, 'actor_id' => $user->id,
            'action' => 'institution.created', 'resource' => 'institution:'.$institution, 'created_at' => now(),
        ]);
    });
    $this->info('Institution and administrator created.');

    return 0;
})->purpose('Provision an institution and its first administrator');

Artisan::command('learning:weekly-digests', function () {
    $end = now();
    $start = $end->copy()->subDays(7);
    $period = $end->copy()->setTimezone('Asia/Colombo')->format('o-W');
    $links = App\Domain\Submissions::links();
    foreach ($links as $link) {
        $count = array_sum(Progress::activity(User::findOrFail($link->student_id), $start, $end)['work']);
        if ($count > 0) {
            Notifications::send([$link->guardian_id], "weekly:$period:student:$link->student_id",
                'සතිපතා ප්‍රගති සාරාංශය', "පසුගිය දින හතේ නිම කළ වැඩ ගණන $count යි (ප්‍රශ්න, ටියුට් සහ පැවරුම්). වැඩි විස්තර සඳහා ප්‍රගති පිටුව බලන්න.", '/dashboard', email: true);
        }
    }
})->purpose('Send in-app weekly progress digests to linked guardians');

Artisan::command('learning:assignment-reminders', function () {
    $this->info('Assignments not handed in: '.App\Domain\Submissions::remindParents());
})->purpose('Remind parents about assignments their child has not handed in by the due date');

Schedule::command('learning:assignment-reminders')->dailyAt('07:00')->timezone('Asia/Colombo');
Schedule::command('learning:weekly-digests')->weeklyOn(1, '07:00')->timezone('Asia/Colombo');

require __DIR__.'/game-console.php';

Artisan::command('tutor:import-syllabus {--path= : Folder that holds grade-9 … grade-11} {--grade=* : Only these grades}', function () {
    $root = $this->option('path') ?: base_path('../../textbooks');
    $grades = array_map('intval', $this->option('grade')) ?: null;
    $summary = (new App\Domain\Tutor\SyllabusImporter)->import($root, $grades);
    $this->table(['Grade', 'Chapters', 'Pages'], collect($summary)->map(fn ($row, $grade) => [$grade, $row['chapters'], $row['pages']])->values());
    return $summary ? 0 : 1;
})->purpose('Import the Grade 9–11 textbook syllabus into the math tutor knowledge base');

Artisan::command('lessons:remove-old {grade} {--keep= : Slug prefix of the lessons to keep, for example g6-t1-} {--institution=1} {--force : Really remove; without it only the counts are shown}', function () {
    $counts = App\Domain\LessonRemoval::run((int) $this->option('institution'), (int) $this->argument('grade'), (string) $this->option('keep'), (bool) $this->option('force'));
    $this->table(['Item', $this->option('force') ? 'Removed' : 'Would be removed'], collect($counts)->map(fn ($count, $item) => [$item, $count])->values());
    if (! $this->option('force')) {
        $this->warn('Nothing was changed. Back up the database, then run it again with --force.');
    }
})->purpose('Remove a grade\'s earlier lessons, textbooks, questions, tutes, assignments and game levels after a new syllabus replaces them');

Artisan::command('grades:remove {grades* : Grades to remove, for example 6 7 8} {--institution=1} {--textbooks : Also remove the grade\'s textbooks and its pages in the math tutor} {--force : Really remove; without it only the counts are shown}', function () {
    $status = 0;
    foreach (array_map('intval', $this->argument('grades')) as $grade) {
        try {
            $counts = App\Domain\LessonRemoval::removeGrade((int) $this->option('institution'), $grade, (bool) $this->option('force'), (bool) $this->option('textbooks'));
            $this->info("Grade $grade");
            $this->table(['Item', $this->option('force') ? 'Removed' : 'Would be removed'], collect($counts)->map(fn ($count, $item) => [$item, $count])->values());
        } catch (RuntimeException $error) {
            $this->error($error->getMessage());
            $status = 1;
        }
    }
    if (! $this->option('force')) {
        $this->warn('Nothing was changed. Back up the database, then run it again with --force.');
    }

    return $status;
})->purpose('Remove grades the system no longer teaches: lessons, questions, tutes, game worlds and empty classes (textbooks stay unless --textbooks)');

Artisan::command('tutes:publish {folder : Folder in database/tutes} {--institution=1} {--teacher=2}', function () {
    $result = App\Domain\TuteQuestions::publish(database_path('tutes/'.basename($this->argument('folder'))), (int) $this->option('institution'), (int) $this->option('teacher'));
    $this->info("Tute {$result['id']} is published with {$result['questions']} questions".($result['kept'] ? ' (questions left as they were: students have answered them).' : '.'));
})->purpose('Publish a prepared tute: on-screen questions and one PDF for each language');
