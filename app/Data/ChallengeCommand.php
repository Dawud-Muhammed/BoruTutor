<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\ChallengePurpose;
use App\Support\MobileNumber;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class ChallengeCommand
{
    public string $mobile;

    public string $flowHash;

    public string $fingerprint;

    /** @param list<string|int|null> $inputs */
    public function __construct(
        public ChallengePurpose $purpose,
        string $mobile,
        #[\SensitiveParameter] string $flow,
        public string $operationId,
        #[\SensitiveParameter] array $inputs = [],
    ) {
        if (! Str::isUuid($operationId) || strlen($flow) < 32) {
            throw ValidationException::withMessages(['operation_id' => __('mobile.restart')]);
        }

        $this->mobile = MobileNumber::requireCanonical($mobile);
        $this->flowHash = hash('sha256', $flow);
        $this->fingerprint = hash_hmac('sha256', serialize([
            $operationId, $purpose, $this->mobile, $this->flowHash, $inputs,
        ]), Config::string('app.key'));
    }
}
