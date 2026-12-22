<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const TYPES = <<<'SQL'
        type IN ('photo.updated','photo.removed','concern.reported')
        OR type ~ '^(basic|tutor)[.](submitted|resubmitted|approved|rejected|invalidated|revoked)$'
        OR type ~ '^guardian[.](requested|accepted|declined|cancelled|revoked|expired)$'
        OR type ~ '^group[.](invited|accepted|declined|cancelled|expired|left|removed|archived)$'
        OR type ~ '^observation[.](requested|approved|declined|withdrawn|cancelled|superseded|host)$'
        OR type ~ '^request[.](published|revised|closed|withdrawn|invited|responded|cancelled|proposed|updated|countered|retracted|declined|hired)$'
        OR type ~ '^agreement[.](submitted|counter|replacement|declined|changes|accepted|finalized|shared|revoked|access)$'
        OR type ~ '^booking[.](reserved|voluntary|expired|proposed|accepted|declined|withdrawn|conflict|cancelled|review|replaced)$'
        SQL;

    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE notification_preferences (
                user_id bigint NOT NULL REFERENCES users ON DELETE CASCADE,
                category varchar(24) NOT NULL CHECK (category IN ('messages','marketplace','bookings','participation')),
                enabled boolean NOT NULL,
                PRIMARY KEY (user_id,category)
            );
            ALTER TABLE notifications
                ADD COLUMN delivery_number bigserial,
                ADD COLUMN conversation_id bigint GENERATED ALWAYS AS ((data->>0)::bigint) STORED,
                ADD COLUMN message_id bigint GENERATED ALWAYS AS ((data->>1)::bigint) STORED,
                ADD CONSTRAINT notice_thread FOREIGN KEY (conversation_id,notifiable_id) REFERENCES conversation_participants,
                ADD CONSTRAINT notice_message FOREIGN KEY (conversation_id,message_id) REFERENCES messages(conversation_id,id);
            CREATE INDEX inbox_delivery ON notifications(notifiable_id,delivery_number);
            CREATE UNIQUE INDEX message_recipient ON notifications(notifiable_id,conversation_id,message_id)
                WHERE message_id IS NOT NULL;
            SQL);
        $this->allow(true);
    }

    private function allow(bool $messages): void
    {
        $types = self::TYPES;
        $extra = $messages ? " OR (type='message.new' AND conversation_id IS NOT NULL AND message_id IS NOT NULL
            AND data=jsonb_build_array(conversation_id,message_id))" : '';
        DB::statement("ALTER TABLE notifications DROP CONSTRAINT notifications_supported,
            ADD CONSTRAINT notifications_supported CHECK ((($types) AND data='[]'::jsonb) $extra)");
    }

    public function down(): void
    {
        if (DB::table('notification_preferences')->exists() || DB::table('notifications')->where('type', 'message.new')->exists()) {
            throw new LogicException('Preserve notification history and preferences.');
        }
        $this->allow(false);
        DB::unprepared('ALTER TABLE notifications DROP COLUMN delivery_number, DROP COLUMN conversation_id, DROP COLUMN message_id;
            DROP TABLE notification_preferences');
    }
};
