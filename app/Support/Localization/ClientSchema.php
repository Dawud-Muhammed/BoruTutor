<?php

declare(strict_types=1);

namespace App\Support\Localization;

use App\Concerns\PasswordPolicy;
use LogicException;

final class ClientSchema
{
    public const PATH = 'js/lib/localization.json';

    /** @return array<string, mixed> */
    public static function data(): array
    {
        $keys = [];
        foreach (Languages::UI as $group) {
            foreach (require lang_path(Languages::DEFAULT.'/'.$group.'.php') as $key => $message) {
                if (in_array($key, Languages::SERVER_GUIDES, true)) {
                    continue;
                }
                if (array_key_exists($key, $keys)) {
                    throw new LogicException("Duplicate interface key $group.$key");
                }
                preg_match_all('/:(\w+)/', $message, $names);
                $parameters = [];
                foreach ($names[1] as $name) {
                    $parameters[$name] = in_array($name, ['min', 'count'], true) ? 0 : '';
                }
                $keys[$key] = $parameters ?: null;
            }
        }

        return [
            'languages' => Languages::SUPPORTED,
            'fallback' => Languages::DEFAULT,
            'timeZone' => Languages::ZONE,
            'minimum' => PasswordPolicy::MINIMUM,
            'byteLimit' => PasswordPolicy::BYTE_LIMIT,
            'keys' => $keys,
        ];
    }
}
