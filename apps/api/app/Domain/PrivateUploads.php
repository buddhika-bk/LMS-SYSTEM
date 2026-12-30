<?php

namespace App\Domain;

use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class PrivateUploads
{
    public static function disk(): FilesystemAdapter
    {
        return Storage::disk(config('learning.upload_disk'));
    }

    public static function inspect(UploadedFile $file, string $kind): void
    {
        $path = $file->getRealPath();
        $header = file_get_contents($path, false, null, 0, 8);
        $valid = match ($kind) {
            'pdf' => str_starts_with($header, '%PDF-'),
            'photo' => self::photo($path, $header),
            // MP4 (an "ftyp" box first) or WebM (EBML header).
            'video' => substr($header, 4, 4) === 'ftyp' || str_starts_with($header, "\x1A\x45\xDF\xA3"),
            'text' => self::plainText($path),
        };
        if (! $valid) {
            throw ValidationException::withMessages(['file' => ['Unsupported or invalid file content.']]);
        }

        $scanner = config('learning.scanner');
        if (! $scanner) {
            abort_if(app()->isProduction(), 503, 'Upload scanning is temporarily unavailable.');

            return;
        }
        try {
            $result = Process::timeout(20)->run([$scanner, '--no-summary', $path]);
        } catch (ProcessTimedOutException) {
            abort(503, 'Upload scanning is temporarily unavailable.');
        }
        abort_if($result->exitCode() > 1, 503, 'Upload scanning is temporarily unavailable.');
        if (! $result->successful()) {
            throw ValidationException::withMessages(['file' => ['The file did not pass safety screening.']]);
        }
    }

    private static function photo(string $path, string $header): bool
    {
        $signature = str_starts_with($header, "\xFF\xD8\xFF") || $header === "\x89PNG\r\n\x1A\n";
        $size = $signature ? @getimagesize($path) : false;

        return $size !== false && $size[0] > 0 && $size[1] > 0 && max($size[0], $size[1]) <= 6000
            && $size[0] * $size[1] <= 18_000_000;
    }

    private static function plainText(string $path): bool
    {
        $text = file_get_contents($path);

        return $text !== false && mb_check_encoding($text, 'UTF-8') && ! str_contains($text, "\x00");
    }
}
