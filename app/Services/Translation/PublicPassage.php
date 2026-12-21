<?php

declare(strict_types=1);

namespace App\Services\Translation;

use App\Exceptions\AiFailure;
use App\Models\TranslationSource;
use App\Queries\PublicTutor;
use App\Queries\ReferenceData;
use App\Queries\Work\FindWork;
use App\Services\Ai\AiAccess;
use App\Services\Ai\AiSafety;
use App\Support\Localization\Languages;
use Illuminate\Support\Str;

final readonly class PublicPassage
{
    public const FIELDS = ['tutor' => ['bio' => 'biography', 'headline' => 'headline'], 'work' => ['brief' => 'brief']];

    public string $reference;

    public string $original;

    /** @var list<string> */
    public array $terms;

    /** @param array<string,mixed> $item */
    public function __construct(array $item, public string $kind, public string $field)
    {
        abort_unless(isset(self::FIELDS[$kind][$field]), 422);
        $this->reference = $item['publicId'].':'.$item['version'].':'.app(AiAccess::class)->mode();
        $this->original = $item[self::FIELDS[$kind][$field]];
        AiSafety::question($this->original);
        if (mb_strlen($this->original) > 1800) {
            throw new AiFailure('invalid');
        }

        // Protect only terms already present in this passage. Never append a profile to the prompt.
        $names = [$item['display_name'] ?? null, 'BoruTutor', 'Bahir Dar', 'Addis Ababa', ...array_merge(...array_values(ReferenceData::VALUES))];
        foreach ($item['qualifications'] ?? [] as $qualification) {
            $names[] = $qualification['title'];
            $names[] = $qualification['institution'];
        }
        foreach (array_keys(Languages::SUPPORTED) as $locale) {
            $labels = Languages::group('support', $locale);
            foreach (ReferenceData::VALUES['subject'] as $code) {
                $names[] = $labels[$code];
            }
        }
        preg_match_all('~\b(?:ETB\h*)?\pN+(?:[.,:/-]\pN+)*(?:\h*ETB)?(?:\h*(?:per|/)\h*(?:hour|session|week|month))?'
            .'|\b\p{Lu}\p{Ll}+(?:\h+\p{Lu}\p{Ll}+){1,4}\b'
            .'|\b[A-Z]{2,}[A-Z0-9_-]*\b|\bC(?:\+\+|#)|\b[A-Z]\w+\.js\b|\.NET\b~u', $this->original, $matches);
        $this->terms = array_values(array_unique([
            ...array_filter($names, fn ($term): bool => is_string($term) && $term !== '' && str_contains($this->original, $term)),
            ...$matches[0],
        ]));
    }

    /** @return array{kind:string,reference:string,field:string} */
    public function identity(): array
    {
        return ['kind' => $this->kind, 'reference' => $this->reference, 'field' => $this->field];
    }

    /** Jobs recheck the same public projection before and after the provider call. */
    public static function current(TranslationSource $source): bool
    {
        $id = Str::before($source->reference, ':');
        if (! Str::isUuid($id) || ! isset(self::FIELDS[$source->kind][$source->field])
            || ! in_array(app(AiAccess::class)->mode(), ['demo', 'test', 'developer'], true)
            || ! $source->public || ! $source->published || ! $source->allow_external) {
            return false;
        }
        $item = $source->kind === 'work' ? app(FindWork::class)->detail($id) : app(PublicTutor::class)->published($id);
        if (! $item) {
            return false;
        }
        try {
            $current = new self($item, $source->kind, $source->field);
        } catch (AiFailure) {
            return false;
        }

        return $source->reference === $current->reference && $current->original === $source->original && $source->protected_terms === $current->terms;
    }
}
