<?php

declare(strict_types=1);

namespace App\Data;

final readonly class LegacyCredentials
{
    public function __construct(
        public string $email,
        #[\SensitiveParameter] public string $password,
        #[\SensitiveParameter] public ?string $code,
        #[\SensitiveParameter] public ?string $backup
    ) {}
}
