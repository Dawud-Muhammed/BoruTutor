<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Support\Localization\ClientSchema;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

final class TranslationCatalogTest extends TestCase
{
    public function test_application_catalogs_and_interface_schema_are_current(): void
    {
        $this->artisan('translations:check')->assertSuccessful();
    }

    public function test_invalid_entries_prevent_schema_writes_and_identify_the_locale_and_key(): void
    {
        $this->useTemporaryCatalog();
        $file = lang_path('ti/sms.php');
        $valid = require $file;
        $english = require lang_path('en/sms.php');
        foreach ([
            '' => 'empty message',
            'message :wrong' => 'expected placeholders [:code]',
            $english['registration'] => 'copied English message',
        ] as $value => $reason) {
            $broken = ['registration' => $value] + $valid;
            File::put($file, '<?php return '.var_export($broken, true).';');
            $this->artisan('translations:check --write')
                ->expectsOutputToContain("ti/sms.registration: $reason")
                ->assertFailed();
        }

        File::put($file, '<?php return [');
        $this->artisan('translations:check')->expectsOutputToContain('ti/sms.php: invalid PHP')->assertFailed();

        File::delete($file);
        $this->artisan('translations:check')->expectsOutputToContain('ti/sms.php: missing namespace')->assertFailed();
        $this->assertFileDoesNotExist(resource_path(ClientSchema::PATH));
    }

    public function test_duplicate_keys_are_detected_before_php_or_json_can_discard_them(): void
    {
        $this->useTemporaryCatalog();
        $file = lang_path('aa/validation.php');
        $valid = File::get($file);
        File::put($file, <<<'PHP'
            <?php return ['attributes' => ['name' => 'first', "name" => 'last']];
            PHP);
        $this->artisan('translations:check')->expectsOutputToContain('aa/validation.attributes.name: duplicate key')->assertFailed();

        File::put($file, $valid);
        File::put(lang_path('aa.json'), '{"test":"first","te\u0073t":"last"}');
        $this->artisan('translations:check')->expectsOutputToContain('aa.json: duplicate key test')->assertFailed();
        File::put(lang_path('aa.json'), '{');
        $this->artisan('translations:check')->expectsOutputToContain('aa.json: invalid JSON')->assertFailed();
    }

    public function test_missing_extra_and_malformed_plural_messages_fail_the_check(): void
    {
        $this->useTemporaryCatalog();
        $file = lang_path('om/account.php');
        $valid = require $file;
        $messages = $valid;
        $messages['keyCount'] = ':count';
        File::put($file, '<?php return '.var_export($messages, true).';');
        $this->artisan('translations:check')->expectsOutputToContain('om/account.keyCount: inconsistent plural forms')->assertFailed();

        unset($messages['keyCount']);
        File::put($file, '<?php return '.var_export($messages, true).';');
        $this->artisan('translations:check')->expectsOutputToContain('om/account.keyCount: missing translation')->assertFailed();

        File::put($file, '<?php return '.var_export($valid, true).';');
        $vendor = File::json(lang_path('am.json'));
        $vendor['Extra message'] = 'extra';
        File::put(lang_path('am.json'), json_encode($vendor, JSON_THROW_ON_ERROR));
        $this->artisan('translations:check')->expectsOutputToContain('am/Extra message: unexpected key')->assertFailed();
    }

    public function test_unknown_php_references_fail_even_if_all_locales_match(): void
    {
        $this->useTemporaryCatalog();
        foreach ([
            "__('auth.unknown')",
            "trans('auth.unknown')",
            "FieldMessages::failure('mobile', 'auth.unknown')",
            "FieldMessages::text('mobile', 'auth.unknown')",
            "FieldMessages::variants('auth.unknown')",
        ] as $call) {
            File::put(app_path('Example.php'), "<?php $call;");
            $this->artisan('translations:check')->expectsOutputToContain('Example.php:1: unknown translation auth.unknown')->assertFailed();
        }
        File::delete(app_path('Example.php'));
        File::put(resource_path('views/error.blade.php'), "{{ __('errors.unknown') }}");
        $this->artisan('translations:check')->expectsOutputToContain('unknown translation errors.unknown')->assertFailed();
    }

    public function test_only_write_mode_repairs_a_stale_schema_and_formatting_does_not_matter(): void
    {
        $this->useTemporaryCatalog();
        $path = resource_path(ClientSchema::PATH);
        File::ensureDirectoryExists(dirname($path));
        File::put($path, '{}');

        $this->artisan('translations:check')->expectsOutputToContain('translations:check --write')->assertFailed();
        $this->assertSame('{}', File::get($path));
        $this->artisan('translations:check --write')->assertSuccessful();

        $schema = File::json($path);
        $this->assertSame(['count' => 0], $schema['keys']['keyCount']);
        $this->assertSame('Qafar af', $schema['languages']['aa']['native']);
        $compact = json_encode(array_reverse($schema), JSON_THROW_ON_ERROR);
        File::put($path, $compact);
        $this->artisan('translations:check')->assertSuccessful();
        $this->assertSame($compact, File::get($path));
    }

    private function useTemporaryCatalog(): void
    {
        Artisan::all();
        $project = base_path();
        $temporary = sys_get_temp_dir().'/borututor-translations-'.bin2hex(random_bytes(12));
        File::makeDirectory($temporary, 0700);
        $this->beforeApplicationDestroyed(function () use ($project, $temporary): void {
            $this->app->setBasePath($project);
            File::deleteDirectory($temporary);
        });
        File::copyDirectory(lang_path(), "$temporary/lang");
        foreach (['app', 'routes', 'bootstrap'] as $directory) {
            File::makeDirectory("$temporary/$directory");
        }
        File::ensureDirectoryExists("$temporary/resources/views");
        File::put("$temporary/bootstrap/app.php", '<?php');
        $this->app->setBasePath($temporary);
    }
}
