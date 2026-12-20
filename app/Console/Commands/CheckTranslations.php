<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\ChallengePurpose;
use App\Support\Localization\ClientSchema;
use App\Support\Localization\Languages;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use JsonException;
use LogicException;
use PhpParser\Error;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Declare_;
use PhpParser\Node\Stmt\Return_;
use PhpParser\NodeFinder;
use PhpParser\Parser;
use PhpParser\ParserFactory;
use RuntimeException;
use SplFileInfo;

final class CheckTranslations extends Command
{
    protected $signature = 'translations:check {--write : Update the generated interface schema}';

    protected $description = 'Check translation catalogs, application references and the interface schema';

    private const SHARED_TERMS = ['BoruTutor', 'Google', 'M-PESA', 'SMS', 'QR', 'ETB'];

    public function handle(): int
    {
        $parser = (new ParserFactory)->createForHostVersion();
        try {
            $source = $this->catalog(Languages::DEFAULT, $parser);
            foreach (array_keys(Languages::SUPPORTED) as $locale) {
                $messages = $locale === Languages::DEFAULT ? $source : $this->catalog($locale, $parser);
                $this->compare($locale, $source, $messages);
                $this->line("$locale: ".count($messages).' messages');
            }

            $this->references($source, $parser);
            $this->schema();
        } catch (RuntimeException|LogicException $error) {
            $this->error($error->getMessage());

            return self::FAILURE;
        }

        $this->info('Translation catalogs and client schema are consistent.');

        return self::SUCCESS;
    }

    /** @return array<string, string> */
    private function catalog(string $locale, Parser $parser): array
    {
        $messages = [];
        foreach (Languages::GROUPS as $group) {
            $file = "$locale/$group.php";
            if (! is_file(lang_path($file))) {
                throw new RuntimeException("$file: missing namespace");
            }
            try {
                $statements = $parser->parse(File::get(lang_path($file))) ?? [];
            } catch (Error $e) {
                throw new RuntimeException("$file: invalid PHP on line ".$e->getStartLine());
            }

            if (($statements[0] ?? null) instanceof Declare_ && $statements[0]->stmts === null) {
                array_shift($statements);
            }
            $return = $statements[0] ?? null;
            if (count($statements) !== 1 || ! $return instanceof Return_ || ! $return->expr instanceof Array_) {
                throw new RuntimeException("$file: expected a returned array of literal strings");
            }
            $messages += $this->entries($return->expr, $locale, $group);
        }
        foreach (glob(lang_path("$locale/*.php")) ?: [] as $file) {
            if (! in_array(pathinfo($file, PATHINFO_FILENAME), Languages::GROUPS, true)) {
                throw new RuntimeException("$locale/".basename($file).': unexpected namespace');
            }
        }

        return $this->withVendorMessages("$locale.json", $messages);
    }

