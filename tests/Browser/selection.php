<?php

declare(strict_types=1);

use App\Models\TutoringRequest;
use App\Notifications\RequestChanged;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

// CLI observer only. No HTTP testing routes or changes to production locking.
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('testing') || ! config('ai.fake') || config('app.url') !== 'http://localhost:8014'
    || DB::scalar("select current_database() = 'borututor_test' and current_user = 'borututor_test' and session_user = 'borututor_test' and inet_server_addr() = '127.0.0.1'::inet", [], false) !== true) {
    throw new RuntimeException('The selection observer needs the isolated demo.');
}

$record = TutoringRequest::where('public_id', $argv[2])->sole();
if ($argv[1] === 'agreement') {
    $counts = [];
    foreach (['agreement_acceptances', 'agreement_finalizations'] as $table) {
        $counts[$table] = DB::table($table)->where('request_id', $record->id)->count();
    }
    foreach (['accepted', 'finalized'] as $operation) {
        $counts[$operation] = DB::table('access_events')->where('reference', (string) $record->id)
            ->where('action', 'agreement.'.$operation)->count();
    }
    echo json_encode($counts, JSON_THROW_ON_ERROR);
    exit;
}
if (in_array($argv[1], ['hold', 'hold-agreement'], true)) {
    $status = $argv[1] === 'hold' ? 'open' : 'hired';
    DB::transaction(function () use ($record, $status): void {
        TutoringRequest::whereKey($record->id)->where('status', $status)->lockForUpdate()->sole();
        echo "ready\n";
        // Wait for both HTTP sessions to reach the same lock queue. A serial
        // web server or a sequential run must fail the test, even if one wins.
        $until = microtime(true) + 10;
        $peak = 0;
        do {
            DB::statement('SELECT pg_stat_clear_snapshot()');
            $blocked = DB::scalar(<<<'SQL'
                WITH RECURSIVE waiting(pid) AS (
                    SELECT pg_backend_pid()
                    UNION
                    SELECT a.pid FROM pg_stat_activity a JOIN waiting w ON w.pid = ANY(pg_blocking_pids(a.pid))
                    WHERE a.datname=current_database() AND a.usename=current_user
                    AND a.wait_event_type='Lock' AND a.query ILIKE '%tutoring_requests%'
                ) SELECT count(*)-1 FROM waiting
                SQL);
            if ($blocked === 1 && ! $peak) {
                echo "waiting\n";
            }
            $peak = max($peak, $blocked);
            if ($blocked === 2) {
                echo "overlap\n";

                return;
            }
            usleep(20000);
        } while (microtime(true) < $until);
        throw new RuntimeException("Both selections did not reach the PostgreSQL lock queue (peak $peak).");
    });
    exit;
}

$hire = DB::table('tutor_hires')->where('request_id', $record->id)->sole();
$proposal = DB::table('tutor_proposals')->where('id', $hire->proposal_id)->sole();
$effects = DB::table('access_events')->where('action', 'request.hired')->where('reference', (string) $record->id)->count();
$closed = DB::table('tutor_proposals')->where('request_id', $record->id)->where('status', 'closed')->sole();
$change = implode('.', [$record->id, $record->version, $record->revision, 'hired', $proposal->id, $proposal->version]);
$delivered = 0;
foreach ([$hire->customer_id => 'hired', $hire->tutor_id => 'hired', $closed->tutor_id => 'closed'] as $user => $event) {
    $notification = new RequestChanged($user, $record->id, $event, $change);
    $delivered += DB::table('notifications')->where('id', $notification->id)->where('type', 'request.'.$event)
        ->where('notifiable_id', $user)->whereRaw("data='[]'::jsonb")->count();
}
echo json_encode(['hired' => $record->status === 'hired', 'winner' => $proposal->id, 'selected' => $proposal->status === 'selected',
    'effects' => $effects, 'delivered' => $delivered], JSON_THROW_ON_ERROR);
