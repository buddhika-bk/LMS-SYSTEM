<?php

namespace App\Domain\Tutor;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Google Gemini (Generative Language API) for the math tutor. Tries each configured model in order and moves
 * on when one is overloaded, rate-limited, unavailable or too slow, so a busy model never leaves a student
 * without an answer. The key is sent in the x-goog-api-key header, never in the URL.
 *
 * With $onText the answer is streamed (streamGenerateContent): $onText receives the text so far as it grows,
 * so the student sees the explanation being written instead of waiting for all of it.
 */
final class GeminiClient
{
    private const URL = 'https://generativelanguage.googleapis.com/v1beta/models/%s:%s';

    private const DOWN = 'gemini:down:';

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
     * @param  bool  $search  let the model look things up with Google Search (grounding) when the textbook has no answer
     * @param  (callable(string): void)|null  $onText  called with the text so far while it streams
     * @return array{text: string, model: string, web: list<array{title: string, url: string}>}
     *
     * @throws \RuntimeException when no model produced an answer
     */
    public function generate(string $system, array $turns, array $schema, int $maxTokens = 4096, ?string $thinking = null,
        bool $search = false, ?callable $onText = null): array
    {
        $body = [
            'systemInstruction' => ['parts' => [['text' => $system]]],
            // A turn may carry uploaded images/PDFs ("files": [{mime, data (base64)}]), sent inline before its text.
            'contents' => array_map(fn ($turn) => ['role' => $turn['role'] === 'model' ? 'model' : 'user', 'parts' => [
                ...array_map(fn ($file) => ['inlineData' => ['mimeType' => $file['mime'], 'data' => $file['data']]], $turn['files'] ?? []),
                ['text' => $turn['text']],
            ]], $turns),
            'generationConfig' => [
                'responseMimeType' => 'application/json',
                'responseSchema' => $schema,
                'maxOutputTokens' => $maxTokens,
                // Gemini 3 models reason best at their default temperature, so it is not lowered. Problems get deeper
                // thinking (checked working); concept questions stay quick.
                'thinkingConfig' => ['thinkingLevel' => $thinking ?? (string) config('learning.gemini_thinking', 'low')],
            ],
        ];
        if ($search) {
            $body['tools'] = [['google_search' => new \stdClass]];
        }
        $deadline = microtime(true) + (int) config('learning.gemini_total_seconds', 100);
        $failures = [];
        // Models that failed a moment ago (busy, out of quota, too slow) are tried last, so a student doesn't wait
        // for a timeout that another student already waited for.
        $all = self::models();
        $models = [...array_filter($all, fn ($m) => ! Cache::has(self::DOWN.$m)), ...array_filter($all, fn ($m) => Cache::has(self::DOWN.$m))];
        foreach ($models as $index => $model) {
            $left = $deadline - microtime(true);
            // Share what is left fairly, so a slow first model can't starve the fallbacks.
            $share = $left / max(1, count($models) - $index);
            if ($left < 15) {
                break;
            }
            $timeout = (int) max(15, min($share, (int) config('learning.gemini_model_seconds', 45), $left));
            $streamed = false;
            $emit = $onText ? function (string $text) use ($onText, &$streamed) {
                $streamed = true;
                $onText($text);
            } : null;
            try {
                $result = $this->call($model, $body, $timeout, $emit);
                // Not every model offers every thinking level (one may reject "minimal"): retry it at "low".
                if ($result['status'] === 400 && str_contains($result['error'], 'hinking level')
                    && ($body['generationConfig']['thinkingConfig']['thinkingLevel'] ?? 'low') !== 'low') {
                    $retry = $body;
                    $retry['generationConfig']['thinkingConfig']['thinkingLevel'] = 'low';
                    $result = $this->call($model, $retry, $timeout, $emit);
                }
                // Grounding with Google Search is not offered by every model and has its own (smaller) quota: retry
                // without the search tool.
                if (in_array($result['status'], [400, 429], true) && isset($body['tools'])) {
                    $retry = $body;
                    unset($retry['tools']);
                    $result = $this->call($model, $retry, $timeout, $emit);
                }
            } catch (ConnectionException|\GuzzleHttp\Exception\TransferException $error) {
                if ($streamed) {
                    throw new \RuntimeException("Gemini stopped while answering ($model).");
                }
                $failures[] = "$model: timeout";
                Cache::put(self::DOWN.$model, true, now()->addMinutes(10));

                continue;
            }
            if ($result['status'] !== 200) {
                $failures[] = "$model: ".$result['status'].' '.mb_substr($result['error'], 0, 80);
                if (in_array($result['status'], [429, 500, 503, 504], true)) {
                    Cache::put(self::DOWN.$model, true, now()->addMinutes($result['status'] === 429 ? 60 : 5));
                }
                // Overloaded (503), rate limit or quota (429), unavailable model (404/400 "no longer available"): try the next one.
                continue;
            }
            if (trim($result['text']) === '') {
                if ($streamed) {
                    throw new \RuntimeException("Gemini stopped while answering ($model).");
                }
                $failures[] = "$model: empty ({$result['finish']})";

                continue;
            }

            Log::info('Gemini answered.', ['model' => $model, 'seconds' => round(microtime(true) - $deadline + (int) config('learning.gemini_total_seconds', 100), 1),
                'thinking' => $body['generationConfig']['thinkingConfig']['thinkingLevel'], 'search' => isset($body['tools']), 'failures' => $failures]);

            return ['text' => $result['text'], 'model' => $model, 'web' => $result['web']];
        }
        Log::warning('Gemini tutor request failed on every model.', ['failures' => $failures]);

        throw new \RuntimeException('Gemini did not answer: '.implode('; ', $failures));
    }

