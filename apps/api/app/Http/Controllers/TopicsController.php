<?php

namespace App\Http\Controllers;

use App\Domain\WorkspaceAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class TopicsController
{
    public function store(Request $request): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('teacher', 'admin');
        $data = $request->validate([
            'slug' => ['required', 'string', 'max:80', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',
                Rule::unique('topics')->where('institution_id', $access->user->institution_id)],
            'title' => 'required|string|max:180', 'subtitle' => 'nullable|string|max:180',
            'description' => 'required|string|max:1800', 'chapter' => 'required|string|max:180',
            'grade' => 'required|'.\App\Domain\Grades::rule(), 'language' => 'nullable|in:si,en,ta',
            'minutes' => 'nullable|integer|between:1,120',
        ]);

        return DB::transaction(function () use ($access, $data) {
            $id = DB::table('topics')->insertGetId([
                ...$data, 'institution_id' => $access->user->institution_id,
                'language' => $data['language'] ?? 'si', 'minutes' => $data['minutes'] ?? 10,
                'subtitle' => $data['subtitle'] ?? '', 'reading' => '', 'example' => '',
            ]);
            $access->audit('topic.created', 'topic:'.$id);

            return ['id' => $id];
        });
    }
}
