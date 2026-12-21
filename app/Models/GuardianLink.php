<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Config;

/**
 * @property int $id
 * @property int $guardian_id
 * @property int|null $learner_id
 * @property string $target_hash
 * @property string $target_suffix
 * @property string $status
 * @property CarbonInterface $expires_at
 * @property CarbonInterface|null $accepted_at
 * @property CarbonInterface|null $ended_at
 */
#[Hidden(['target_hash', 'target_suffix', 'guardian_id', 'learner_id'])]
final class GuardianLink extends Model
{
    /** @return array<string,string> */
    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'accepted_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    public static function target(string $mobile): string
    {
        return hash_hmac('sha256', 'guardian:'.$mobile, Config::string('app.key'));
    }

    public function state(): string
    {
        return $this->status === 'pending' && $this->expires_at->lessThanOrEqualTo(now()) ? 'expired' : $this->status;
    }
}
