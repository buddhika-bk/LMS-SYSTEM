<?php

namespace App\Domain\Game;

use App\Domain\WorkspaceAccess;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Game-specific scoping on top of WorkspaceAccess (Phase 0 decision D6).
 * Students see only published content for grades they are enrolled in and only their own profiles;
 * teachers see worlds for the grades of their classes; admins see their whole institution.
 */
class GameAccess
{
    public function __construct(public readonly WorkspaceAccess $access)
    {
        $access->requireRole('student', 'teacher', 'admin');
    }

    public static function for(User $user): self
    {
        return new self(new WorkspaceAccess($user));
    }

    public function user(): User
    {
        return $this->access->user;
    }

    public function isStudent(): bool
    {
        return $this->user()->role === 'student';
    }

    public function requireStudent(): void
    {
        $this->access->requireRole('student');
    }

    public function worlds(): Builder
    {
        $query = $this->access->tenantQuery('game_worlds');
        if ($this->user()->role !== 'admin') {
            $query->whereIn('game_worlds.grade', $this->access->classes()->select('classes.grade'));
        }
        if ($this->isStudent()) {
            $query->where('game_worlds.status', 'published');
        }

        return $query;
    }

    public function levels(int $worldId): Builder
    {
        $query = DB::table('game_levels')->where('game_levels.world_id', $worldId)
            ->where('game_levels.institution_id', $this->user()->institution_id);
        if ($this->isStudent()) {
            $query->where('game_levels.status', 'published');
        }

        return $query;
    }

    /** The student's active world: the highest enrolled grade that has a published world. */
    public function currentWorld(): ?object
    {
        $this->requireStudent();

        return $this->worlds()->orderByDesc('grade')->first();
    }

    /** One profile per student per grade world; created on first visit and never shared across grades. */
    public function profile(object $world): object
    {
        $this->requireStudent();
        abort_unless((int) $world->institution_id === (int) $this->user()->institution_id, 404);
        $selector = ['student_id' => $this->user()->id, 'world_id' => $world->id];
        DB::table('student_game_profiles')->insertOrIgnore([
            ...$selector, 'institution_id' => $this->user()->institution_id,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return DB::table('student_game_profiles')->where($selector)->first();
    }
}
