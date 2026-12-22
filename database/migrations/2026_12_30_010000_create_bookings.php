<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE bookings (
                id bigserial PRIMARY KEY, public_id uuid NOT NULL UNIQUE DEFAULT gen_random_uuid(),
                request_id bigint NOT NULL, edition int NOT NULL, revision int NOT NULL, unit int NOT NULL CHECK(unit>=0),
                version int NOT NULL DEFAULT 1 CHECK(version>0),
                status text NOT NULL CHECK(status IN ('reserved','voluntary','confirmed','expired','cancelled','replaced','review')),
                created_at timestamptz NOT NULL DEFAULT clock_timestamp(),
                UNIQUE(request_id,revision,unit),
                FOREIGN KEY(request_id,edition,revision) REFERENCES agreement_finalizations(request_id,edition,revision),
                -- A different grouping or date must never bypass the original hire's obligations.
                EXCLUDE USING gist (request_id WITH =, edition WITH <>)
                    WHERE (status IN ('reserved','voluntary','confirmed','review'))
            );

            CREATE TABLE reservation_commands (
                request_id bigint NOT NULL REFERENCES tutor_hires, operation_id uuid NOT NULL,
                scope jsonb NOT NULL, result jsonb NOT NULL,
                PRIMARY KEY(request_id,operation_id)
            );

            CREATE TABLE reservation_attempts (
                id bigserial PRIMARY KEY, public_id uuid NOT NULL UNIQUE DEFAULT gen_random_uuid(),
                booking_id bigint NOT NULL REFERENCES bookings, operation_id uuid NOT NULL,
                status text NOT NULL CHECK(status IN ('reserved','voluntary','confirmed','expired','cancelled','replaced','review')),
                created_at timestamptz NOT NULL, expires_at timestamptz,
                CHECK (expires_at IS NULL OR (isfinite(expires_at) AND expires_at>created_at)),
                CHECK (status NOT IN ('reserved','confirmed','expired') OR expires_at IS NOT NULL),
                CHECK (status<>'voluntary' OR expires_at IS NULL),
                UNIQUE(booking_id,operation_id), UNIQUE(booking_id,id)
            );
            CREATE UNIQUE INDEX active_attempt ON reservation_attempts(booking_id)
                WHERE status IN ('reserved','voluntary','confirmed','review');
            CREATE INDEX attempts_due ON reservation_attempts(expires_at,id) WHERE status='reserved';
            CREATE INDEX attempt_operation ON reservation_attempts(operation_id);

            CREATE TABLE booking_sessions (
                id bigserial PRIMARY KEY, booking_id bigint NOT NULL REFERENCES bookings,
                occurrence int NOT NULL CHECK(occurrence>=0), version int NOT NULL DEFAULT 1 CHECK(version>0),
                starts_at timestamptz NOT NULL, ends_at timestamptz NOT NULL,
                timezone text NOT NULL CHECK(timezone='Africa/Addis_Ababa'), cancelled_at timestamptz,
                CHECK (isfinite(starts_at) AND isfinite(ends_at) AND starts_at<ends_at),
                UNIQUE(booking_id,occurrence), UNIQUE(booking_id,id)
            );
            CREATE INDEX session_agenda ON booking_sessions(starts_at,id);

            CREATE TABLE participant_claims (
                id bigserial PRIMARY KEY, booking_id bigint NOT NULL, session_id bigint NOT NULL,
                attempt_id bigint NOT NULL, participant_id bigint NOT NULL REFERENCES users,
                occupied_range tstzrange NOT NULL, released_at timestamptz,
                FOREIGN KEY(booking_id,session_id) REFERENCES booking_sessions(booking_id,id),
                FOREIGN KEY(booking_id,attempt_id) REFERENCES reservation_attempts(booking_id,id),
                CHECK (NOT isempty(occupied_range) AND lower_inc(occupied_range) AND NOT upper_inc(occupied_range)
                    AND NOT upper_inf(occupied_range) AND isfinite(lower(occupied_range)) AND isfinite(upper(occupied_range))),
                CONSTRAINT participant_busy EXCLUDE USING gist (participant_id WITH =, occupied_range WITH &&)
                    WHERE (released_at IS NULL)
            );
            CREATE UNIQUE INDEX session_participant ON participant_claims(session_id,participant_id) WHERE released_at IS NULL;
            CREATE INDEX claims_attempt ON participant_claims(attempt_id,session_id);
            CREATE INDEX claims_booking ON participant_claims(booking_id,participant_id);

            CREATE TABLE schedule_changes (
                id bigserial PRIMARY KEY, public_id uuid NOT NULL UNIQUE DEFAULT gen_random_uuid(),
                booking_id bigint NOT NULL, session_id bigint NOT NULL, attempt_id bigint NOT NULL,
                FOREIGN KEY(booking_id,session_id) REFERENCES booking_sessions(booking_id,id),
                FOREIGN KEY(booking_id,attempt_id) REFERENCES reservation_attempts(booking_id,id),
                session_version int NOT NULL, proposer_id bigint NOT NULL REFERENCES users,
                responder_id bigint REFERENCES users, reason text,
                starts_at timestamptz NOT NULL, ends_at timestamptz NOT NULL,
                proposed_start timestamptz NOT NULL, proposed_end timestamptz NOT NULL,
                status text NOT NULL DEFAULT 'pending' CHECK(status IN ('pending','declined','accepted','withdrawn','cancelled','conflict')),
                created_at timestamptz NOT NULL DEFAULT clock_timestamp(), decided_at timestamptz,
                CHECK (starts_at < ends_at AND proposed_start <> starts_at AND proposed_end-proposed_start=ends_at-starts_at),
                CHECK ((status='pending')=(decided_at IS NULL)),
                CHECK (status NOT IN ('accepted','declined') OR (responder_id IS NOT NULL AND responder_id<>proposer_id))
            );
            CREATE UNIQUE INDEX pending_move ON schedule_changes(session_id) WHERE status='pending';
            CREATE INDEX booking_moves ON schedule_changes(booking_id,id);

            CREATE TABLE booking_cancellations (
                id bigserial PRIMARY KEY, booking_id bigint NOT NULL REFERENCES bookings, session_id bigint,
                attempt_id bigint NOT NULL, actor_id bigint NOT NULL REFERENCES users,
                FOREIGN KEY(booking_id,session_id) REFERENCES booking_sessions(booking_id,id),
                FOREIGN KEY(booking_id,attempt_id) REFERENCES reservation_attempts(booking_id,id),
                reason text NOT NULL, previous_status text NOT NULL, schedule jsonb NOT NULL,
                review boolean NOT NULL, created_at timestamptz NOT NULL DEFAULT clock_timestamp()
            );
            CREATE INDEX cancellation_history ON booking_cancellations(booking_id,id);

            CREATE TABLE collection_simulations (
                credit varchar(128) PRIMARY KEY, attempt_id bigint NOT NULL REFERENCES reservation_attempts,
                outcome text NOT NULL CHECK(outcome IN ('confirmed','review')),
                created_at timestamptz NOT NULL DEFAULT clock_timestamp()
            );

            CREATE OR REPLACE FUNCTION protect_booking_history() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF TG_NARGS=0 OR (to_jsonb(NEW) - TG_ARGV) IS DISTINCT FROM (to_jsonb(OLD) - TG_ARGV) THEN
                    RAISE EXCEPTION 'Scheduling history is sealed';
                END IF;

                CASE TG_TABLE_NAME
                    WHEN 'schedule_changes' THEN
                        IF OLD.status <> 'pending' OR NEW.status='pending' THEN
                            RAISE EXCEPTION 'A change is decided once';
                        END IF;
                    WHEN 'participant_claims' THEN
                        IF OLD.released_at IS NOT NULL OR NEW.released_at IS NULL THEN
                            RAISE EXCEPTION 'A claim can only be released once';
                        END IF;
                    WHEN 'booking_sessions' THEN
                        IF OLD.cancelled_at IS NOT NULL OR NEW.version <> OLD.version+1
                            OR NEW.ends_at-NEW.starts_at <> OLD.ends_at-OLD.starts_at THEN
                            RAISE EXCEPTION 'Session unavailable or duration changed';
                        END IF;
                    ELSE
                        IF NOT (CASE OLD.status
                            WHEN 'reserved' THEN NEW.status IN ('reserved','confirmed','cancelled','expired','replaced','review')
                            WHEN 'voluntary' THEN NEW.status IN ('voluntary','cancelled','replaced','review')
                            WHEN 'confirmed' THEN NEW.status IN ('confirmed','review')
                            WHEN 'expired' THEN TG_TABLE_NAME='bookings' AND NEW.status='reserved'
                            WHEN 'review' THEN TG_TABLE_NAME='bookings' AND NEW.status='expired'
                            ELSE false END) THEN
                            RAISE EXCEPTION 'Invalid reservation transition';
                        END IF;
                        IF TG_TABLE_NAME='bookings' THEN
                            IF NEW.version <> OLD.version+1 THEN
                                RAISE EXCEPTION 'Stale booking version';
                            END IF;
                        END IF;
                END CASE;
                RETURN NEW;
            END;
            $$;
            SQL);
        foreach ([
            'bookings' => "'version','status'",
            'reservation_attempts' => "'status'",
            'booking_sessions' => "'version','starts_at','ends_at','cancelled_at'",
            'participant_claims' => "'released_at'",
            'schedule_changes' => "'status','responder_id','decided_at'",
            'booking_cancellations' => '',
            'collection_simulations' => '',
            'reservation_commands' => '',
        ] as $table => $fields) {
            DB::statement("CREATE TRIGGER protect_updates BEFORE UPDATE ON $table FOR EACH ROW EXECUTE FUNCTION protect_booking_history($fields)");
            DB::statement("CREATE TRIGGER preserve_history BEFORE DELETE OR TRUNCATE ON $table FOR EACH STATEMENT EXECUTE FUNCTION borututor_preserve_access_history()");
        }
    }

    public function down(): void
    {
        if (DB::table('bookings')->exists()) {
            throw new LogicException('Preserve reservation history before rollback.');
        }
        DB::statement('DROP TABLE reservation_commands,collection_simulations,booking_cancellations,schedule_changes,participant_claims,booking_sessions,reservation_attempts,bookings');
        DB::statement('DROP FUNCTION protect_booking_history()');
    }
};
