<?php

declare(strict_types=1);

use App\Actions\Bookings\ExpireReservation;
use App\Actions\Bookings\SimulateCollection;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('testing') || ! config('ai.fake') || config('app.url') !== 'http://localhost:8014'
    || DB::scalar("select current_database()='borututor_test' and current_user='borututor_test' and session_user='borututor_test' and inet_server_addr()='127.0.0.1'::inet", [], false) !== true
    || ! DB::table('access_events')->where('action', 'demo.bookings')->exists()) {
    throw new RuntimeException('The schedule observer needs the isolated demo.');
}

$record = DB::table('request_revisions')->where('title', $argv[1])->sole();
$bookings = DB::table('bookings')->where('request_id', $record->request_id)->get();
$ids = $bookings->pluck('id');
$attempts = DB::table('reservation_attempts')->whereIn('booking_id', $ids);
if (($argv[2] ?? '') === 'expire' && $argv[1] === 'Deadline practice') {
    $attempt = $attempts->sole();
    CarbonImmutable::withTestNow(CarbonImmutable::parse($attempt->expires_at),
        fn () => app(ExpireReservation::class)->execute($attempt->id));
}
if (($argv[2] ?? '') === 'late' && $argv[1] === 'Deadline practice') {
    $outcome = app(SimulateCollection::class)->execute($attempts->sole()->id, 'browser-late-credit');
}
echo json_encode(['id' => $bookings->first()?->public_id, 'claims' => DB::table('participant_claims')->whereIn('booking_id', $ids)->whereNull('released_at')->count(),
    'sessions' => DB::table('booking_sessions')->whereIn('booking_id', $ids)->count(), 'bookings' => $bookings->count(),
    'attempts' => $attempts->count(), 'outcome' => $outcome ?? null], JSON_THROW_ON_ERROR);
