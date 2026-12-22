<?php

declare(strict_types=1);

use App\Actions\Auth\RecoverPendingSms;
use App\Actions\Bookings\ExpireReservation;
use App\Services\Sms\SmsCatcherSender;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use SmsCatcher\Storage\MessageRepository;

Artisan::command('sms:recover {--stale}', function (RecoverPendingSms $recover): void {
    $count = $recover->execute((bool) $this->option('stale'));
    $this->info("Queued {$count} pending SMS deliveries.");
})->purpose('Requeue up to 100 pending authentication messages');

Schedule::command('sms:recover --stale')->everyMinute();
Schedule::command('media:prune')->hourly();

if (SmsCatcherSender::enabled()) {
    Artisan::command('sms:clear', function (MessageRepository $inbox): void {
        $inbox->clear();
        $this->info('Local SMS inbox cleared.');
    })->purpose('Clear captured messages from the configured local SMS inbox');
}

Artisan::command('ai:usage {--json} {--verification : Include all controlled verification dates only}', function (): void {
    $report = DB::table('ai_usage')
        ->when($this->option('verification'), fn ($q) => $q->where('mode', 'verification'), fn ($q) => $q->where('created_at', '>=', now()->startOfDay()))
        ->selectRaw('mode, feature, model, status, failure, count(*) as calls, sum(input_tokens) as input, sum(cached_tokens) as cached, sum(write_tokens) as writes, sum(output_tokens) as output, sum(reasoning_tokens) as reasoning, sum(cost_micros) as usd_micros')
        ->groupBy('mode', 'feature', 'model', 'status', 'failure')->orderBy('feature')->orderBy('model')->orderBy('status')->get();
    if ($this->option('json')) {
        $this->line($report->toJson());
    } else {
        $this->table(['Mode', 'Feature', 'Model', 'Result', 'Failure', 'Calls', 'Input', 'Cached', 'Writes', 'Output', 'Reasoning', 'USD millionths'], $report->map(fn (object $row): array => (array) $row)->all());
    }
})->purpose('Show today’s AI usage and estimated cost including unresolved reservations');

Artisan::command('ai:prune', function (): void {
    $count = DB::table('assistant_conversations')->where('expires_at', '<=', now())->delete();
    $expired = DB::table('ai_usage')->where('mode', '!=', 'verification')->where('created_at', '<', now()->subDays(30))->delete();
    $this->info("Removed {$count} expired conversations and {$expired} old usage entries.");
})->purpose('Delete expired conversations and usage older than 30 days');

Schedule::command('ai:prune')->daily();

Artisan::command('bookings:expire', function (ExpireReservation $expiry): void {
    $this->info('Expired reservations: '.$expiry->due());
})->purpose('Release up to 100 overdue unpaid reservations');

Schedule::command('bookings:expire')->everyMinute();