    /**
     * @param  array<string, string>  $messages
     * @return array<string, string>
     */
    private function withVendorMessages(string $json, array $messages): array
    {
        if (! is_file(lang_path($json))) {
            throw new RuntimeException("$json: missing vendor messages");
        }
        $raw = File::get(lang_path($json));
        try {
            $vendor = json_decode($raw, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new RuntimeException("$json: invalid JSON");
        }
        if (! is_array($vendor) || array_is_list($vendor)) {
            throw new RuntimeException("$json: expected a flat object");
        }
        foreach ($vendor as $key => $message) {
            if (! is_string($key) || trim($key) === '' || ! is_string($message)) {
                throw new RuntimeException("$json: expected string keys and messages");
            }
        }

        // Tokenize complete strings so escaped quotes and colons in values cannot look like keys.
        preg_match_all('~("(?:[^"\\\\]++|\\\\.)*+")(\s*:)?~', $raw, $tokens, PREG_SET_ORDER);
        foreach ($tokens as $token) {
            if (! isset($token[2])) {
                continue;
            }
            $key = json_decode($token[1], flags: JSON_THROW_ON_ERROR);
            if (isset($messages[$key])) {
                throw new RuntimeException("$json: duplicate key $key");
            }
            if (! isset($vendor[$key])) {
                throw new RuntimeException("$json: expected a flat object");
            }
            $messages[$key] = $vendor[$key];
        }

        return $messages;
    }

    /** @return array<string, string> */
    private function entries(Array_ $array, string $locale, string $path): array
    {
        $entries = [];
        $seen = [];
        foreach ($array->items as $item) {
            if (! $item->key instanceof String_ || trim($item->key->value) === '') {
                throw new RuntimeException("$locale/$path: expected a nonempty string key");
            }
            $key = $path.'.'.$item->key->value;
            if (isset($seen[$key]) || isset($entries[$key])) {
                throw new RuntimeException("$locale/$key: duplicate key");
            }
            $seen[$key] = true;
            if ($item->value instanceof String_) {
                $entries[$key] = $item->value->value;
            } elseif ($item->value instanceof Array_ && ! in_array($path, Languages::UI, true)) {
                $children = $this->entries($item->value, $locale, $key);
                foreach (array_intersect_key($children, $entries) as $duplicate => $_) {
                    throw new RuntimeException("$locale/$duplicate: duplicate key");
                }
                $entries += $children;
            } else {
                throw new RuntimeException("$locale/$key: invalid message structure");
            }
        }
        if (! $entries) {
            throw new RuntimeException("$locale/$path: empty group");
        }

        return $entries;
    }

    /**
     * @param  array<string, string>  $source
     * @param  array<string, string>  $messages
     */
    private function compare(string $locale, array $source, array $messages): void
    {
        foreach (array_diff_key($source, $messages) as $key => $_) {
            throw new RuntimeException("$locale/$key: missing translation");
        }
        foreach ($messages as $key => $message) {
            $label = "$locale/$key";
            if (! isset($source[$key])) {
                throw new RuntimeException("$label: unexpected key");
            }
            if (isset($source[$message]) && str_contains($message, '.') && ! str_contains($message, ' ')) {
                throw new RuntimeException("$label: untranslated key");
            }
            if ($locale !== Languages::DEFAULT && ! in_array($message, self::SHARED_TERMS, true)
                && mb_strtolower(trim($message)) === mb_strtolower(trim($source[$key]))) {
                throw new RuntimeException("$label: copied English message");
            }
            $parts = explode('|', $message);
            $expected = explode('|', $source[$key]);
            if (count($parts) !== count($expected) || count($parts) > 2) {
                throw new RuntimeException("$label: inconsistent plural forms");
            }
            foreach ($parts as $index => $part) {
                if (blank($part)) {
                    throw new RuntimeException("$label: empty message or plural form");
                }
                $required = $this->placeholders($expected[$index]);
                $actual = $this->placeholders($part);
                if ($actual !== $required) {
                    throw new RuntimeException("$label: expected placeholders [".implode(', ', $required).'], found ['.implode(', ', $actual).']');
                }
                if (count($parts) > 1 && ! in_array(':count', $actual, true)) {
                    throw new RuntimeException("$label: plural form missing :count");
                }
            }
        }
    }

    /** @return list<string> */
    private function placeholders(string $message): array
    {
        preg_match_all('/:\w+/', $message, $matches);
        sort($matches[0]);

        return $matches[0];
    }

    /** @param array<string, string> $source */
    private function references(array $source, Parser $parser): void
    {
        foreach (ChallengePurpose::cases() as $purpose) {
            $key = 'sms.'.$purpose->value;
            if ($this->placeholders($source[$key] ?? '') !== [':code']) {
                throw new RuntimeException("$key: expected one :code placeholder");
            }
        }

        $finder = new NodeFinder;
        $files = [
            ...File::allFiles(app_path()),
            ...File::allFiles(base_path('routes')),
            ...File::allFiles(resource_path('views')),
            new SplFileInfo(base_path('bootstrap/app.php')),
        ];
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $php = File::get($file->getPathname());
            if (str_ends_with($file->getFilename(), '.blade.php')) {
                $php = Blade::compileString($php);
            }
            $nodes = $parser->parse($php) ?? [];
            foreach ($finder->findInstanceOf($nodes, CallLike::class) as $call) {
                $position = $this->keyPosition($call);
                if ($position === null) {
                    continue;
                }
                $key = $call->getArg('key', $position)?->value;
                if ($key instanceof String_ && ! isset($source[$key->value])) {
                    throw new RuntimeException($file->getFilename().':'.$call->getStartLine().": unknown translation $key->value");
                }
            }
        }
    }

    private function keyPosition(CallLike $call): ?int
    {
        if ($call instanceof FuncCall && $call->name instanceof Name && in_array($call->name->toString(), ['__', 'trans', 'trans_choice'], true)) {
            return 0;
        }
        if ($call instanceof StaticCall && $call->class instanceof Name && $call->name instanceof Identifier) {
            return match ($call->class->getLast().'::'.$call->name) {
                'FieldMessages::variants', 'Lang::get', 'Lang::choice', 'Lang::string' => 0,
                'FieldMessages::failure', 'FieldMessages::text', 'FieldMessages::remember' => 1,
                default => null,
            };
        }

        return null;
    }

    private function schema(): void
    {
        $path = resource_path(ClientSchema::PATH);
        $expected = ClientSchema::data();
        $actual = is_file($path) ? json_decode(File::get($path), true) : null;
        if (is_array($actual) && Arr::sortRecursive($actual) === Arr::sortRecursive($expected)) {
            return;
        }
        if (! $this->option('write')) {
            throw new RuntimeException(ClientSchema::PATH.' is stale or invalid. Run php artisan translations:check --write.');
        }
        File::ensureDirectoryExists(dirname($path));
        File::replace($path, json_encode($expected, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n", 0644);
        $this->info('Updated '.ClientSchema::PATH);
    }
}
