<?php

declare(strict_types=1);

namespace App\Services\Translation;

use App\Exceptions\AiFailure;
use App\Models\TranslationSource;
use App\Services\Ai\AiSafety;

final class TranslationOutput
{
    private const TOKENS = '~https?://[^\s<>]+|\b[A-Z]+[A-Z0-9_-]*\d[A-Z0-9_-]*\b|\b[A-Z]{2,}\b|[+\-−]?\h*\pN+(?:[.,:/-]\pN+)*(?:\h*[+\-−×÷*/=^]\h*[+\-−]?\pN+(?:[.,:/-]\pN+)*)*~u';

    /**
     * @param  array<string,mixed>  $response
     * @return array<string,mixed>
     */
    public static function read(array $response): array
    {
        $message = null;
        foreach ($response['output'] as $item) {
            if (($item['type'] ?? null) === 'reasoning') {
                continue;
            }
            if ($message !== null || ($item['type'] ?? null) !== 'message' || ($item['role'] ?? null) !== 'assistant'
                || ! is_array($item['content'] ?? null) || count($item['content']) !== 1
                || ($item['content'][0]['type'] ?? null) !== 'output_text') {
                throw new AiFailure('invalid');
            }
            $message = $item['content'][0]['text'] ?? false;
        }
        $parsed = is_string($message) ? json_decode($message, true, 6) : null;
        if (! is_array($parsed) || array_is_list($parsed)) {
            throw new AiFailure('invalid');
        }

        return $parsed;
    }

    public static function restore(TranslationSource $source, string $target, string $detected, string $translation, ?ProtectedText $protected): string
    {
        $text = $source->original;
        $terms = $source->protected_terms ?? [];
        $translation = $protected?->restore($translation) ?? $translation;
        AiSafety::check($translation, true);
        if (in_array($source->kind, ['tutor', 'work'], true)) {
            AiSafety::question($translation);
        }
        $prose = preg_replace(self::TOKENS, '', str_replace($terms, '', $text)) ?? '';
        $translatedProse = preg_replace(self::TOKENS, '', str_replace($terms, '', $translation)) ?? '';
        $script = in_array($target, ['am', 'ti'], true) ? '/\p{Ethiopic}/u' : '/\p{Latin}/u';
        $unchanged = $source->language !== null && $source->language !== $target && trim($translatedProse) === trim($prose);
        if (($detected === $target && $translation !== $text)
            || (preg_match('/\pL{2,}\s+\pL{2,}/u', $prose) && ($unchanged || ! preg_match($script, $translatedProse)))) {
            throw new AiFailure('invalid');
        }
        if (mb_strlen($translation) > 4500 || self::tokens($text) !== self::tokens($translation)
            || substr_count($text, "\n") !== substr_count($translation, "\n")) {
            throw new AiFailure('unsafe');
        }
        foreach ($terms as $term) {
            if (substr_count($text, $term) !== substr_count($translation, $term)) {
                throw new AiFailure('unsafe');
            }
        }

        return $translation;
    }

    /** @return list<string> */
    private static function tokens(string $text): array
    {
        preg_match_all(self::TOKENS, $text, $matches);
        $tokens = array_map('trim', $matches[0]);
        sort($tokens);

        return $tokens;
    }
}
