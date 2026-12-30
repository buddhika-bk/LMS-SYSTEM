<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new \RuntimeException('Synthetic fixtures are available only in local and test environments.');
        }
        DB::transaction(function () {
            if (DB::table('institutions')->where('demo', true)->exists()) {
                return;
            }
            $institution = DB::table('institutions')->insertGetId(['name' => 'MathPath Academy', 'demo' => true]);
            $accounts = collect([
                'student' => 'Shanuli Tasindi',
                'teacher' => 'Sarath C. Pathirana',
                'parent' => 'නිමාලි පෙරේරා',
                'admin' => 'MathPath Admin',
            ])->map(fn ($name, $role) => User::create([
                'name' => $name, 'email' => "$role@demo.mathpath.lk", 'password' => 'MathpathDemo!26',
                'role' => $role, 'institution_id' => $institution, 'locale' => 'si',
            ]));
            $additionalStudent = User::create([
                'name' => 'කවිඳු ජයසිංහ', 'email' => 'kavindu@demo.mathpath.lk',
                'password' => 'MathpathDemo!26', 'role' => 'student', 'institution_id' => $institution,
            ]);
            $teacher = $accounts['teacher']->id;
            $student = $accounts['student']->id;
            $class = DB::table('classes')->insertGetId(['institution_id' => $institution, 'name' => '9 ශ්‍රේණිය A', 'grade' => 9]);
            DB::table('class_members')->insert([
                ['class_id' => $class, 'user_id' => $teacher],
                ['class_id' => $class, 'user_id' => $student],
                ['class_id' => $class, 'user_id' => $additionalStudent->id],
            ]);
            DB::table('guardian_links')->insert([
                'guardian_id' => $accounts['parent']->id, 'student_id' => $student,
                'verified_at' => now(), 'consented_at' => now(),
            ]);

            $lessons = [
                [
                    'numbers', 'ස්වාභාවික සංඛ්‍යා', 'Whole numbers', 'සංඛ්‍යා කියවීම, ලිවීම සහ ස්ථානීය අගය හඳුනා ගනිමු.',
                    'ස්වාභාවික සංඛ්‍යා ගණන් කිරීම සඳහා භාවිතා කරයි. 348 යන සංඛ්‍යාවේ 3 සියයේ ස්ථානයේ, 4 දහයේ ස්ථානයේ, 8 එකේ ස්ථානයේ ඇත. ඒ නිසා 348 = 300 + 40 + 8 වේ. එකතු කිරීමේදී එකම ස්ථානයේ ඉලක්කම් එකට ගණනය කරමු. උදාහරණයක් ලෙස 20 + 5 = 25 වේ.',
                    '348 = 300 + 40 + 8', 12, ['25 + 14 හි අගය කීයද?', '39', 'එකේ ස්ථාන 5 + 4 = 9. දහයේ ස්ථාන 20 + 10 = 30. එකතුව 39.'],
                ],
                [
                    'fractions', 'භාග', 'Fractions', 'සමාන කොටස් හඳුනාගෙන සරල භාග එකතු කරමු.',
                    'භාගයක් මඟින් සමස්තයක සමාන කොටස්වලින් කිහිපයක් පෙන්වයි. හරය සමාන කොටස් ගණනයි. ලවය තෝරාගත් කොටස් ගණනයි. හරය සමාන භාග එකතු කරන විට ලව එකතු කර හරය එලෙසම තබන්න. 1/4 + 2/4 = 3/4. හර වෙනස් නම් සමාන හරයක් සොයා ගන්න: 1/2 + 1/4 = 3/4.',
                    '1/4 + 2/4 = 3/4', 15, ['1/4 + 2/4 ගණනය කරන්න.', '3/4', 'හරය 4 ලෙස තබා ලව 1 + 2 = 3 එකතු කරන්න. පිළිතුර 3/4.'],
                ],
                [
                    'geometry', 'ජ්‍යාමිතිය', 'Geometry', 'හැඩතල, රේඛා සහ කෝණ හඳුනා ගනිමු.',
                    'සෘජු කෝණයක් අංශක 90 කි. වර්ගයක පැති හතරම එකම දිගකින් යුක්ත වන අතර සෘජු කෝණ හතරක් ඇත. ත්‍රිකෝණයක පැති තුනක් සහ ශීර්ෂ තුනක් ඇත. දිග සහ පළල වෙනස් වුවත් සෘජුකෝණාස්‍රයක සෑම කෝණයක්ම සෘජු කෝණයකි.',
                    'සෘජු කෝණය = 90°', 10, ['සෘජු කෝණයක අංශක ගණන කීයද?', '90', 'සෘජු කෝණයක ප්‍රමාණය අංශක 90 කි.'],
                ],
                [
                    'measurement', 'මිනුම්', 'Measurement', 'දිග, ස්කන්ධය සහ ධාරිතාව මැනීමට ඒකක තෝරමු.',
                    'දිග මැනීමට සෙන්ටිමීටර සහ මීටර භාවිතා කරමු. මීටරයක් සෙන්ටිමීටර 100 ට සමාන වේ. මීටර සෙන්ටිමීටරවලට පරිවර්තනය කිරීමට 100 න් ගුණ කරන්න. 2 × 100 = 200. එබැවින් 2 m = 200 cm වේ.',
                    '2 m = 200 cm', 12, ['මීටර 3 ක් සෙන්ටිමීටර කීයක්ද?', '300', 'මීටරයකට සෙන්ටිමීටර 100 යි. 3 × 100 = 300.'],
                ],
                [
                    'decimals', 'දශම සංඛ්‍යා', 'Decimals', 'දහයෙන් පංගු හා සියයෙන් පංගු දශම ලෙස ලියමු.',
                    'දශම ලකුණට දකුණින් පළමු ස්ථානය දහයෙන් පංගුයි. දෙවන ස්ථානය සියයෙන් පංගුයි. 0.5 යනු දහයෙන් පංගු පහකි. 0.50 සහ 0.5 එකම අගය පෙන්වයි. 0.2 + 0.3 = 0.5 වේ.',
                    '0.2 + 0.3 = 0.5', 12, ['0.2 + 0.3 හි අගය කීයද?', '0.5', 'දහයෙන් පංගු දෙක සහ තුන එකතු කළ විට දහයෙන් පංගු පහකි.'],
                ],
                [
                    'data', 'දත්ත', 'Data', 'වගු සහ ප්‍රස්තාර කියවා ප්‍රශ්නවලට පිළිතුරු දෙමු.',
                    'දත්ත වගුවක් අගයන් පේළි සහ තීරුවලින් පිළිවෙළට පෙන්වයි. තීරු ප්‍රස්තාරයක තීරුවේ උස එම කාණ්ඩයේ අගය පෙන්වයි. කාණ්ඩ දෙකක් සසඳන විට පරිමාණය කියවා විශාල අගයෙන් කුඩා අගය අඩු කරන්න.',
                    '8 − 3 = 5', 8, ['අගයන් 8 සහ 3 අතර වෙනස කීයද?', '5', 'විශාල අගයෙන් කුඩා අගය අඩු කරන්න: 8 − 3 = 5.'],
                ],
            ];
            foreach ($lessons as $i => [$slug, $title, $subtitle, $description, $reading, $example, $minutes, $question]) {
                $topic = DB::table('topics')->insertGetId([
                    'institution_id' => $institution, 'slug' => $slug, 'title' => $title, 'subtitle' => $subtitle,
                    'description' => $description, 'chapter' => $title, 'page' => $i + 1, 'grade' => 9,
                    'reading' => $reading, 'example' => $example, 'minutes' => $minutes,
                ]);
                $book = DB::table('textbooks')->insertGetId([
                    'institution_id' => $institution, 'uploaded_by' => $teacher, 'approved_by' => $teacher,
                    'topic_id' => $topic, 'grade' => 9, 'title' => 'MathPath ආදර්ශ පාඩම්', 'edition' => 'Synthetic demo',
                    'checksum' => hash('sha256', $reading), 'rights_confirmed_at' => now(), 'approved_at' => now(),
                    'status' => 'approved', 'model_version' => 'demo-authored-v1', 'created_at' => now(), 'updated_at' => now(),
                ]);
                DB::table('textbook_pages')->insert([
                    'textbook_id' => $book, 'page' => $i + 1, 'chapter' => $title,
                    'text' => $reading, 'needs_review' => false,
                ]);
                $snapshot = [
                    'prompt' => $question[0], 'type' => 'number', 'options' => [], 'answer' => $question[1],
                    'explanation' => $question[2], 'marks' => 1,
                ];
                $questionId = DB::table('questions')->insertGetId([
                    ...$snapshot, 'options' => '[]', 'institution_id' => $institution, 'topic_id' => $topic,
                    'author_id' => $teacher, 'status' => 'approved',
                ]);
                if ($i < 4) {
                    $assignment = DB::table('assignments')->insertGetId([
                        'institution_id' => $institution, 'class_id' => $class, 'topic_id' => $topic, 'author_id' => $teacher,
                        'title' => "$title · පුහුණුව", 'description' => $description, 'status' => 'published',
                        'published_at' => now()->subDays(5), 'due_date' => now()->addDays(14)->toDateString(),
                    ]);
                    $item = DB::table('assignment_questions')->insertGetId([
                        'assignment_id' => $assignment, 'question_id' => $questionId,
                        'snapshot' => json_encode($snapshot, JSON_UNESCAPED_UNICODE),
                    ]);
                    if (in_array($i, [0, 2], true)) {
                        $attempt = DB::table('attempts')->insertGetId([
                            'assignment_id' => $assignment, 'student_id' => $student, 'status' => 'completed',
                            'score' => $i === 0 ? 1 : 0, 'total' => 1, 'submitted_at' => now()->subDays($i === 0 ? 1 : 2),
                            'feedback' => 'පිළිතුරු සමාලෝචනය කර නැවත පුහුණු වන්න.',
                        ]);
                        DB::table('responses')->insert([
                            'attempt_id' => $attempt, 'question_id' => $item, 'answer' => $i === 0 ? '39' : '180',
                            'correct' => $i === 0, 'feedback' => $question[2],
                        ]);
                    }
                    if ($i === 1) {
                        $attempt = DB::table('attempts')->insertGetId([
                            'assignment_id' => $assignment, 'student_id' => $additionalStudent->id, 'status' => 'needs_review',
                            'total' => 1, 'submitted_at' => now()->subDay(),
                            'feedback' => 'ඔබේ පිළිතුරු ගුරුවරයාගේ පරීක්ෂාවට යවා ඇත.',
                        ]);
                        DB::table('responses')->insert([
                            'attempt_id' => $attempt, 'question_id' => $item, 'answer' => 'අටෙන් හයක්',
                            'feedback' => 'ගුරුවරයා ඔබේ පිළිතුර පරීක්ෂා කරයි.',
                        ]);
                    }
                }
            }
        });
        $this->call([GameSeeder::class, GameDemoContentSeeder::class]);
    }
}
