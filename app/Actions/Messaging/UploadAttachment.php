<?php

declare(strict_types=1);

namespace App\Actions\Messaging;

use App\Models\Media;
use App\Models\User;
use App\Policies\ConversationPolicy;
use App\Services\Media\EvidenceDocument;
use App\Services\Media\StageUpload;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

final readonly class UploadAttachment
{
    public function __construct(private ConversationPolicy $policy, private StageUpload $uploads, private EvidenceDocument $documents) {}

    /** @return array{id:string,type:string,size:int} */
    public function execute(User $actor, string $publicId, UploadedFile $file): array
    {
        $this->policy->lookup($actor, $publicId, true);
        try {
            $image = $this->documents->render($file);
        } catch (ValidationException) {
            abort(422);
        }
        $size = strlen($image);
        $result = null;
        $this->uploads->store($actor, 'message_attachment', $image,
            fn () => $this->policy->lock($actor, $publicId),
            function (stdClass $thread, Media $media) use ($actor, $size, &$result) {
                // Retain the one-hour cleanup deadline until a successful send.
                DB::table('message_attachments')->insert([
                    'conversation_id' => $thread->id, 'owner_id' => $actor->id, 'media_id' => $media->id, 'size' => $size,
                ]);
                $result = ['id' => $media->public_id, 'type' => $media->mime_type, 'size' => $size];
            });

        return $result ?? abort(503);
    }
}
