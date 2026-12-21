<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE tutor_proposals (
                id bigserial PRIMARY KEY,
                request_id bigint NOT NULL REFERENCES tutoring_requests,
                tutor_id bigint NOT NULL REFERENCES users,
                status varchar(16) NOT NULL DEFAULT 'active'
                    CHECK (status IN ('active','withdrawn','declined','closed','selected')),
                shortlisted boolean NOT NULL DEFAULT false CHECK (NOT shortlisted OR status = 'active'),
                version integer NOT NULL CHECK (version > 0),
                created_at timestamptz NOT NULL DEFAULT now(),
                updated_at timestamptz NOT NULL DEFAULT now(),
                UNIQUE (request_id,tutor_id),
                UNIQUE (id,request_id,tutor_id)
            );
            CREATE UNIQUE INDEX proposal_single_selection ON tutor_proposals(request_id) WHERE status='selected';
            CREATE INDEX proposal_inbox ON tutor_proposals(request_id,status,updated_at DESC,id);
            CREATE INDEX proposal_history ON tutor_proposals(tutor_id,updated_at DESC,id);

            CREATE TABLE tutor_invitations (
                id bigserial PRIMARY KEY,
                request_id bigint NOT NULL,
                request_version integer NOT NULL,
                tutor_id bigint NOT NULL REFERENCES users,
                proposal_id bigint,
                status varchar(16) NOT NULL DEFAULT 'pending'
                    CHECK (status IN ('pending','accepted','declined','cancelled','closed','superseded')),
                note text,
                created_at timestamptz NOT NULL DEFAULT now(),
                updated_at timestamptz NOT NULL DEFAULT now(),
                FOREIGN KEY (request_id,request_version) REFERENCES request_revisions(request_id,revision),
                FOREIGN KEY (proposal_id,request_id,tutor_id) REFERENCES tutor_proposals(id,request_id,tutor_id)
            );
            CREATE UNIQUE INDEX invitation_active ON tutor_invitations(request_id,tutor_id)
                WHERE status IN ('pending','accepted');
            CREATE INDEX invitation_history ON tutor_invitations(request_id,id DESC);
            CREATE INDEX invitation_inbox ON tutor_invitations(tutor_id,status,updated_at DESC);

            CREATE TABLE proposal_offers (
                id bigserial PRIMARY KEY,
                request_id bigint NOT NULL,
                request_version integer NOT NULL,
                proposal_id bigint NOT NULL,
                tutor_id bigint NOT NULL,
                author_id bigint NOT NULL REFERENCES users,
                side varchar(8) NOT NULL CHECK (side IN ('customer','tutor') AND (side='tutor')=(author_id=tutor_id)),
                version integer NOT NULL CHECK (version>0),
                previous_id bigint CHECK ((version=1)=(previous_id IS NULL)),
                previous_version integer GENERATED ALWAYS AS (version-1) STORED,
                amount_santim bigint NOT NULL CHECK (amount_santim BETWEEN 1 AND 999999999999999),
                unit varchar(10) NOT NULL CHECK (unit IN ('hour','session','week','month')),
                minutes integer NOT NULL CHECK (minutes BETWEEN 15 AND 240),
                sessions integer NOT NULL CHECK (sessions BETWEEN 1 AND 32767 AND (unit <> 'session' OR sessions=1)),
                frequency integer NOT NULL CHECK (frequency BETWEEN 1 AND LEAST(sessions,7)),
                CHECK (unit<>'week' OR sessions=frequency),
                CHECK (unit<>'month' OR sessions<=frequency*5),
                per_person boolean NOT NULL,
                format varchar(40) NOT NULL REFERENCES reference_values(code),
                details text NOT NULL,
                created_at timestamptz NOT NULL DEFAULT now(),
                UNIQUE (proposal_id,version),
                UNIQUE (id,proposal_id,version),
                UNIQUE (id,proposal_id,request_id,request_version,tutor_id,author_id),
                FOREIGN KEY (previous_id,proposal_id,previous_version) REFERENCES proposal_offers(id,proposal_id,version),
                FOREIGN KEY (request_id,request_version) REFERENCES request_revisions(request_id,revision),
                FOREIGN KEY (proposal_id,request_id,tutor_id) REFERENCES tutor_proposals(id,request_id,tutor_id)
            );
            ALTER TABLE tutor_proposals ADD CONSTRAINT proposal_current_terms FOREIGN KEY (id,version)
                REFERENCES proposal_offers(proposal_id,version) DEFERRABLE INITIALLY DEFERRED;

            CREATE TABLE tutor_hires (
                request_id bigint PRIMARY KEY,
                request_version integer NOT NULL,
                proposal_id bigint NOT NULL UNIQUE,
                offer_id bigint NOT NULL UNIQUE,
                tutor_id bigint NOT NULL,
                customer_id bigint NOT NULL REFERENCES users CHECK (customer_id<>tutor_id),
                offer_author bigint GENERATED ALWAYS AS (tutor_id) STORED,
                created_at timestamptz NOT NULL DEFAULT now(),
                FOREIGN KEY (offer_id,proposal_id,request_id,request_version,tutor_id,offer_author)
                    REFERENCES proposal_offers(id,proposal_id,request_id,request_version,tutor_id,author_id)
            );

            CREATE TRIGGER immutable_terms BEFORE UPDATE OR DELETE ON proposal_offers
                FOR EACH STATEMENT EXECUTE FUNCTION borututor_preserve_access_history();
            CREATE TRIGGER immutable_selection BEFORE UPDATE OR DELETE ON tutor_hires
                FOR EACH STATEMENT EXECUTE FUNCTION borututor_preserve_access_history();
            SQL);
    }

    public function down(): void
    {
        if (DB::table('tutor_invitations')->exists() || DB::table('tutor_proposals')->exists()) {
            throw new LogicException('Preserve private invitations and proposals before rollback.');
        }
        DB::unprepared('DROP TABLE tutor_hires,tutor_invitations,proposal_offers,tutor_proposals');
    }
};
