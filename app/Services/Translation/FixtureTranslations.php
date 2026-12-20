<?php

declare(strict_types=1);

namespace App\Services\Translation;

use App\Exceptions\AiFailure;
use App\Models\TranslationSource;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class FixtureTranslations
{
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

    public static function createLiveSample(): TranslationSource
    {
        abort_unless(app()->runningInConsole() && app()->environment('local', 'testing') && config('ai.live_tests') === true, 404);

        return self::create('A', true);
    }

    private static function create(string $key, bool $live = false): TranslationSource
    {
        [$field,$language,$variants] = self::SAMPLES[$key];
        $source = new TranslationSource;
        $source->kind = $live ? 'live_sample' : 'demo';
        $source->revision = (string) Str::uuid();
        $source->reference = $live ? (string) Str::uuid() : $key;
        $source->field = $field;
        $source->original = $variants[$language];
        $source->language = $language;
        $source->protected_terms = $key === 'A' ? ['Hana'] : [];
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
        foreach (self::SAMPLES as [, $language, $variants]) {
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
}
