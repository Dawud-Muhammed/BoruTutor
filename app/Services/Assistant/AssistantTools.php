<?php

declare(strict_types=1);

namespace App\Services\Assistant;

use App\Data\DisplayPreferences;
use App\Exceptions\AiFailure;
use App\Models\User;
use JsonException;
use stdClass;

final readonly class AssistantTools
{
    public function __construct(private ?User $actor, private string $locale) {}

    /** @return list<array<string,mixed>> */
    public function definitions(): array
    {
        $tools = [
            self::schema('navigation', 'Read only. Return links to pages available to this viewer.'),
            self::schema('help', 'Read only. Retrieve approved guidance on one account feature.', [
                'topic' => ['type' => 'string', 'enum' => array_keys(AssistantKnowledge::TOPICS)],
            ]),
        ];
        if ($this->actor?->can('manage', $this->actor)) {
            $tools[] = self::schema('prepare_appearance', 'Propose a theme on the signed-in member’s account for separate explicit confirmation. Never applies a change.', [
                'appearance' => ['type' => 'string', 'enum' => DisplayPreferences::APPEARANCES],
            ]);
        }

        return $tools;
    }

    /**
     * @param  array<string,mixed>  $properties
     * @return array<string,mixed>
     */
    private static function schema(string $name, string $description, array $properties = []): array
    {
        return [
            'type' => 'function', 'name' => $name, 'description' => $description, 'strict' => true,
            'parameters' => ['type' => 'object', 'additionalProperties' => false, 'properties' => (object) $properties, 'required' => array_keys($properties)],
        ];
    }

    /** @return array<string,mixed> */
    public function execute(string $name, string $arguments): array
    {
        if (strlen($arguments) > 256) {
            throw new AiFailure('invalid');
        }
        try {
            $parameters = json_decode($arguments, false, 3, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new AiFailure('invalid');
        }
        if (! $parameters instanceof stdClass) {
            throw new AiFailure('invalid');
        }

        $fields = (array) $parameters;

        return match ($name) {
            'navigation' => $fields === [] ? ['links' => $this->links()] : throw new AiFailure('invalid'),
            'help' => array_keys($fields) === ['topic'] && is_string($fields['topic']) && isset(AssistantKnowledge::TOPICS[$fields['topic']])
                ? ['guide' => AssistantKnowledge::TOPICS[$fields['topic']]] : throw new AiFailure('invalid'),
            'prepare_appearance' => $this->proposal($fields),
            default => throw new AiFailure('unsafe'),
        };
    }

    /** @param array<array-key,mixed> $fields
     * @return array{appearance:string,requires_confirmation:true}
     */
    private function proposal(array $fields): array
    {
        if (! $this->actor?->can('manage', $this->actor)) {
            throw new AiFailure('unsafe');
        }
        if (array_keys($fields) !== ['appearance'] || ! in_array($fields['appearance'], DisplayPreferences::APPEARANCES, true)) {
            throw new AiFailure('invalid');
        }

        return ['appearance' => $fields['appearance'], 'requires_confirmation' => true];
    }

    /** @return list<array{url:string,label:string}> */
    public function links(): array
    {
        $pages = $this->actor ? [
            'dashboard' => 'common.account', 'profile.edit' => 'common.profile',
            'security.edit' => 'common.security', 'appearance.edit' => 'common.appearance',
        ] : [
            'login' => 'common.signIn', 'register' => 'common.create', 'password.request' => 'access.forgot', 'legacy.create' => 'access.legacy',
        ];
        if ($this->actor && ! $this->actor->can('manage', $this->actor)) {
            throw new AiFailure('unsafe');
        }
        $links = [];
        foreach ($pages as $route => $key) {
            $links[] = ['url' => route($route, absolute: false), 'label' => __($key, [], $this->locale)];
        }

        return $links;
    }
}
