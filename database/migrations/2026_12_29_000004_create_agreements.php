<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const HISTORY = ['agreement_consents', 'agreement_withdrawals', 'agreement_revisions', 'agreement_acceptances', 'agreement_responses', 'agreement_finalizations'];

    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE tutor_hires ADD CONSTRAINT agreement_parties UNIQUE(request_id,customer_id,tutor_id);
            CREATE INDEX hires_customer ON tutor_hires(customer_id,request_id);
            CREATE INDEX hires_tutor ON tutor_hires(tutor_id,request_id);

            CREATE TABLE agreement_drafts (
                request_id bigint REFERENCES tutor_hires,
                author_id bigint REFERENCES users,
                revision integer NOT NULL CHECK (revision >= 0),
                terms text NOT NULL,
                PRIMARY KEY(request_id,author_id)
            );
            CREATE TABLE agreement_consents (
                id bigserial PRIMARY KEY,
                request_id bigint NOT NULL,
                customer_id bigint NOT NULL,
                tutor_id bigint NOT NULL,
                arrangements text NOT NULL,
                created_at timestamptz NOT NULL DEFAULT clock_timestamp(),
                UNIQUE(request_id,id),
                FOREIGN KEY(request_id,customer_id,tutor_id) REFERENCES tutor_hires(request_id,customer_id,tutor_id)
            );
            CREATE TABLE agreement_withdrawals (
                consent_id bigint PRIMARY KEY REFERENCES agreement_consents,
                created_at timestamptz NOT NULL DEFAULT clock_timestamp()
            );

            -- The ordered lesson plan, allocations and future funding units are a single
            -- sealed value. No child can be appended or replaced after publication.
            CREATE TABLE agreement_revisions (
                request_id bigint NOT NULL,
                revision integer NOT NULL CHECK (revision > 0),
                edition integer NOT NULL CHECK (edition > 0 AND edition <= revision),
                replaces integer CHECK (replaces > 0 AND replaces < revision),
                previous_edition integer GENERATED ALWAYS AS (edition - 1) STORED,
                customer_id bigint NOT NULL,
                tutor_id bigint NOT NULL,
                author_id bigint NOT NULL CHECK (author_id IN (customer_id,tutor_id)),
                participation_id bigint REFERENCES participation_revisions,
                names text NOT NULL,
                consent_id bigint,
                terms jsonb NOT NULL,
                quote jsonb NOT NULL,
                total bigint GENERATED ALWAYS AS ((quote->>'total')::bigint) STORED NOT NULL,
                policy integer GENERATED ALWAYS AS ((quote#>>'{policy,version}')::integer) STORED REFERENCES tutoring_commission_policies(version),
                conditions integer GENERATED ALWAYS AS ((quote#>>'{conditions,version}')::integer) STORED NOT NULL REFERENCES agreement_conditions(version),
                destination integer GENERATED ALWAYS AS ((quote#>>'{destination,version}')::integer) STORED,
                created_at timestamptz NOT NULL DEFAULT clock_timestamp(),
                PRIMARY KEY(request_id,revision),
                UNIQUE(request_id,edition,revision),
                FOREIGN KEY(request_id,customer_id,tutor_id) REFERENCES tutor_hires(request_id,customer_id,tutor_id),
                FOREIGN KEY(request_id,consent_id) REFERENCES agreement_consents(request_id,id),
                FOREIGN KEY(tutor_id,destination) REFERENCES tutor_payout_destinations(tutor_id,version),
                CHECK ((edition=1) = (replaces IS NULL)),
                CHECK (total BETWEEN 0 AND 9007199254740991),
                CHECK ((policy IS NULL) = (total=0) AND (destination IS NULL) = (total=0)),
                CHECK ((terms->>'currency'='ETB' AND quote->>'currency'='ETB'
                    AND jsonb_array_length(terms->'lessons') BETWEEN 1 AND 128
                    AND jsonb_array_length(terms->'lessons')=jsonb_array_length(quote->'allocations')
                    AND (quote->>'commission')::bigint >= 0 AND (quote->>'net')::bigint >= 0
                    AND total=(quote->>'commission')::bigint+(quote->>'net')::bigint) IS TRUE)
            );

            -- The immutable hire identifies the person on each side. A second
            -- acceptance by that person cannot satisfy the other foreign key.
            CREATE TABLE agreement_acceptances (
                request_id bigint NOT NULL,
                revision integer NOT NULL,
                side varchar(8) NOT NULL CHECK (side IN ('customer','tutor')),
                accepted_at timestamptz NOT NULL DEFAULT clock_timestamp(),
                PRIMARY KEY(request_id,revision,side),
                FOREIGN KEY(request_id,revision) REFERENCES agreement_revisions
            );
            CREATE TABLE agreement_responses (
                request_id bigint NOT NULL,
                revision integer NOT NULL,
                side varchar(8) NOT NULL CHECK (side IN ('customer','tutor')),
                decision varchar(8) NOT NULL CHECK (decision IN ('declined','changes')),
                created_at timestamptz NOT NULL DEFAULT clock_timestamp(),
                PRIMARY KEY(request_id,revision),
                FOREIGN KEY(request_id,revision) REFERENCES agreement_revisions
            );
            CREATE TABLE agreement_finalizations (
                request_id bigint NOT NULL,
                revision integer NOT NULL,
                edition integer NOT NULL,
                customer varchar(8) GENERATED ALWAYS AS ('customer') STORED,
                tutor varchar(8) GENERATED ALWAYS AS ('tutor') STORED,
                finalized_at timestamptz NOT NULL DEFAULT clock_timestamp(),
                PRIMARY KEY(request_id,edition),
                UNIQUE(request_id,edition,revision),
                FOREIGN KEY(request_id,edition,revision) REFERENCES agreement_revisions(request_id,edition,revision),
                FOREIGN KEY(request_id,revision,customer) REFERENCES agreement_acceptances,
                FOREIGN KEY(request_id,revision,tutor) REFERENCES agreement_acceptances
            );
            -- A replacement links to the exact, mutually accepted predecessor.
            ALTER TABLE agreement_revisions ADD CONSTRAINT accepted_predecessor
                FOREIGN KEY(request_id,previous_edition,replaces) REFERENCES agreement_finalizations(request_id,edition,revision);

            CREATE OR REPLACE FUNCTION preserve_hired_requirements() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF EXISTS (SELECT FROM request_revisions v JOIN tutor_hires h
                    ON h.request_id=v.request_id AND h.request_version=v.revision WHERE v.id=NEW.revision_id) THEN
                    RAISE EXCEPTION 'Selected learner requirements are sealed';
                END IF;
                RETURN NEW;
            END;
            $$;
            CREATE TRIGGER sealed_hire BEFORE INSERT ON request_requirements FOR EACH ROW EXECUTE FUNCTION preserve_hired_requirements();
            SQL);
        foreach (self::HISTORY as $table) {
            DB::statement("CREATE TRIGGER sealed_history BEFORE UPDATE OR DELETE OR TRUNCATE ON $table
                FOR EACH STATEMENT EXECUTE FUNCTION borututor_preserve_access_history()");
        }
    }

    public function down(): void
    {
        foreach (['agreement_drafts', ...self::HISTORY] as $table) {
            if (DB::table($table)->exists()) {
                throw new LogicException('Preserve agreements, consent and acceptance history before rollback.');
            }
        }
        DB::statement('DROP TRIGGER sealed_hire ON request_requirements');
        DB::statement('DROP FUNCTION preserve_hired_requirements()');
        DB::statement('DROP TABLE agreement_drafts,'.implode(',', self::HISTORY));
        DB::statement('DROP INDEX hires_customer,hires_tutor');
        DB::statement('ALTER TABLE tutor_hires DROP CONSTRAINT agreement_parties');
    }
};
