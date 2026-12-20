<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Access\BootstrapPlatformOwner;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

final class BootstrapOwner extends Command
{
    protected $signature = 'borututor:bootstrap-owner';

    protected $description = 'Verify a new mobile identity and create the initial Platform Owner';

    public function handle(BootstrapPlatformOwner $bootstrap): int
    {
        if ($bootstrap->exists()) {
            $this->info(__('privilege.ownerExists'));

            return self::SUCCESS;
        }
        if (! $this->input->isInteractive()) {
            $this->error(__('privilege.ownerInteractive'));

            return self::FAILURE;
        }

        try {
            $owner = $bootstrap->execute(
                (string) $this->ask(__('access.name')),
                (string) $this->ask(__('access.mobile')),
                (string) $this->secret(__('access.password'), false),
                (string) $this->secret(__('access.confirmPassword'), false),
                fn (): string => (string) $this->secret(__('privilege.ownerProof'), false)
            );
        } catch (ValidationException $error) {
            $this->error($error->validator->errors()->first());

            return self::FAILURE;
        }

        $this->info($owner ? __('privilege.ownerCreated') : __('privilege.ownerExists'));

        return self::SUCCESS;
    }
}
