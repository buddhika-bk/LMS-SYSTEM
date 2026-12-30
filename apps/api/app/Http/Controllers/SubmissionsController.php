<?php

namespace App\Http\Controllers;

use App\Domain\Game\StudentGameReport;
use App\Domain\Submissions;
use App\Domain\WorkspaceAccess;
use App\Models\User;
use Illuminate\Http\Request;

class SubmissionsController
{
    public function classFiles(Request $request, int $id): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('teacher');

        return Submissions::files($access, $id);
    }

    public function childWork(Request $request, int $id): array
    {
        $child = $this->child($request, $id);

        return ['name' => $child->name, ...Submissions::forChild(new WorkspaceAccess($child))];
    }

    public function childGames(Request $request, int $id): array
    {
        return StudentGameReport::for($this->child($request, $id));
    }

    public function ownGames(Request $request): array
    {
        (new WorkspaceAccess($request->user()))->requireRole('student');

        return StudentGameReport::for($request->user());
    }

    private function child(Request $request, int $id): User
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('parent');
        abort_unless($access->children()->where('users.id', $id)->exists(), 404);

        return User::findOrFail($id);
    }
}
