<?php

declare(strict_types=1);

namespace App\Services\Translation;

use App\Exceptions\AiFailure;
use App\Models\TranslationSource;
use App\Queries\PublishedContent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class FixtureTranslations
{
    public const LIVE_REFERENCE = 'math-14';

    private const LIVE_TEXT = 'I have taught Grade 9 and Grade 10 mathematics in Bahir Dar for 5 years. An individual lesson costs 350 ETB per hour. We practise equations such as 2x + 3 = 9.';

    private const LIVE_TERMS = ['Bahir Dar', '350 ETB', '2x + 3 = 9'];

    private const SAMPLES = [
        'A' => ['bio', 'en', [
            'en' => 'Hana teaches mathematics. A lesson costs 250 ETB.',
            'am' => 'Hana ሒሳብ ታስተምራለች። የአንድ ትምህርት ክፍያ 250 ETB ነው።',
            'om' => 'Hana herrega barsiisti. Kaffaltiin barnoota tokkoo 250 ETB dha.',
            'ti' => 'Hana ሒሳብ ትምህር። ክፍሊት ሓደ ትምህርቲ 250 ETB እዩ።',
            'so' => 'Hana waxay dhigtaa xisaabta. Halkii cashar waa 250 ETB.',
            'aa' => 'Hana cisab barsissa. Inki darsih gati 250 ETB kinni.',
        ]],
        'B' => ['request', 'am', [
            'en' => 'I need help with fractions.',
            'am' => 'ክፍልፋዮችን ለመረዳት እርዳታ እፈልጋለሁ።',
            'om' => 'Hiruuwwan lakkoofsaa hubachuuf gargaarsa nan barbaada.',
            'ti' => 'ክፋላት ቁፅሪ ንምርዳእ ሓገዝ የድልየኒ።',
            'so' => 'Waxaan u baahanahay caawimo si aan u fahmo jajabyada.',
            'aa' => 'Loowoh exxexxa afhamuh cato faxa.',
        ]],
        'C' => ['description', 'om', [
            'en' => 'We practise reading together.',
            'am' => 'አብረን ማንበብ እንለማመዳለን።',
            'om' => 'Waliin dubbisuu shaakalla.',
            'ti' => 'ብሓባር ምንባብ ንለማመድ።',
            'so' => 'Waxaan wada barannaa akhriska.',
            'aa' => 'Inkih yakkeemih akri baritna.',
        ]],
        'D' => ['description', 'so', [
            'en' => 'This lesson has 3 examples.',
            'am' => 'ይህ ትምህርት 3 ምሳሌዎች አሉት።',
            'om' => 'Barnoonni kun fakkeenyota 3 qaba.',
            'ti' => 'እዚ ትምህርቲ 3 ኣብነታት ኣለዉዎ።',
            'so' => 'Casharkan wuxuu leeyahay 3 tusaale.',
            'aa' => 'A darsi 3 misaala le.',
        ]],
    ];

    /** @return array<string,TranslationSource> */
    public static function seed(): array
    {
        abort_unless(app()->environment('local', 'testing') && config('ai.demo') === true, 404);

        return DB::transaction(static function () {
            DB::select("SELECT pg_advisory_xact_lock(hashtext('borututor.translation.demo'))");
            $existing = TranslationSource::query()->where('kind', 'demo')
                ->whereIn('reference', array_keys(self::SAMPLES))->get()->keyBy('reference');
            $items = [];
            foreach (array_keys(self::SAMPLES) as $key) {
                $items[$key] = $existing->get($key) ?? self::create($key);
            }

            return $items;
        });
    }

    public static function seedLive(): TranslationSource
    {
        abort_unless(app()->runningInConsole() && app()->environment('local', 'testing')
            && config('ai.demo') === true && config('ai.fake') === false, 404);

        return DB::transaction(static function () {
            DB::select("SELECT pg_advisory_xact_lock(hashtext('borututor.translation.demo'))");
            $source = TranslationSource::query()->where('kind', 'live_sample')
                ->where('reference', self::LIVE_REFERENCE)->where('field', 'bio')->first();
            if ($source) {
                if (! self::matchesLiveSample($source)) {
                    throw new AiFailure('unsafe');
                }

                return $source;
            }

            return self::store('live_sample', self::LIVE_REFERENCE, 'bio', 'en', self::LIVE_TEXT, self::LIVE_TERMS);
        });
    }

    public static function matchesLiveSample(TranslationSource $source): bool
    {
        return $source->kind === 'live_sample' && $source->reference === self::LIVE_REFERENCE
            && $source->field === 'bio' && $source->language === 'en'
            && $source->owner_id === null && $source->published && $source->public && $source->allow_external
            && $source->original === self::LIVE_TEXT && $source->protected_terms === self::LIVE_TERMS;
    }

    private static function create(string $key): TranslationSource
    {
        [$field,$language,$variants] = self::SAMPLES[$key];

        return self::store('demo', $key, $field, $language, $variants[$language], $key === 'A' ? ['Hana'] : []);
    }

    /** @param list<string> $terms */
    private static function store(string $kind, string $reference, string $field, string $language, string $text, array $terms): TranslationSource
    {
        $source = new TranslationSource;
        $source->kind = $kind;
        $source->revision = (string) Str::uuid();
        $source->reference = $reference;
        $source->field = $field;
        $source->original = $text;
        $source->language = $language;
        $source->protected_terms = $terms;
        $source->public = $source->published = $source->allow_external = true;
        $source->save();

        return $source;
    }

    /**
     * @param  array<string,mixed>  $payload
     * @return array<string,mixed>
     */
    public static function respond(array $payload): array
    {
        $input = json_decode($payload['input'], true, flags: JSON_THROW_ON_ERROR);
        if (($payload['text']['format']['name'] ?? null) === 'draft_translations') {
            return self::drafts($input);
        }
        $samples = self::SAMPLES;
        $samples[] = ['brief', 'en', [
            'en' => 'Please help with quadratic equations.',
            'am' => 'እባክዎ በካሬ እኩልታዎች ላይ ይርዱኝ።',
            'om' => 'Maaloo walqixxaattoo iskuweerii irratti na gargaaraa.',
            'ti' => 'በጃኹም ኣብ ትርብዒታዊ ማዕርነታት ሓግዙኒ።',
            'so' => 'Fadlan iga caawi isleegyada darajada labaad.',
            'aa' => 'Nammahaytô caddoh qixxitteh yanin esserooral yoo cata.',
        ]];
        if ($input['source'] === null && str_starts_with($input['text'], '[[T0]] teaches mathematics')) {
            foreach (self::SAMPLES['A'][2] as $locale => $translation) {
                $samples['A'][2][$locale] = str_replace(['Hana', '250 ETB'], ['[[T0]]', '[[T1]]'], $translation);
            }
        }
        $english = PublishedContent::initial('en');
        foreach (PublishedPassage::FIELDS as $field) {
            if ($input['text'] === $english[$field]) {
                $samples[] = [$field, 'en', [$input['target'] => PublishedContent::initial($input['target'])[$field], 'en' => $english[$field]]];
            }
        }
        foreach ($samples as [, $language, $variants]) {
            if ($input['text'] === $variants[$language] && isset($variants[$input['target']])) {
                $output = json_encode(['source' => $language, 'target' => $input['target'], 'translation' => $variants[$input['target']]], JSON_THROW_ON_ERROR);

                return [
                    'output' => [['type' => 'message', 'role' => 'assistant', 'content' => [['type' => 'output_text', 'text' => $output]]]],
                    'usage' => ['input_tokens' => 100, 'output_tokens' => 50],
                ];
            }
        }
        throw new AiFailure('unavailable');
    }

    /**
     * Simulated examples deliberately cover known copy only. An unscripted
     * field gets an empty result to exercise manual editing and failure UI.
     *
     * @param  array<string,mixed>  $input
     * @return array<string,mixed>
     */
    private static function drafts(array $input): array
    {
        $examples = [
            'Discover the right tutor.' => [
                'am' => 'ተስማሚ አስጠኚ ያግኙ።', 'om' => 'Barsiisaa siif malu argadhu.',
                'ti' => 'ዝሰማማዕ ኣጽናዒ ርኸቡ።', 'so' => 'Hel macallinka kugu habboon.', 'aa' => 'Koh meqe barseyna gey.',
            ],
            'Learn with confidence.' => [
                'am' => 'በራስ መተማመን ይማሩ።', 'om' => 'Ofitti amanamummaadhaan baradhu.',
                'ti' => 'ብምትእምማን ተመሃሩ።', 'so' => 'Si kalsooni leh wax u baro.', 'aa' => 'Amanat barit.',
            ],
            'Meet your next tutor.' => [
                'am' => 'ከሚቀጥለው አስጠኚዎ ጋር ይተዋወቁ።', 'om' => 'Barsiisaa kee itti aanu waliin wal bari.',
                'ti' => 'ምስ ቀጻሊ ኣጽናዒኹም ተላለዩ።', 'so' => 'La kulan macallinkaaga xiga.', 'aa' => 'Ku ciggiila barseyna bar.',
            ],
        ];
        $target = $input['target'];
        $english = PublishedContent::initial('en');
        $localized = PublishedContent::initial($target);
        $rows = [];
        foreach ($input['fields'] as $row) {
            $field = $row['field'];
            $text = $examples[$row['text']][$target] ?? ($row['text'] === ($english[$field] ?? null) ? $localized[$field] : '');
            $rows[] = compact('field', 'text');
        }
        $output = json_encode(['source' => 'en', 'target' => $target, 'translations' => array_reverse($rows)], JSON_THROW_ON_ERROR);

        return [
            'output' => [['type' => 'message', 'role' => 'assistant', 'content' => [['type' => 'output_text', 'text' => $output]]]],
            'usage' => ['input_tokens' => 100, 'output_tokens' => 50],
        ];
    }
}