    /**
     * One request to one model, normal or streamed.
     *
     * @return array{status: int, error: string, text: string, finish: string, web: list<array{title: string, url: string}>}
     */
    private function call(string $model, array $body, int $timeout, ?callable $onText): array
    {
        $request = Http::withHeaders(['x-goog-api-key' => config('learning.gemini_key')])->acceptJson()->connectTimeout(20)->timeout($timeout);
        if (! $onText) {
            $response = $request->post(sprintf(self::URL, rawurlencode($model), 'generateContent'), $body);
            $candidate = $response->json('candidates.0') ?? [];

            return ['status' => $response->status(), 'error' => (string) $response->json('error.message'), 'text' => self::text($candidate),
                'finish' => (string) ($candidate['finishReason'] ?? 'no candidate'), 'web' => self::webSources($candidate)];
        }

        $response = $request->withOptions(['stream' => true])->post(sprintf(self::URL, rawurlencode($model), 'streamGenerateContent?alt=sse'), $body);
        $stream = $response->toPsrResponse()->getBody();
        if ($response->status() !== 200) {
            $error = json_decode((string) $stream->getContents(), true);

            return ['status' => $response->status(), 'error' => (string) ($error['error']['message'] ?? $error[0]['error']['message'] ?? ''),
                'text' => '', 'finish' => 'error', 'web' => []];
        }
        $buffer = '';
        $text = '';
        $finish = 'no candidate';
        $web = [];
        while (! $stream->eof()) {
            $buffer .= $stream->read(2048);
            // Server-sent events: "data: {json}" blocks separated by a blank line.
            while (preg_match('/^(.*?)\r?\n\r?\n/s', $buffer, $m)) {
                $buffer = substr($buffer, strlen($m[0]));
                foreach (preg_split('/\r?\n/', $m[1]) as $line) {
                    if (! str_starts_with($line, 'data:')) {
                        continue;
                    }
                    $candidate = json_decode(trim(substr($line, 5)), true)['candidates'][0] ?? null;
                    if (! $candidate) {
                        continue;
                    }
                    $piece = self::text($candidate);
                    $finish = (string) ($candidate['finishReason'] ?? $finish);
                    $web = self::webSources($candidate) ?: $web;
                    if ($piece !== '') {
                        $text .= $piece;
                        $onText($text);
                    }
                }
            }
        }

        return ['status' => 200, 'error' => '', 'text' => $text, 'finish' => $finish, 'web' => $web];
    }

    /** The answer text of a candidate, without thought summaries. */
    private static function text(array $candidate): string
    {
        return collect($candidate['content']['parts'] ?? [])->reject(fn ($part) => $part['thought'] ?? false)->pluck('text')->filter()->implode('');
    }

    /** Web pages Google Search grounding used for the answer (title and link). */
    private static function webSources(?array $candidate): array
    {
        return collect($candidate['groundingMetadata']['groundingChunks'] ?? [])
            ->map(fn ($chunk) => ['title' => (string) ($chunk['web']['title'] ?? ''), 'url' => (string) ($chunk['web']['uri'] ?? '')])
            ->filter(fn ($web) => str_starts_with($web['url'], 'https://'))
            ->unique('url')->take(4)->values()->all();
    }
}
