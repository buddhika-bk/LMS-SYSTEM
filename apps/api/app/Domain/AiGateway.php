<?php

namespace App\Domain;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;

class AiGateway
{
    public function chunks(WorkspaceAccess $access, ?int $topicId, string $queryText = ''): Collection
    {
        $query = $access->tenantQuery('textbooks')->where('status', 'approved')
            ->join('textbook_pages', 'textbook_pages.textbook_id', '=', 'textbooks.id')
            ->where('needs_review', false)->where('textbook_pages.text', '<>', '');
        if ($access->user->role === 'student') {
            $query->whereIn('textbooks.grade', $access->classes()->select('classes.grade'));
        }
        if ($topicId) {
            $query->where('textbooks.topic_id', $topicId);
        }
        preg_match_all('/[\p{L}\p{M}\p{N}]{2,}/u', mb_strtolower($queryText), $matches);
        $terms = array_slice(array_unique($matches[0]), 0, 8);
        if ($terms) {
            $scores = array_fill(0, count($terms), 'CASE WHEN LOWER(textbook_pages.text) LIKE ? OR LOWER(textbook_pages.chapter) LIKE ? THEN 1 ELSE 0 END');
            $bindings = array_merge(...array_map(fn ($term) => ["%$term%", "%$term%"], $terms));
            $query->orderByRaw(implode(' + ', $scores).' DESC', $bindings);
        }

        return $query->orderByDesc('textbooks.approved_at')->orderByDesc('textbooks.id')->orderBy('textbook_pages.page')
            ->limit(35)->get(['textbooks.id', 'textbooks.title', 'textbooks.edition', 'textbook_pages.chapter',
                'textbook_pages.page', 'textbook_pages.text'])
            ->map(fn ($page) => [
                'textbookVersionId' => (string) $page->id, 'title' => mb_substr($page->title.' · '.$page->edition, 0, 180),
                'chapter' => $page->chapter ?: 'Chapter', 'page' => $page->page,
                'text' => mb_substr($page->text, 0, 9000),
            ]);
    }

    public function json(string $path, array $payload): array
    {
        try {
            $response = $this->request()->timeout(10)->post($path, $payload);
        } catch (ConnectionException) {
            abort(503, 'The learning service is temporarily unavailable. Please try again.');
        }
        abort_unless($response->successful() && is_array($response->json()), 503,
            'The learning service is temporarily unavailable. Please try again.');

        return $response->json();
    }

    public function extract($stream): array
    {
        return $this->request()->timeout(85)->attach('file', $stream, 'textbook.pdf', ['Content-Type' => 'application/pdf'])
            ->post('/textbooks/extract')->throw()->json();
    }

    private function request(): PendingRequest
    {
        abort_unless(config('learning.ai_token'), 503, 'The learning service is temporarily unavailable.');

        return Http::baseUrl(rtrim(config('learning.ai_url'), '/').'/internal/v1')
            ->acceptJson()->withToken(config('learning.ai_token'))->connectTimeout(3);
    }
}
