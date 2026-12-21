<?php

declare(strict_types=1);

namespace App\Support\Content;

use App\Support\Localization\FieldMessages;

final class SiteFields
{
    public const OPTIONAL = ['email', 'phone', 'logoAlt', 'heroAlt'];

    private const TOPICS = ['Account', 'Eligibility', 'Online', 'InPerson', 'Guardian', 'Languages', 'Access', 'Photo', 'Calendar', 'Availability'];

    /** @return array<string,array<string,int>> */
    public static function sections(): array
    {
        $faq = [];
        foreach (self::TOPICS as $topic) {
            $faq["faq{$topic}Q"] = 180;
            $faq["faq{$topic}A"] = 600;
        }

        return [
            'home' => ['name' => 45, 'eyebrow' => 60, 'headline' => 90, 'emphasis' => 90, 'description' => 300,
                'searchLabel' => 60, 'signupLabel' => 80, 'logoAlt' => 140, 'heroAlt' => 200],
            'services' => [
                'findTutor' => 60, 'findWork' => 60, 'courses' => 60, 'volunteer' => 60,
                'online' => 800, 'inPerson' => 800, 'inclusion' => 800,
                'workBody' => 800, 'coursesBody' => 800, 'volunteerBody' => 800,
            ],
            'steps' => ['howAccount' => 800, 'howChoose' => 800, 'howAgree' => 800, 'howComplete' => 800],
            'faq' => $faq,
            'identity' => ['about' => 800, 'help' => 800, 'footer' => 300, 'email' => 254, 'phone' => 16],
        ];
    }

    /** @return array<string,int> */
    public static function translatable(): array
    {
        return array_diff_key(array_merge(...array_values(self::sections())), array_flip(['name', 'phone', 'email']));
    }

    /**
     * A draft may have blank required fields. Every saved revision has exactly
     * the same field identifiers, regardless of language or completeness.
     *
     * @param  array<array-key,mixed>  $fields
     * @return array<string,string>
     */
    public static function validate(array $fields, bool $complete): array
    {
        $limits = array_merge(...array_values(self::sections()));
        if (array_diff_key($fields, $limits) || array_diff_key($limits, $fields)) {
            throw FieldMessages::failure('form', 'publishing.contentInvalid');
        }
        $values = [];
        foreach ($limits as $key => $limit) {
            // Laravel converts cleared inputs to null.
            $value = $fields[$key] ?? '';
            if (! is_string($value) || ! mb_check_encoding($value, 'UTF-8')) {
                throw FieldMessages::failure($key, 'publishing.contentInvalid');
            }
            $value = mb_trim($value);
            if ($complete && $value === '' && ! in_array($key, self::OPTIONAL, true)) {
                throw FieldMessages::failure('form', 'publishing.contentIncomplete');
            }
            if (mb_strlen($value) > $limit || ! self::plainText($value)) {
                throw FieldMessages::failure($key, 'publishing.contentInvalid');
            }
            if ($key === 'email' && $value !== '' &&
                (! filter_var($value, FILTER_VALIDATE_EMAIL) || ! preg_match('/^[a-z0-9._+-]+@[a-z0-9.-]+$/iD', $value))) {
                throw FieldMessages::failure($key, 'publishing.contentEmail');
            }
            if ($key === 'phone' && $value !== '' && ! preg_match('/^\+[1-9][0-9]{7,14}$/D', $value)) {
                throw FieldMessages::failure($key, 'publishing.contentPhone');
            }
            $values[$key] = $value;
        }

        return $values;
    }

    public static function plainText(string $value): bool
    {
        // Editable prose is never a URL, HTML fragment or active template.
        return preg_match('~[<>\p{Cc}\p{Cf}\p{Zl}\p{Zp}]|\{\{|\}\}|\b(?:javascript|vbscript|data|file|mailto|tel|https?)\s*:|//|www\.|&(?:lt|gt|#)~iu', $value) === 0;
    }
}
