<?php

declare(strict_types=1);

namespace App\Services\Translation;

use App\Exceptions\AiFailure;
use App\Models\TranslationSource;
use App\Queries\PublicTutor;
use App\Queries\ReferenceData;
use App\Services\Ai\AiAccess;
use App\Services\Ai\AiSafety;
use App\Support\Localization\Languages;
use Illuminate\Support\Str;

final readonly class TutorPassage
{
    public const FIELDS = ['bio' => 'biography', 'headline' => 'headline'];

    public string $reference;

    public string $original;

    /** @var list<string> */
    public array $terms;

    /** @param array<string,mixed> $profile */
    public function __construct(array $profile, public string $field)
    {
        abort_unless(isset(self::FIELDS[$field]), 422);
        $this->reference = $profile['publicId'].':'.$profile['version'].':'.app(AiAccess::class)->mode();
        $this->original = $profile[self::FIELDS[$field]];
        AiSafety::question($this->original);
        if (mb_strlen($this->original) > 1800) {
            throw new AiFailure('invalid');
        }

        // Protect only terms already present in this passage. Never append a profile to the prompt.
        $names = [$profile['display_name'], 'BoruTutor', 'Bahir Dar', 'Addis Ababa', ...array_merge(...array_values(ReferenceData::VALUES))];
        foreach ($profile['qualifications'] as $item) {
            $names[] = $item['title'];
            $names[] = $item['institution'];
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
        return ['kind' => 'tutor', 'reference' => $this->reference, 'field' => $this->field];
    }

    /** Jobs recheck the same public projection before and after the provider call. */
    public static function current(TranslationSource $source): bool
    {
        $id = Str::before($source->reference, ':');
        if (! Str::isUuid($id) || ! isset(self::FIELDS[$source->field])
            || ! in_array(app(AiAccess::class)->mode(), ['demo', 'test', 'developer'], true)
            || ! $source->public || ! $source->published || ! $source->allow_external) {
            return false;
        }
        $profile = app(PublicTutor::class)->published($id);
        if (! $profile) {
            return false;
        }
        try {
            $current = new self($profile, $source->field);
        } catch (AiFailure) {
            return false;
        }

        return $source->reference === $current->reference && $current->original === $source->original && $source->protected_terms === $current->terms;
    }
}
