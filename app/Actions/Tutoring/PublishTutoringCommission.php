<?php

declare(strict_types=1);

namespace App\Actions\Tutoring;

use App\Data\TutoringQuote;
use App\Models\User;
use App\Queries\TutoringPolicies;
use App\Services\Access\AccessAudit;
use App\Services\Access\Authority;
use App\Support\Localization\FieldMessages;
use DomainException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

final readonly class PublishTutoringCommission
{
    public function __construct(private Authority $authority, private AccessAudit $audit, private TutoringPolicies $policies) {}

    /** @return array<string, mixed> */
    public function preview(
        User $actor,
        string $sessionId,
        int $version,
        int $amount,
        ?int $historical,
        ?int $rateBps,
        ?string $rounding,
    ): array {
        $owner = $this->authority->owner($actor);
        if ($historical !== null) {
            try {
                return (array) $this->policies->paid($amount, 'ETB', $historical);
            } catch (DomainException) {
                throw FieldMessages::failure('policy', 'commission.feeStale');
            }
        }
        if ($this->policies->version() !== $version) {
            throw FieldMessages::failure('version', 'commission.feeStale');
        }
        if ($rateBps === null || $rounding === null) {
            throw FieldMessages::failure('form', 'governance.invalidField');
        }
        $quote = TutoringQuote::calculate($amount, 'ETB', $version + 1, $rateBps, $rounding);

        // Authenticate what the owner reviewed without saving a draft, exposing a
        // bearer URL or accepting monetary results from the browser.
        $review = Crypt::encryptString(json_encode([
            'terms' => TutoringQuote::TERMS, 'owner' => $owner->id, 'session' => $owner->session_version,
            'browser' => hash('sha256', $sessionId),
            'expires' => now()->addMinutes(15)->timestamp, 'quote' => $quote,
        ], JSON_THROW_ON_ERROR));

        return (array) $quote + ['review' => $review];
    }

    public function publish(User $actor, string $sessionId, string $review, string $reason): void
    {
        $this->authority->admin($actor, function (User $owner) use ($sessionId, $review, $reason): void {
            try {
                $data = json_decode(Crypt::decryptString($review), true);
            } catch (DecryptException) {
                $data = null;
            }
            $current = $this->policies->version();
            if (($data['terms'] ?? null) !== TutoringQuote::TERMS || $data['owner'] !== $owner->id
                || $data['session'] !== $owner->session_version || $data['expires'] <= now()->timestamp
                || ! hash_equals(hash('sha256', $sessionId), $data['browser'] ?? '')
                || $data['quote']['version'] !== $current + 1 || ! in_array($reason, AccessAudit::REASONS, true)) {
                throw FieldMessages::failure('version', 'commission.feeStale');
            }

            $checked = $data['quote'];
            $quote = TutoringQuote::calculate($checked['total'], 'ETB', $current + 1, $checked['rateBps'], $checked['rounding']);
            if ((array) $quote !== $checked) {
                throw FieldMessages::failure('version', 'commission.feeStale');
            }

            DB::table('tutoring_commission_policies')->insert(TutoringQuote::TERMS + [
                'version' => $quote->version, 'rate_bps' => $quote->rateBps, 'rounding' => $quote->rounding,
                'published_by' => $owner->id, 'publisher_category' => $owner->category->value,
                'reason' => $reason, 'published_at' => now(),
            ]);
            foreach (['commission.created', 'commission.published'] as $event) {
                $this->audit->record($owner, $event, 'commission', $quote->version, ['version' => $current], ['version' => $quote->version], $reason);
            }
        });
    }
}
