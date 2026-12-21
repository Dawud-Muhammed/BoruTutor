<?php

declare(strict_types=1);

namespace App\Services\Access;

use App\Enums\AccountCategory;
use App\Policies\VerificationPolicy;
use App\Services\Ai\AiScope;
use Illuminate\Http\Request;

final readonly class Workspace
{
    public function __construct(private Authority $authority, private MemberActivities $activities) {}

    /** @return array<string,mixed>|null */
    public function share(Request $request): ?array
    {
        $actor = $request->user();
        if (! $actor) {
            return null;
        }

        return [
            'category' => $actor->category->value,
            'ready' => ! $actor->isPrivileged() || $actor->privilegedReady(),
            'activity' => $this->activities->current($actor),
            'activities' => $this->activities->available($actor),
            'version' => AiScope::owner($request),
            'canVerify' => app(VerificationPolicy::class)->viewAny($actor),
            'canReview' => $actor->category === AccountCategory::Staff && $actor->privilegedReady() && $this->authority->canReview($actor),
            'notice' => $request->session()->get('workspace_notice'),
        ];
    }
}
