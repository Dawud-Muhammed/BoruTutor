<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE conversations (
                id bigserial PRIMARY KEY,
                public_id uuid NOT NULL UNIQUE DEFAULT gen_random_uuid(),
                invitation_id bigint UNIQUE REFERENCES tutor_invitations ON DELETE RESTRICT,
                proposal_id bigint UNIQUE REFERENCES tutor_proposals ON DELETE RESTRICT,
                booking_id bigint UNIQUE REFERENCES bookings ON DELETE RESTRICT,
                CHECK (num_nonnulls(invitation_id,proposal_id,booking_id)=1),
                created_at timestamptz NOT NULL DEFAULT clock_timestamp(),
                updated_at timestamptz NOT NULL DEFAULT clock_timestamp()
            );
            CREATE INDEX conversation_activity ON conversations(updated_at DESC,id DESC);

            CREATE TABLE conversation_participants (
                conversation_id bigint NOT NULL REFERENCES conversations ON DELETE RESTRICT,
                user_id bigint NOT NULL REFERENCES users ON DELETE RESTRICT,
                group_membership_id bigint REFERENCES group_memberships ON DELETE RESTRICT,
                read_message_id bigint,
                PRIMARY KEY (conversation_id,user_id)
            );
            CREATE INDEX participant_conversations ON conversation_participants(user_id,conversation_id);

            -- Enforce the original business relationship even on an out-of-band insert.
            -- Application queries separately enforce current authority on every use.
            CREATE OR REPLACE FUNCTION check_conversation_party() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF NOT EXISTS (
                    SELECT 1 FROM conversations c
                    LEFT JOIN tutor_invitations i ON i.id=c.invitation_id
                    LEFT JOIN tutor_proposals p ON p.id=c.proposal_id
                    LEFT JOIN bookings b ON b.id=c.booking_id
                    LEFT JOIN tutor_hires h ON h.request_id=b.request_id
                    JOIN tutoring_requests r ON r.id=coalesce(i.request_id,p.request_id,b.request_id)
                    JOIN request_revisions v ON v.request_id=r.id AND v.revision=r.revision
                    WHERE c.id=NEW.conversation_id AND (
                        (NEW.group_membership_id IS NULL AND NEW.user_id=coalesce(i.tutor_id,p.tutor_id,h.tutor_id))
                        OR (NEW.group_membership_id IS NULL AND NEW.user_id=r.customer_id
                            AND (b.id IS NULL OR v.kind<>'group'))
                        OR (b.status IN ('confirmed','voluntary')
                            AND EXISTS (SELECT FROM request_requirements q WHERE q.revision_id=v.id AND q.user_id=NEW.user_id)
                            AND (
                                (v.kind='family' AND NEW.group_membership_id IS NULL)
                                OR (v.kind='group' AND EXISTS (
                                    SELECT FROM group_memberships gm JOIN study_groups sg ON sg.id=gm.study_group_id
                                    WHERE gm.id=NEW.group_membership_id AND gm.user_id=NEW.user_id AND gm.status='active'
                                        AND sg.id=v.study_group_id AND sg.version=v.source_version AND sg.status='active'
                                ))
                            )
                        )
                    )
                ) THEN
                    RAISE EXCEPTION 'Invalid conversation participant' USING ERRCODE='23514';
                END IF;
                RETURN NEW;
            END $$;
            CREATE TRIGGER conversation_party BEFORE INSERT ON conversation_participants
                FOR EACH ROW EXECUTE FUNCTION check_conversation_party();
            CREATE TRIGGER preserve_conversation BEFORE DELETE OR UPDATE OF
                id,public_id,invitation_id,proposal_id,booking_id,created_at ON conversations
                FOR EACH STATEMENT EXECUTE FUNCTION borututor_preserve_access_history();
            CREATE TRIGGER preserve_conversation_participants BEFORE DELETE OR UPDATE OF
                conversation_id,user_id,group_membership_id ON conversation_participants
                FOR EACH STATEMENT EXECUTE FUNCTION borututor_preserve_access_history();
            SQL);
    }

    public function down(): void
    {
        if (DB::table('conversations')->exists()) {
            throw new LogicException('Preserve conversation history before rollback.');
        }
        DB::unprepared('DROP TABLE conversation_participants,conversations; DROP FUNCTION check_conversation_party()');
    }
};
