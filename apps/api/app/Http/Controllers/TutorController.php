<?php

namespace App\Http\Controllers;

use App\Domain\AiGateway;
use App\Domain\WorkspaceAccess;
use Illuminate\Http\Request;

class TutorController
{
    public function __invoke(Request $request, AiGateway $ai): array
    {
        $access = new WorkspaceAccess($request->user());
        $access->requireRole('student', 'teacher');
        $data = $request->validate(['message' => 'required|string|max:500', 'topicId' => 'nullable|integer|min:1']);
        $topicId = $data['topicId'] ?? null;
        if ($topicId) {
            $access->topics()->find($topicId) ?? abort(404);
        }
        $language = $access->user->locale === 'en' ? 'en' : 'si';
        $chunks = $ai->chunks($access, $topicId, $data['message']);
        if ($chunks->isEmpty()) {
            return $this->fallback($language);
        }
        $result = $ai->json('/tutor', [
            'question' => $data['message'], 'language' => $language, 'chunks' => $chunks->values()->all(),
            'lessonScoped' => $topicId !== null,
        ]);
        $validation = validator($result, [
            'answer' => 'required|string|max:8000', 'sourceRefs' => 'present|array|max:8',
            'sourceRefs.*.textbookVersionId' => 'required|string|max:60', 'sourceRefs.*.page' => 'required|integer|min:1',
            'status' => 'required|in:grounded,insufficient_evidence',
            'confidenceBand' => 'required|in:medium,low', 'teacherReviewRequired' => 'required|boolean',
            'modelVersion' => 'required|string|max:255',
        ]);
        abort_if($validation->fails(), 502, 'The learning service returned invalid content.');
        if ($result['status'] !== 'grounded') {
            return $this->fallback($language);
        }
        $references = collect($result['sourceRefs'])->map(function ($source) use ($chunks) {
            $matching = $chunks->first(fn ($chunk) => $chunk['textbookVersionId'] === $source['textbookVersionId']
                && (int) $chunk['page'] === (int) $source['page']);

            return $matching ? array_diff_key($matching, ['text' => true]) : null;
        });
        if ($references->isEmpty() || $references->contains(null)) {
            return $this->fallback($language);
        }

        return [...$validation->validated(), 'sourceRefs' => $references->all()];
    }

    private function fallback(string $language): array
    {
        return [
            'answer' => $language === 'en' ? 'I could not match this question to an approved lesson. Try asking about a topic by name, or check with your teacher.'
                : 'මේ ප්‍රශ්නයට ගැළපෙන අනුමත පාඩමක් හමු වුණේ නැහැ. පාඩමක නම ඇතුළත් කර නැවත අසන්න, නැත්නම් ඔබේ ගුරුවරයාගෙන් විමසන්න.',
            'sourceRefs' => [], 'status' => 'insufficient_evidence', 'confidenceBand' => 'low', 'teacherReviewRequired' => true,
        ];
    }
}
