<?php

declare(strict_types=1);

namespace App\Services\Assistant;

use App\Enums\AccountCategory;
use App\Exceptions\AiFailure;
use App\Models\User;
use App\Policies\VerificationPolicy;
use App\Queries\PublishedContent;
use App\Services\Access\Authority;
use App\Services\Participation\Participation;
use JsonException;
use stdClass;

final readonly class AssistantTools
{
    public function __construct(private ?User $actor, private string $locale, private string $question = '') {}

    /** @return list<array<string,mixed>> */
    public function definitions(): array
    {
        $tools = [
            self::schema('navigation', 'Read only. Return links to pages available to this viewer.'),
            self::schema('help', 'Read only. Retrieve guidance or quote published information on one topic.', [
                'topic' => ['type' => 'string', 'enum' => [...array_keys(AssistantKnowledge::TOPICS), ...SiteGuidance::topics($this->actor), 'publicTutors']],
            ]),
        ];
        if ($this->actor?->can('manage', $this->actor)) {
            $tools[] = self::schema('prepare_appearance', 'For explicit change requests only. Propose one display setting. larger increases text by one step. resetPreferences resets appearance and reading settings but preserves the calendar. Only the confirmation button can save.', [
                'appearance' => ['type' => 'string', 'enum' => DisplayProposal::OPTIONS],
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
        if (! $parameters instanceof stdClass || substr_count($arguments, ':') !== count((array) $parameters)) {
            throw new AiFailure('invalid');
        }

        $fields = (array) $parameters;

        return match ($name) {
            'navigation' => $fields === [] ? ['links' => $this->links()] : throw new AiFailure('invalid'),
            'help' => array_keys($fields) === ['topic'] && is_string($fields['topic'])
                ? $this->guide($fields['topic']) : throw new AiFailure('invalid'),
            'prepare_appearance' => $this->proposal($fields),
            default => throw new AiFailure('unsafe'),
        };
    }

    /** @return array{topic:string,guide:string,locale:string,links:list<array{url:string,label:string}>} */
    public function discovery(string $topic): array
    {
        return app(DiscoveryGuidance::class)->answer($this->actor, $topic, $this->question, $this->locale);
    }

    /** @return array{topic:string,guide:string,locale?:string} */
    private function guide(string $topic): array
    {
        if ($topic === 'publicTutors') {
            return $this->discovery('publicTutors');
        }
        if (isset(AssistantKnowledge::TOPICS[$topic])) {
            return ['topic' => $topic, 'guide' => AssistantKnowledge::guide($this->actor, $topic, $this->locale)];
        }

        return SiteGuidance::resolve($this->actor, $topic, $this->locale);
    }

    /** @param array<array-key,mixed> $fields
     * @return array{appearance:?string,requires_confirmation:bool}
     */
    private function proposal(array $fields): array
    {
        if (! $this->actor?->can('manage', $this->actor)) {
            throw new AiFailure('unsafe');
        }
        if (array_keys($fields) !== ['appearance'] || ! in_array($fields['appearance'], DisplayProposal::OPTIONS, true)) {
            throw new AiFailure('invalid');
        }

        $target = DisplayProposal::resolve($this->actor, $fields['appearance']);

        return ['appearance' => $target, 'requires_confirmation' => $target !== null];
    }

    /** @return list<array{url:string,label:string}> */
    public function participationLinks(): array
    {
        if (! $this->actor || ! Participation::member($this->actor) || ! $this->actor->can('manage', $this->actor)) {
            return [];
        }
        $links = [];
        foreach (ParticipationGuidance::PAGES as $route => $key) {
            $links[] = ['url' => route($route, absolute: false), 'label' => __($key, [], $this->locale)];
        }

        return $links;
    }

    /** @return list<array{url:string,label:string,locale?:string}> */
    public function links(): array
    {
        $pages = $this->actor ? [
            'dashboard' => 'common.account', 'profile.edit' => 'common.profile',
            'security.edit' => 'common.security', 'appearance.edit' => 'common.appearance',
            'support.edit' => 'notifications.supportTitle', 'notifications.index' => 'common.notifications',
        ] : [
            'login' => 'common.signIn', 'register' => 'common.create', 'password.request' => 'access.forgot', 'legacy.create' => 'access.legacy',
        ];
        if ($this->actor && ! $this->actor->can('manage', $this->actor)) {
            throw new AiFailure('unsafe');
        }
        if ($this->actor?->category === AccountCategory::Member && $this->actor->isEligible()) {
            $pages += ['profile.basic' => 'ai.aiMemberPage', 'profile.tutor' => 'ai.aiTutorPage', 'bookmarks.index' => 'market.savedTutors', 'agreements.index' => 'agreements.agTitle', 'bookings.index' => 'bookings.bkTitle'];
            $pages += ParticipationGuidance::PAGES;
        }
        if ($this->actor?->privilegedReady()) {
            $authority = app(Authority::class);
            if ($this->actor->category === AccountCategory::Owner) {
                $authority->owner($this->actor);
                $pages += ['owner.roles' => 'workspace.roles', 'owner.staff' => 'workspace.staffAccounts', 'owner.permissions' => 'workspace.permissions',
                    'owner.queues' => 'workspace.queues', 'owner.audit' => 'workspace.audit',
                    'owner.content' => 'publishing.publicContent', 'owner.commission' => 'commission.commission', 'owner.conditions' => 'commercial.comConditions'];
            } else {
                if ($authority->canReview($this->actor)) {
                    $pages['staff.reviews'] = 'workspace.reviews';
                }
                if (app(VerificationPolicy::class)->viewAny($this->actor)) {
                    $pages['verifications.index'] = 'ai.aiVerificationPage';
                }
            }
        }
        $pages += [
            'home' => 'site.siteHome', 'discovery.index' => 'discovery.findTitle', 'site.how' => 'site.siteHow', 'site.faq' => 'site.siteFaq',
            'site.about' => 'site.siteAbout', 'site.contact' => 'site.siteContact',
        ];
        $links = [];
        foreach ($pages as $route => $key) {
            $links[] = ['url' => route($route, absolute: false), 'label' => __($key, [], $this->locale)];
        }

        $published = app(PublishedContent::class)->forLocale($this->locale);
        foreach (['site.work' => 'findWork', 'site.courses' => 'courses', 'site.volunteer' => 'volunteer'] as $route => $field) {
            $links[] = [
                'url' => route($route, absolute: false),
                'label' => __('site.siteUpcoming', [], $published['locale']).' · '.$published['fields'][$field],
                'locale' => $published['locale'],
            ];
        }

        return $links;
    }
}
