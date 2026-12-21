<?php

declare(strict_types=1);

namespace App\Services\Translation;

use App\Enums\AccountCategory;
use App\Models\TranslationSource;
use App\Models\User;
use App\Queries\PublishedContent;
use App\Services\Ai\AiAccess;
use Illuminate\Support\Str;

final readonly class PublishedPassage
{
    public const FIELDS = ['description', 'about', 'help'];

    public string $original;

    public int $edition;

    private string $reference;

    /** @var list<string> */
    private array $terms;

    public function __construct(private User $owner, private string $field)
    {
        abort_unless(in_array($field, self::FIELDS, true), 422);
        $page = app(PublishedContent::class)->forLocale('en');
        $this->edition = $page['revision'];
        $text = $page['fields'][$field];
        $this->original = $text;
        $terms = ['BoruTutor', $page['fields']['name'], 'Bahir Dar', 'Addis Ababa'];
        preg_match_all('~https?://\S+|\b\d+(?:[.,]\d+)?\s*ETB\b|\b(?=[\d\pL]*\d)[\d\pL]+(?:\s*[+\-−×÷*/=^]\s*[\d\pL]+)+\b~u', $text, $matches);
        $this->terms = array_values(array_unique([
            ...array_filter($terms, static fn (string $name): bool => $name !== '' && str_contains($text, $name)),
            ...$matches[0],
        ]));

        // A different field's publication must not incur another charge. The
        // source UUID identifies this exact passage across page editions.
        $this->reference = hash('sha256', json_encode([app(AiAccess::class)->mode(), $owner->id, $text, $this->terms], JSON_THROW_ON_ERROR));
    }

    public function source(bool $create): ?TranslationSource
    {
        $identity = ['kind' => 'site', 'reference' => $this->reference, 'field' => $this->field];
        $existing = TranslationSource::query()->where($identity)->first();
        if ($existing || ! $create) {
            return $existing;
        }

        return TranslationSource::forceCreate($identity + [
            'original' => $this->original, 'owner_id' => $this->owner->id,
            'language' => 'en', 'protected_terms' => $this->terms, 'revision' => (string) Str::uuid(),
            'public' => true, 'published' => true, 'allow_external' => true,
        ]);
    }

    /** Recheck publication and authority on both sides of a queued provider request. */
    public static function current(TranslationSource $source): bool
    {
        if (! in_array(app(AiAccess::class)->mode(), ['demo', 'test', 'developer'], true)
            || ! in_array($source->field, self::FIELDS, true) || $source->language !== 'en'
            || ! $source->published || ! $source->public || ! $source->allow_external) {
            return false;
        }
        $owner = User::find($source->owner_id);
        if ($owner?->category !== AccountCategory::Owner || ! $owner->privilegedReady()) {
            return false;
        }
        $current = new self($owner, $source->field);

        return $current->edition > 0 && $current->reference === $source->reference
            && $current->original === $source->original && $current->terms === $source->protected_terms;
    }
}
