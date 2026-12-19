<?php

declare(strict_types=1);

use App\Actions\Auth\RecoverPendingSms;
use App\Services\Sms\SmsCatcherSender;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use SmsCatcher\Storage\MessageRepository;

Artisan::command('sms:recover {--stale}', function (RecoverPendingSms $recover): void {
    $count = $recover->execute((bool) $this->option('stale'));
    $this->info("Queued {$count} pending SMS deliveries.");
})->purpose('Requeue up to 100 pending authentication messages');

Schedule::command('sms:recover --stale')->everyMinute();

if (SmsCatcherSender::enabled()) {
    Artisan::command('sms:clear', function (MessageRepository $inbox): void {
        $inbox->clear();
        $this->info('Local SMS inbox cleared.');
    })->purpose('Clear captured messages from the configured local SMS inbox');
}
