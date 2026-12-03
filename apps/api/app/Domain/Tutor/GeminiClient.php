<?php

namespace App\Domain\Tutor;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Google Gemini (Generative Language API) for the math tutor. Tries each configured model in order and moves
 * on when one is overloaded, rate-limited, unavailable or too slow, so a busy model never leaves a student
 * without an answer. The key is sent in the x-goog-api-key header, never in the URL.
 */
final class GeminiClient
{
    private const URL = 'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent';

    public static function configured(): bool
    {
        return filled(config('learning.gemini_key'));
    }

    /** @return list<string> */
    public static function models(): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) config('learning.gemini_models')))));
    }

    /**
     * @param  list<array{role: string, text: string}>  $turns  user/model turns, oldest first, ending with the user turn
     * @return array{text: string, model: string}
     *
     * @throws \RuntimeException when no model produced an answer
     */
    public function generate(string $system, array $turns, array $schema, int $maxTokens = 4096, ?string $thinking = null): array
    {
        $body = [
            'systemInstruction' => ['parts' => [['text' => $system]]],
            'contents' => array_map(fn ($turn) => ['role' => $turn['role'] === 'model' ? 'model' : 'user', 'parts' => [['text' => $turn['text']]]], $turns),
            'generationConfig' => [
                'responseMimeType' => 'application/json',
                'responseSchema' => $schema,
                'maxOutputTokens' => $maxTokens,
                // Gemini 3 models reason best at their default temperature, so it is not lowered. Problems get deeper
                // thinking (checked working); concept questions stay quick.
                'thinkingConfig' => ['thinkingLevel' => $thinking ?? (string) config('learning.gemini_thinking', 'low')],
            ],
        ];
        $deadline = microtime(true) + (int) config('learning.gemini_total_seconds', 100);
        $failures = [];
        $models = self::models();
        foreach ($models as $index => $model) {
            $left = $deadline - microtime(true);
            // Share what is left fairly, so a slow first model can't starve the fallbacks.
            $share = $left / max(1, count($models) - $index);
            if ($left < 15) {
                break;
            }
            try {
                $response = Http::withHeaders(['x-goog-api-key' => config('learning.gemini_key')])
                    ->acceptJson()->connectTimeout(20)->timeout((int) max(15, min($share, (int) config('learning.gemini_model_seconds', 45), $left)))
                    ->post(sprintf(self::URL, rawurlencode($model)), $body);
            } catch (ConnectionException $error) {
                $failures[] = "$model: timeout";

                continue;
            }
            if (! $response->successful()) {
                $failures[] = "$model: ".$response->status().' '.mb_substr((string) $response->json('error.message'), 0, 80);
                // Overloaded (503), rate limit or quota (429), unavailable model (404/400 "no longer available"): try the next one.
                continue;
            }
            $candidate = $response->json('candidates.0');
            $text = collect($candidate['content']['parts'] ?? [])->pluck('text')->filter()->last();
            if (! is_string($text) || trim($text) === '') {
                $failures[] = "$model: empty (".($candidate['finishReason'] ?? 'no candidate').')';

                continue;
            }

            return ['text' => $text, 'model' => $model];
        }
        Log::warning('Gemini tutor request failed on every model.', ['failures' => $failures]);

        throw new \RuntimeException('Gemini did not answer: '.implode('; ', $failures));
    }
}
