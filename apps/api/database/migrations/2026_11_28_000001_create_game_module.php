<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Game module foundation (docs/game-module-architecture.md, Phase 0 audit decisions D1–D8).
 * Additive only: new game_* / student_* tables plus nullable metadata on questions and topics.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('questions', function (Blueprint $table) {
            $table->unsignedTinyInteger('difficulty')->nullable();
            $table->string('learning_outcome', 255)->nullable();
        });
        Schema::table('topics', function (Blueprint $table) {
            $table->string('curriculum_version', 40)->nullable();
        });

        Schema::create('game_worlds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained();
            $table->unsignedTinyInteger('grade');
            $table->string('name', 120);
            $table->string('slug', 80);
            $table->string('curriculum_version', 40)->nullable();
            $table->json('theme_config')->nullable();
            $table->string('status', 16)->default('draft');
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->unique(['institution_id', 'grade']);
            $table->unique(['institution_id', 'slug']);
        });

        Schema::create('game_levels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained();
            $table->foreignId('world_id')->constrained('game_worlds')->restrictOnDelete();
            $table->unsignedTinyInteger('level_number');
            $table->string('title', 160);
            $table->text('topic_summary')->nullable();
            $table->unsignedSmallInteger('question_count');
            $table->unsignedTinyInteger('pass_percentage')->default(60);
            $table->unsignedSmallInteger('xp_reward')->default(0);
            $table->unsignedSmallInteger('max_attempts')->nullable();
            $table->string('status', 16)->default('draft');
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->unique(['world_id', 'level_number']);
            $table->index(['institution_id', 'status']);
        });

        Schema::create('game_level_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('level_id')->constrained('game_levels')->cascadeOnDelete();
            $table->foreignId('question_id')->constrained('questions');
            $table->foreignId('topic_id')->constrained('topics');
            $table->unsignedTinyInteger('difficulty_weight')->default(1);
            $table->boolean('is_active')->default(true);
            $table->unique(['level_id', 'question_id']);
            $table->index('question_id');
        });

        Schema::create('game_mini_games', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('title', 120);
            $table->string('game_type', 32);
            $table->unsignedTinyInteger('min_grade');
            $table->unsignedTinyInteger('max_grade');
            $table->json('config_schema')->nullable();
            $table->string('asset_manifest', 255)->nullable();
            $table->string('status', 16)->default('planned');
            $table->timestamps();
        });

        Schema::create('game_level_mini_games', function (Blueprint $table) {
            $table->id();
            $table->foreignId('level_id')->constrained('game_levels')->cascadeOnDelete();
            $table->foreignId('mini_game_id')->constrained('game_mini_games');
            $table->json('launch_config')->nullable();
            $table->unsignedSmallInteger('bonus_xp')->default(0);
            $table->unsignedSmallInteger('bonus_coins')->default(0);
            $table->boolean('is_active')->default(true);
            $table->unique(['level_id', 'mini_game_id']);
        });

        Schema::create('student_game_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained();
            $table->foreignId('student_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('world_id')->constrained('game_worlds')->restrictOnDelete();
            $table->string('base_presentation', 16)->nullable();
            $table->string('character_name', 60)->nullable();
            $table->json('character_config')->nullable();
            $table->unsignedInteger('total_xp')->default(0);
            $table->integer('coin_balance_cache')->default(0);
            $table->string('status', 16)->default('active');
            $table->timestamps();
            $table->unique(['student_id', 'world_id']);
            $table->index(['institution_id', 'world_id']);
        });

        Schema::create('student_game_progress', function (Blueprint $table) {
            $table->id();
            $table->foreignId('profile_id')->constrained('student_game_profiles')->restrictOnDelete();
            $table->foreignId('level_id')->constrained('game_levels')->restrictOnDelete();
            $table->string('state', 16)->default('available');
            $table->decimal('best_percentage', 5, 2)->nullable();
            $table->timestamp('quiz_passed_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['profile_id', 'level_id']);
        });

        Schema::create('game_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('profile_id')->constrained('student_game_profiles')->restrictOnDelete();
            $table->foreignId('level_id')->constrained('game_levels')->restrictOnDelete();
            $table->unsignedSmallInteger('attempt_number');
            $table->string('status', 16)->default('in_progress');
            $table->unsignedSmallInteger('total_questions');
            $table->unsignedSmallInteger('total_marks');
            $table->decimal('score', 8, 2)->nullable();
            $table->decimal('percentage', 5, 2)->nullable();
            $table->boolean('passed')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('submitted_at')->nullable();
            $table->string('idempotency_key', 80)->nullable();
            $table->unique(['profile_id', 'level_id', 'attempt_number']);
            $table->unique(['profile_id', 'idempotency_key']);
            $table->index(['profile_id', 'status']);
            $table->index(['level_id', 'submitted_at']);
        });

        Schema::create('game_attempt_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attempt_id')->constrained('game_attempts')->restrictOnDelete();
            $table->foreignId('question_id')->constrained('questions');
            $table->json('content_snapshot');
            $table->json('marking_snapshot');
            $table->unsignedSmallInteger('display_order');
            $table->unsignedSmallInteger('marks_available');
            $table->unique(['attempt_id', 'display_order']);
            $table->unique(['attempt_id', 'question_id']);
        });

        Schema::create('game_attempt_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attempt_question_id')->unique()->constrained('game_attempt_questions')->restrictOnDelete();
            $table->json('answer_payload');
            $table->decimal('awarded_marks', 8, 2)->nullable();
            $table->boolean('is_correct')->nullable();
            $table->timestamp('answered_at');
        });

        Schema::create('game_mini_game_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('profile_id')->constrained('student_game_profiles')->restrictOnDelete();
            $table->foreignId('level_id')->constrained('game_levels')->restrictOnDelete();
            $table->foreignId('mini_game_id')->constrained('game_mini_games');
            $table->string('status', 16)->default('in_progress');
            $table->char('session_token_hash', 64)->nullable()->unique();
            $table->json('objective_state')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('skipped_at')->nullable();
            $table->index(['profile_id', 'level_id']);
        });

        Schema::create('game_avatar_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->nullable()->constrained();
            $table->string('item_code', 60)->unique();
            $table->string('category', 24);
            $table->string('title', 120);
            $table->json('compatibility')->nullable();
            $table->string('asset_key', 160);
            $table->unsignedInteger('price_coins')->default(0);
            $table->boolean('is_starter')->default(false);
            $table->json('unlock_rule')->nullable();
            $table->string('status', 16)->default('active');
            $table->index(['category', 'status']);
        });

        Schema::create('student_avatar_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('profile_id')->constrained('student_game_profiles')->restrictOnDelete();
            $table->foreignId('item_id')->constrained('game_avatar_items');
            $table->timestamp('acquired_at');
            $table->string('source_type', 24);
            $table->unique(['profile_id', 'item_id']);
        });

        Schema::create('student_avatar_equipment', function (Blueprint $table) {
            $table->id();
            $table->foreignId('profile_id')->constrained('student_game_profiles')->cascadeOnDelete();
            $table->string('category', 24);
            $table->foreignId('item_id')->constrained('game_avatar_items');
            $table->unique(['profile_id', 'category']);
        });

        Schema::create('game_rewards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->nullable()->constrained();
            $table->string('reward_code', 60)->unique();
            $table->string('reward_type', 24);
            $table->json('reward_value');
            $table->json('unlock_rule')->nullable();
            $table->string('status', 16)->default('active');
        });

        Schema::create('student_game_rewards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('profile_id')->constrained('student_game_profiles')->restrictOnDelete();
            $table->foreignId('reward_id')->constrained('game_rewards');
            $table->string('source_type', 32);
            $table->unsignedBigInteger('source_id');
            $table->timestamp('awarded_at');
            $table->unique(['profile_id', 'reward_id', 'source_type', 'source_id'], 'student_game_rewards_once');
        });

        // Append-only ledger for both coins and XP; profile caches must reconcile to these rows.
        Schema::create('game_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('profile_id')->constrained('student_game_profiles')->restrictOnDelete();
            $table->string('currency', 8);
            $table->string('transaction_type', 32);
            $table->integer('amount');
            $table->integer('balance_after');
            $table->string('source_type', 32);
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('idempotency_key', 120);
            $table->timestamp('created_at');
            $table->unique(['profile_id', 'idempotency_key']);
            $table->index(['profile_id', 'currency', 'id']);
        });

        Schema::create('game_achievements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->nullable()->constrained();
            $table->string('code', 60)->unique();
            $table->string('title', 120);
            $table->json('criteria');
            $table->foreignId('reward_id')->nullable()->constrained('game_rewards');
            $table->string('status', 16)->default('active');
        });

        Schema::create('student_achievements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('profile_id')->constrained('student_game_profiles')->restrictOnDelete();
            $table->foreignId('achievement_id')->constrained('game_achievements');
            $table->timestamp('achieved_at');
            $table->unique(['profile_id', 'achievement_id']);
        });

        // Platform reference catalogue (report §8). Original designs; none are playable until Phase 6.
        $now = now();
        DB::table('game_mini_games')->insert(collect([
            ['number_runner', 'Number Runner', 'movement', 6, 9],
            ['equation_match', 'Equation Match', 'matching', 6, 10],
            ['shape_builder', 'Shape Builder', 'building', 6, 9],
            ['treasure_logic_grid', 'Treasure Logic Grid', 'logic', 7, 11],
            ['bridge_builder', 'Bridge Builder', 'building', 7, 11],
            ['route_planner', 'Route Planner', 'planning', 8, 11],
            ['data_detective', 'Data Detective', 'data', 8, 11],
            ['algebra_lock', 'Algebra Lock', 'puzzle', 8, 11],
            ['strategy_arena', 'Strategy Arena', 'strategy', 9, 11],
            ['math_duel', 'Math Duel', 'duel', 6, 11],
        ])->map(fn ($game) => [
            'code' => $game[0], 'title' => $game[1], 'game_type' => $game[2],
            'min_grade' => $game[3], 'max_grade' => $game[4], 'status' => 'planned',
            'created_at' => $now, 'updated_at' => $now,
        ])->all());
    }

    public function down(): void
    {
        foreach ([
            'student_achievements', 'game_achievements', 'game_transactions', 'student_game_rewards', 'game_rewards',
            'student_avatar_equipment', 'student_avatar_items', 'game_avatar_items', 'game_mini_game_attempts',
            'game_attempt_answers', 'game_attempt_questions', 'game_attempts', 'student_game_progress',
            'student_game_profiles', 'game_level_mini_games', 'game_mini_games', 'game_level_questions',
            'game_levels', 'game_worlds',
        ] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('topics', fn (Blueprint $table) => $table->dropColumn('curriculum_version'));
        Schema::table('questions', fn (Blueprint $table) => $table->dropColumn(['difficulty', 'learning_outcome']));
    }
};
