<?php

namespace App\Jobs;

use App\Domain\AiGateway;
use App\Domain\PrivateUploads;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class ExtractTextbook implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 110;

    public array $backoff = [5, 15];

    public function __construct(public int $textbookId, public int $institutionId) {}

    public function handle(AiGateway $ai): void
    {
        $book = $this->books()->first();
        if (! $book || ! in_array($book->status, ['queued', 'processing'], true)) {
            return;
        }
        $this->books()->update(['status' => 'processing', 'updated_at' => now()]);
        $stream = PrivateUploads::disk()->readStream($book->object_key);
        if (! is_resource($stream)) {
            throw new RuntimeException('The source file could not be read.');
        }
        try {
            $result = $ai->extract($stream);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
        $payload = validator($result, [
            'checksum' => 'required|string|size:64', 'pageCount' => 'required|integer|between:1,250',
            'pages' => 'required|array|min:1|max:250',
            'pages.*.page' => 'required|integer|distinct|between:1,250',
            'pages.*.text' => 'present|nullable|string|max:30000',
            'pages.*.needsReview' => 'required|boolean', 'modelVersion' => 'required|string|max:255',
        ])->validate();
        if (count($payload['pages']) !== $payload['pageCount'] || ! hash_equals($book->checksum, $payload['checksum'])) {
            throw new RuntimeException('Textbook extraction mismatched its source.');
        }
        DB::transaction(function () use ($payload) {
            $book = $this->books()->lockForUpdate()->first();
            if ($book?->status !== 'processing') {
                return;
            }
            DB::table('textbook_pages')->where('textbook_id', $this->textbookId)->delete();
            foreach (array_chunk($payload['pages'], 20) as $pages) {
                DB::table('textbook_pages')->insert(array_map(fn ($page) => [
                    'textbook_id' => $this->textbookId, 'page' => $page['page'],
                    'text' => $page['text'] ?? '', 'needs_review' => $page['needsReview'],
                ], $pages));
            }
            $this->books()->update(['status' => 'review', 'model_version' => $payload['modelVersion'], 'updated_at' => now()]);
        });
    }

    public function failed(Throwable $exception): void
    {
        $this->books()->whereIn('status', ['queued', 'processing'])->update([
            'status' => 'failed', 'updated_at' => now(),
            'processing_error' => 'Text extraction could not be completed. Check the PDF and retry.',
        ]);
        Log::warning('Textbook extraction failed.', ['textbookId' => $this->textbookId, 'type' => $exception::class]);
    }

    private function books(): Builder
    {
        return DB::table('textbooks')->where('id', $this->textbookId)->where('institution_id', $this->institutionId);
    }
}
