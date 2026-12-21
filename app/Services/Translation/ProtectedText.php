<?php

declare(strict_types=1);

namespace App\Services\Translation;

use App\Exceptions\AiFailure;

final readonly class ProtectedText
{
    public string $text;

    /** @var array<string,string> */
    private array $terms;

    /** @param list<string> $protected */
    public function __construct(string $original, array $protected, string $prefix = 'T')
    {
        if (str_contains($original, '[[') || str_contains($original, ']]')) {
            throw new AiFailure('invalid');
        }
        usort($protected, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));
        $parts = array_map(static fn (string $term): string => preg_quote($term, '~'), $protected);
        $parts[] = '\pN+(?:[.,:/-]\pN+)*';
        $terms = [];
        $this->text = preg_replace_callback('~'.implode('|', $parts).'~u', static function (array $match) use (&$terms, $prefix): string {
            $tag = '[['.$prefix.count($terms).']]';
            $terms[$tag] = $match[0];

            return $tag;
        }, $original) ?? throw new AiFailure('invalid');
        $this->terms = $terms;
    }

    public function restore(string $translation): string
    {
        foreach ($this->terms as $tag => $term) {
            if (substr_count($translation, $tag) !== 1) {
                throw new AiFailure('unsafe');
            }
        }
        $text = strtr($translation, $this->terms);
        if (str_contains($text, '[[') || str_contains($text, ']]')) {
            throw new AiFailure('unsafe');
        }

        return $text;
    }
}
