<?php

declare(strict_types=1);

namespace App\Queries\Messaging;

use App\Models\Media;
use App\Models\User;
use App\Policies\ConversationPolicy;
use App\Services\Access\AccessAudit;
use App\Services\Media\PhotoStorage;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use stdClass;

final readonly class Attachments
{
    public function __construct(private ConversationPolicy $policy, private PhotoStorage $storage, private AccessAudit $audit) {}

    public function download(User $actor, string $publicId, string $attachment): string
    {
        $thread = $this->policy->lookup($actor, $publicId);
        $media = Media::query()->join('message_attachments as f', 'f.media_id', 'media.id')
            ->where('media.public_id', $attachment)->where('media.purpose', 'message_attachment')
            ->where('media.status', 'active')->where('f.conversation_id', $thread->id)->whereNotNull('f.message_id')
            ->firstOrFail(['media.*']);
        $bytes = Crypt::decryptString($this->storage->read($media));
        $this->policy->lookup($actor, $publicId);
        $this->audit->record($actor, 'message.download', 'conversation', $thread->id, after: ['record_id' => $media->id]);

        return $bytes;
    }

    /** @param list<int> $messages
     * @return array<int,list<array{id:string,type:string,size:int}>> */
    public static function files(int $thread, array $messages): array
    {
        if (! $messages) {
            return [];
        }
        $rows = DB::table('message_attachments as f')->join('media as m', 'm.id', 'f.media_id')
            ->where('f.conversation_id', $thread)->whereIn('f.message_id', $messages)
            ->where('m.purpose', 'message_attachment')->where('m.status', 'active')->orderBy('m.id')
            ->get(['f.message_id', 'm.public_id', 'm.mime_type', 'f.size']);
        $files = [];
        foreach ($rows as $row) {
            $files[$row->message_id][] = ['id' => $row->public_id, 'type' => $row->mime_type, 'size' => $row->size];
        }

        return $files;
    }

    /** @param list<string> $attachments */
    public static function bind(User $actor, stdClass $thread, int $message, array $attachments): void
    {
        if (! $attachments) {
            return;
        }
        $ids = DB::table('message_attachments as f')->join('media as m', 'm.id', 'f.media_id')
            ->where('f.conversation_id', $thread->id)->where('f.owner_id', $actor->id)->whereNull('f.message_id')
            ->whereIn('m.public_id', $attachments)->where('m.status', 'staged')->where('m.delete_after', '>', now())
            ->where('m.purpose', 'message_attachment')->orderBy('m.id')->lockForUpdate()->pluck('m.id');
        abort_unless($ids->count() === count($attachments), 422);
        DB::table('media')->whereIn('id', $ids)->update(['status' => 'active', 'delete_after' => null, 'updated_at' => now()]);
        DB::table('message_attachments')->whereIn('media_id', $ids)->update(['message_id' => $message]);
    }
}
