<?php

declare(strict_types=1);

namespace App\Services\Translation;

use App\Exceptions\AiFailure;
use App\Models\ContentTranslation;
use App\Models\PublicContentRevision;
use App\Models\TranslationSource;
use App\Models\User;
use App\Services\Ai\AiAccess;
use App\Services\Ai\AiGateway;
use App\Services\Ai\AiSafety;
use App\Support\Content\SiteFields;

final readonly class DraftPassage
{
    // Group a formula, amount or identifier into a single placeholder so that
    // e.g. the price cannot be reassigned to a different currency.
    private const PROTECTED = <<<'REGEX'
        ~\$?\{[\w.-]+\}|(?<!\w):[A-Za-z_]\w*|%(?:\d+\$)?[sdf]|\b[A-Za-z]+(?:[._][\w-]+)+\b
        |\b[A-Za-z]+[A-Za-z0-9_-]*\d+[A-Za-z0-9_-]*\b|\b(?:ETB|USD|Birr)\h*\d+(?:[,.]\d+)*
        |\b\d+(?:[,.]\d+)*\h*(?:ETB\b|USD\b|birr\b|%|ብር)
        |\b(?:\d+\pL?|[A-Za-z])(?:\h*[+\-−×÷*/=^]\h*(?:\d+\pL?|[A-Za-z]))+\b
        |\b[A-Z]{2,}\b~ux
    REGEX;

    private const DOMAIN = '~\b[\w-]+\.(?:com|org|net|et|io|edu|gov|app|co|me|info|test)\b~iu';

    public string $original;

    /** @var list<string> */
    public array $terms;

    public string $reference;

    /** @param list<string> $selected */
    public function __construct(User $owner, PublicContentRevision $english, public string $field, array $selected)
    {
        $text = $english->fields[$field] ?? '';
        if (! isset(SiteFields::translatable()[$field]) || $text === '') {
            throw new AiFailure('invalid');
        }
        AiSafety::check($text);
        if (str_contains($text, '[[') || str_contains($text, ']]') || preg_match(self::DOMAIN, $text)) {
            throw new AiFailure('private');
        }
        $candidates = ['BoruTutor', $english->fields['name'], ...$selected];
        $terms = array_filter($candidates, static fn (string $term): bool => $term !== '' && str_contains($text, $term));
        preg_match_all(self::PROTECTED, $text, $matches);
        $terms = array_values(array_unique([...$terms, ...$matches[0]]));
        sort($terms, SORT_STRING);
        $this->original = $text;
        $this->terms = $terms;
        $this->reference = self::fingerprint([$owner->id, $field, $text, $terms]);
    }

    public static function checkResult(TranslationSource $source, string $translation): void
    {
        $limit = SiteFields::translatable()[$source->field] ?? 0;
        if ($translation === '' || mb_strlen($translation) > $limit || ! SiteFields::plainText($translation)
            || preg_match(self::DOMAIN, $translation)) {
            throw new AiFailure('unsafe');
        }
        preg_match_all(self::PROTECTED, $source->original, $before);
        preg_match_all(self::PROTECTED, $translation, $after);
        sort($before[0], SORT_STRING);
        sort($after[0], SORT_STRING);
        if ($before[0] !== $after[0]) {
            throw new AiFailure('unsafe');
        }
    }

    public static function slot(User $owner, string $locale, string $field): string
    {
        return self::fingerprint([$owner->id, $locale, $field]);
    }

    public static function target(PublicContentRevision $target, string $field): string
    {
        $stamp = $target->reviews[$field] ?? null;

        // Keeping a translation is a human decision even if the text
        // stays the same. Initial stamps may be implicit on older editions.
        return self::fingerprint([
            $target->locale, $field, $target->fields[$field] ?? '',
            ! $stamp || $stamp['mode'] === 'initial' ? null : [$stamp['mode'], $stamp['actor'], $stamp['version'], $stamp['hash']],
        ]);
    }

    /** @param list<mixed> $data */
    private static function fingerprint(array $data): string
    {
        return hash_hmac('sha256', json_encode([
            app(AiAccess::class)->mode(), app(AiGateway::class)->model('translation'), ...$data,
        ], JSON_THROW_ON_ERROR), config('app.key'));
    }

    /** @param array<string,PublicContentRevision> $pages */
    public static function matches(User $owner, ContentTranslation $entry, array $pages): bool
    {
        $source = $entry->source;
        $target = $pages[$entry->target] ?? null;
        $english = $pages['en'] ?? null;
        if (! $target || ! $english || ! $source || $source->kind !== 'draft' || $source->owner_id !== $owner->id
            || $source->public || $source->published || $source->allow_external || $source->language !== 'en'
            || $entry->origin !== 'ai' || $entry->revision !== $source->revision
            || $entry->provider !== (config('ai.fake') ? 'simulation' : 'openai')
            || $entry->model !== app(AiGateway::class)->model('translation')
            || $entry->draft_slot !== self::slot($owner, $entry->target, $source->field)
            || $entry->target_fingerprint !== self::target($target, $source->field)) {
            return false;
        }
        try {
            $passage = new self($owner, $english, $source->field, $source->protected_terms ?? []);
        } catch (AiFailure) {
            return false;
        }

        return $source->reference === $passage->reference && $source->original === $passage->original;
    }
}
