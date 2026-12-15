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
    $links = DB::table('guardian_links')
        ->join('users as guardians', 'guardian_links.guardian_id', '=', 'guardians.id')
        ->join('users as students', 'guardian_links.student_id', '=', 'students.id')
        ->whereColumn('guardians.institution_id', 'students.institution_id')
        ->where('guardians.role', 'parent')->where('guardians.status', 'active')
        ->where('students.role', 'student')->where('students.status', 'active')
        ->whereNotNull('guardian_links.verified_at')->whereNotNull('guardian_links.consented_at')
        ->whereNull('guardian_links.revoked_at')
        ->get(['guardian_links.guardian_id', 'guardian_links.student_id', 'students.institution_id']);
    foreach ($links as $link) {
        $count = Progress::finalAttempts($link->student_id, $link->institution_id)
            ->whereBetween('attempts.submitted_at', [$start, $end])->count();
        if ($count > 0) {
            Notifications::send([$link->guardian_id], "weekly:$period:student:$link->student_id",
                'සතිපතා ප්‍රගති සාරාංශය', "පසුගිය දින හතේ සම්පූර්ණ කළ අභ්‍යාස ගණන $count යි. වැඩි විස්තර සඳහා ප්‍රගති පිටුව බලන්න.", '/');
        }
    }
})->purpose('Send in-app weekly progress digests to linked guardians');

Schedule::command('learning:weekly-digests')->weeklyOn(1, '07:00')->timezone('Asia/Colombo');

require __DIR__.'/game-console.php';

Artisan::command('tutor:import-syllabus {--path= : Folder that holds grade-6 … grade-11} {--grade=* : Only these grades}', function () {
    $root = $this->option('path') ?: base_path('../../textbooks');
    $grades = array_map('intval', $this->option('grade')) ?: null;
    $summary = (new App\Domain\Tutor\SyllabusImporter)->import($root, $grades);
    $this->table(['Grade', 'Chapters', 'Pages'], collect($summary)->map(fn ($row, $grade) => [$grade, $row['chapters'], $row['pages']])->values());
    return $summary ? 0 : 1;
})->purpose('Import the Grade 6–11 textbook syllabus into the math tutor knowledge base');
