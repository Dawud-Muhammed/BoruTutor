<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\PrunePhoto;
use App\Models\Media;
use App\Services\Media\PhotoStorage;
use Illuminate\Console\Command;
use League\Flysystem\UnableToDeleteFile;

final class PruneMedia extends Command
{
    protected $signature = 'media:prune {--dry-run : Only report the number of eligible files}';

    protected $description = 'Remove expired, unreferenced photos, branding and tutor evidence outside their retention period';

    public function handle(PhotoStorage $storage): int
    {
        if ($this->option('dry-run')) {
            $this->info('Eligible files: '.Media::eligibleForRemoval()->count());

            return self::SUCCESS;
        }

        $removed = $failed = 0;
        Media::eligibleForRemoval()->select('id', 'public_id')->chunkById(100, function ($batch) use ($storage, &$removed, &$failed): void {
            foreach ($batch as $row) {
                try {
                    if ((new PrunePhoto($row->public_id))->handle($storage)) {
                        $removed++;
                    }
                } catch (UnableToDeleteFile) {
                    $failed++;
                }
            }
        });
        $this->info("Removed {$removed} files. Retry {$failed}.");

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
