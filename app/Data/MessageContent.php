<?php

declare(strict_types=1);

namespace App\Data;

use Illuminate\Support\Str;

final class MessageContent
{
    public const CHARACTERS = 4000;

    public const BYTES = 16000;

    public const FILES = 3;

    /** @param array<array-key,mixed> $attachments */
    public static function validate(string $operation, string $body, array $attachments): string
    {
        abort_unless(Str::isUuid($operation) && array_is_list($attachments) && count($attachments) <= self::FILES, 422);
        foreach ($attachments as $file) {
            abort_unless(is_string($file) && Str::isUuid($file) && strtolower($file) === $file, 422);
        }
        abort_unless(count(array_unique($attachments)) === count($attachments), 422);
        abort_if(strlen($body) > self::BYTES || ! mb_check_encoding($body, 'UTF-8') || mb_strlen($body) > self::CHARACTERS, 422);
        $body = str_replace(["\r\n", "\r"], "\n", $body);
        abort_if(preg_match('/[\x00-\x08\x0b-\x1f\x7f-\x9f\x{202a}-\x{202e}\x{2066}-\x{2069}]/u', $body) === 1, 422);
        if (! preg_match('/[^\p{Z}\p{C}\p{M}]/u', $body)) {
            abort_unless($attachments !== [], 422);

            return '';
        }

        return $body;
    }
}
