<?php

declare(strict_types=1);

use App\Actions\Messaging\SendMessage;
use App\Jobs\DeliverNotification;
use App\Models\User;
use App\Notifications\MessageNew;
use Database\Seeders\Demo\DemoEnvironment;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
DemoEnvironment::credentialsPath();
if (config('app.url') !== 'http://localhost:8014' || config('queue.connections.database.queue') !== 'demo'
    || ! DB::table('access_events')->where('action', 'demo.messaging')->exists()) {
    throw new RuntimeException('Use the protected messaging demo.');
}

[$title, $recipient] = match ($argv[1] ?? '') {
    'circle' => ['Physics study circle', 'liya'],
    'ruth' => ['Funded example', 'ruth'],
    'former' => ['Motion practice', 'abel'],
    'linked' => ['Geometry revision', 'guardian'],
    'family' => ['Family study plan', 'guardian'],
    'free' => ['Free mathematics', 'hana'],
};
$actor = User::where('email', "bt-demo-{$recipient}@example.invalid")->sole();
$record = DB::table('request_revisions as v')->join('bookings as b', 'b.request_id', 'v.request_id')
    ->join('conversations as c', 'c.booking_id', 'b.id')->where('v.title', $title)
    ->sole(['c.id', 'c.public_id', 'v.study_group_id', 'b.public_id as booking']);
$messages = DB::table('messages')->where('conversation_id', $record->id);
$jobs = DB::table('jobs')->where('queue', 'demo');
$action = $argv[2] ?? 'inspect';
$pending = null;
if ($action === 'practice' && $recipient === 'hana') {
    $sender = User::where('email', 'bt-demo-hybrid@example.invalid')->sole();
    DB::transaction(function () use ($sender, $record): void {
        $send = app(SendMessage::class);
        foreach (range(1, 31) as $i) {
            $question = sprintf('Exercise %d. Where does y = %dx − %d cross the x-axis?', $i, $i + 1, ($i + 1) * ($i + 2));
            $send->execute($sender, $record->public_id, (string) Str::uuid(), $question);
        }
    });
}
if ($action === 'rollback' && $recipient === 'ruth') {
    $sender = User::where('email', 'bt-demo-hybrid@example.invalid')->sole();
    $before = $jobs->count();
    DB::beginTransaction();
    try {
        $id = app(SendMessage::class)->execute($sender, $record->public_id, (string) Str::uuid(), 'The discarded exercise should never arrive.');
        $pending = ['messages' => (clone $messages)->where('id', $id)->count(), 'jobs' => $jobs->count() - $before];
    } finally {
        DB::rollBack();
    }
}
$last = (clone $messages)->orderByDesc('id')->firstOrFail(['id', 'sender_id']);
$event = new MessageNew($actor->id, $record->id, $last->id);
if ($action === 'replay' && $recipient === 'ruth') {
    if ($last->sender_id !== User::where('email', 'bt-demo-hybrid@example.invalid')->sole()->id) {
        throw new RuntimeException('Expected a message from the demo tutor.');
    }
    DeliverNotification::dispatch($actor->id, $event)->onConnection('database');
}
$read = DB::table('conversation_participants')->where('conversation_id', $record->id)->where('user_id', $actor->id)->value('read_message_id');
$notices = $actor->notifications()->where('type', 'message.new');
echo json_encode([
    'id' => $record->public_id, 'booking' => $record->booking, 'group' => $record->study_group_id,
    'terms' => hash('sha256', DB::table('agreement_revisions')->orderBy('request_id')->orderBy('revision')->get()->toJson()),
    'claims' => hash('sha256', DB::table('participant_claims')->orderBy('id')->get()->toJson()),
    'messages' => $messages->count(),
    'unread' => $messages->where('sender_id', '<>', $actor->id)->where('id', '>', $read ?? 0)->count(),
    'bound' => DB::table('message_attachments')->where('conversation_id', $record->id)->whereNotNull('message_id')->count(),
    'queued' => $jobs->count(), 'failed' => DB::table('failed_jobs')->where('queue', 'demo')->count(),
    'notices' => $notices->count(), 'unopened' => (clone $notices)->whereNull('read_at')->count(),
    'latestNotice' => $notices->whereKey($event->id)->count(), 'pending' => $pending,
], JSON_THROW_ON_ERROR);
