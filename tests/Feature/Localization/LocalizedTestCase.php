<?php

declare(strict_types=1);

namespace Tests\Feature\Localization;

use App\Support\Localization\Languages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Lang;
use Tests\TestCase;

abstract class LocalizedTestCase extends TestCase
{
    use RefreshDatabase;

    /** @return iterable<string, array{string}> */
    public static function languages(): iterable
    {
        foreach (array_keys(Languages::SUPPORTED) as $locale) {
            yield $locale => [$locale];
        }
    }

    protected function otherLanguage(string $locale): string
    {
        return $locale === 'en' ? 'am' : 'en';
    }

    /** @param array<string, string|int> $replace */
    protected function line(string $locale, string $key, array $replace = []): string
    {
        $this->assertTrue(Lang::hasForLocale($key, $locale), "Missing $locale translation for $key");
        if ($locale !== 'en') {
            $this->assertNotSame(__($key, [], 'en'), __($key, [], $locale), "$key is still in English for $locale");
        }

        return Lang::string($key, $replace, $locale, false);
    }
}
