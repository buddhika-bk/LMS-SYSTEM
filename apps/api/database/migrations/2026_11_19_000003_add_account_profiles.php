<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('bio', 350)->nullable();
            $table->string('theme', 5)->default('light');
            $table->string('avatar_key')->nullable();
            $table->string('avatar_mime', 32)->nullable();
        });

        $demoAccounts = [
            'student' => ['සෙනුලි පෙරේරා', 'Shanuli Tasindi'],
            'teacher' => ['මල්කා ද සිල්වා', 'Sarath C. Pathirana'],
        ];
        foreach ($demoAccounts as $role => [$originalName, $newName]) {
            DB::table('users')
                ->whereIn('institution_id', DB::table('institutions')->where('demo', true)->select('id'))
                ->where('email', "$role@demo.mathpath.lk")
                ->where('role', $role)
                ->where('name', $originalName)
                ->update(['name' => $newName]);
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['bio', 'theme', 'avatar_key', 'avatar_mime']);
        });
    }
};
