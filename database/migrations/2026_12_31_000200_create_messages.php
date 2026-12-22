<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE messages (
                id bigserial PRIMARY KEY,
                conversation_id bigint NOT NULL,
                sender_id bigint NOT NULL,
                operation_id uuid NOT NULL,
                body text NOT NULL CHECK (octet_length(body) BETWEEN 1 AND 32768),
                created_at timestamptz NOT NULL DEFAULT clock_timestamp(),
                FOREIGN KEY (conversation_id,sender_id) REFERENCES conversation_participants,
                UNIQUE (sender_id,operation_id),
                UNIQUE (conversation_id,id),
                UNIQUE (conversation_id,id,sender_id)
            );
            CREATE TRIGGER preserve_messages BEFORE UPDATE OR DELETE ON messages
                FOR EACH STATEMENT EXECUTE FUNCTION borututor_preserve_access_history();
            ALTER TABLE conversation_participants ADD CONSTRAINT read_in_conversation
                FOREIGN KEY (conversation_id,read_message_id) REFERENCES messages(conversation_id,id);

            ALTER TABLE media ADD CONSTRAINT message_media_identity UNIQUE (id,owner_id,purpose);
            CREATE TABLE message_attachments (
                media_id bigint PRIMARY KEY,
                purpose varchar(40) GENERATED ALWAYS AS ('message_attachment') STORED,
                owner_id bigint NOT NULL,
                conversation_id bigint NOT NULL,
                message_id bigint,
                size integer NOT NULL CHECK (size BETWEEN 1 AND 8388608),
                FOREIGN KEY (media_id,owner_id,purpose) REFERENCES media(id,owner_id,purpose) ON DELETE CASCADE,
                FOREIGN KEY (conversation_id,owner_id) REFERENCES conversation_participants,
                FOREIGN KEY (conversation_id,message_id,owner_id) REFERENCES messages(conversation_id,id,sender_id)
            );
            CREATE INDEX message_files ON message_attachments(conversation_id,message_id);
            CREATE TRIGGER preserve_message_files BEFORE UPDATE OR DELETE ON message_attachments
                FOR EACH ROW WHEN (OLD.message_id IS NOT NULL) EXECUTE FUNCTION borututor_preserve_access_history();
            CREATE TRIGGER protect_message_media BEFORE UPDATE OR DELETE ON media
                FOR EACH ROW WHEN (OLD.purpose='message_attachment') EXECUTE FUNCTION borututor_protect_tutor_evidence();
            SQL);
        $this->formats(true);
    }

    private function formats(bool $attachments): void
    {
        $formats = <<<'SQL'
        (purpose = 'profile_photo' AND visibility = 'private'
            AND disk = 'private-media' AND mime_type = 'image/jpeg'
            AND storage_key ~ '^photos/[a-f0-9]{48}[.]jpg$'
            AND width = 256 AND height = 256 AND byte_size BETWEEN 1 AND 262144
            AND sha256 ~ '^[a-f0-9]{64}$')
        OR (purpose = 'tutor_evidence' AND visibility = 'private'
            AND disk = 'private-media' AND mime_type = 'image/jpeg'
            AND storage_key ~ '^evidence/[a-f0-9]{48}[.]enc$'
            AND width BETWEEN 1 AND 8192 AND height BETWEEN 1 AND 8192
            AND width::bigint * height <= 12000000 AND byte_size BETWEEN 1 AND 16777216
            AND sha256 ~ '^[a-f0-9]{64}$') OR (
                purpose = 'branding' AND visibility = 'private' AND disk = 'private-media'
                AND ((mime_type = 'image/png' AND storage_key ~ '^branding/[a-f0-9]{48}[.]png$')
                  OR (mime_type = 'image/webp' AND storage_key ~ '^branding/[a-f0-9]{48}[.]webp$'))
                AND (width, height) IN ((32,32),(64,64),(256,256),(480,400),(1374,1145))
                AND byte_size BETWEEN 1 AND 8388608 AND sha256 ~ '^[a-f0-9]{64}$'
            )
        SQL;
        if ($attachments) {
            $formats .= <<<'SQL'
                OR (purpose='message_attachment' AND visibility='private' AND disk='private-media'
                    AND mime_type='image/jpeg' AND storage_key ~ '^messages/[a-f0-9]{48}[.]enc$'
                    AND width BETWEEN 1 AND 8192 AND height BETWEEN 1 AND 8192
                    AND width::bigint * height <= 12000000 AND byte_size BETWEEN 1 AND 16777216
                    AND sha256 ~ '^[a-f0-9]{64}$')
                SQL;
        }
        DB::statement("ALTER TABLE media DROP CONSTRAINT media_private_format,
            ADD CONSTRAINT media_private_format CHECK ($formats)");
    }

    public function down(): void
    {
        if (DB::table('messages')->exists() || DB::table('media')->where('purpose', 'message_attachment')->exists()) {
            throw new LogicException('Preserve private message history and staged files.');
        }
        $this->formats(false);
        DB::unprepared('DROP TRIGGER protect_message_media ON media;
            ALTER TABLE conversation_participants DROP CONSTRAINT read_in_conversation;
            DROP TABLE message_attachments, messages;
            ALTER TABLE media DROP CONSTRAINT message_media_identity');
    }
};
