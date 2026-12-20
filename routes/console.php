<?php

declare(strict_types=1);

use App\Actions\Auth\RecoverPendingSms;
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

if (SmsCatcherSender::enabled()) {
    Artisan::command('sms:clear', function (MessageRepository $inbox): void {
        $inbox->clear();
        $this->info('Local SMS inbox cleared.');
    })->purpose('Clear captured messages from the configured local SMS inbox');
}

Artisan::command('ai:usage {--json}', function (): void {
    $report = DB::table('ai_usage')
        ->where('created_at', '>=', now()->startOfDay())
        ->selectRaw('feature, model, status, count(*) as calls, sum(input_tokens) as input, sum(output_tokens) as output, sum(cost_micros) as usd_micros')
        ->groupBy('feature', 'model', 'status')->orderBy('feature')->orderBy('model')->orderBy('status')->get();
    if ($this->option('json')) {
        $this->line($report->toJson());
    } else {
        $this->table(['Feature', 'Model', 'Result', 'Calls', 'Input', 'Output', 'USD millionths'], $report->map(fn (object $row): array => (array) $row)->all());
    }
})->purpose('Show today’s AI usage and estimated cost including unresolved reservations');

Artisan::command('ai:prune', function (): void {
    $count = DB::table('assistant_conversations')->where('expires_at', '<=', now())->delete();
    $expired = DB::table('ai_usage')->where('created_at', '<', now()->subDays(30))->delete();
    $this->info("Removed {$count} expired conversations and {$expired} old usage entries.");
})->purpose('Delete expired conversations and usage older than 30 days');

Schedule::command('ai:prune')->daily();
