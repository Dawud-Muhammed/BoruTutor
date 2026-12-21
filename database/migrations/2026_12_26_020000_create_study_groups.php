<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE study_groups (
                id bigserial PRIMARY KEY,
                leader_id bigint NOT NULL REFERENCES member_profiles(user_id) ON DELETE RESTRICT,
                version integer NOT NULL DEFAULT 1 CHECK (version > 0),
                status varchar(8) NOT NULL DEFAULT 'active' CHECK (status IN ('active','archived')),
                name varchar(80) NOT NULL CHECK (length(trim(name)) >= 2),
                objective varchar(300) NOT NULL CHECK (length(trim(objective)) >= 10),
                subject varchar(48) NOT NULL REFERENCES reference_values(code),
                grade varchar(48) NOT NULL REFERENCES reference_values(code),
                language varchar(48) NOT NULL REFERENCES reference_values(code),
                format varchar(48) NOT NULL REFERENCES reference_values(code),
                area varchar(48) REFERENCES reference_values(code),
                accommodation varchar(48) REFERENCES reference_values(code),
                CHECK ((format = 'formatInPerson') = (area IS NOT NULL)),
                created_at timestamptz NOT NULL, updated_at timestamptz NOT NULL,
                UNIQUE (id,leader_id)
            );
            CREATE UNIQUE INDEX distinct_active_study_group ON study_groups(leader_id, lower(name)) WHERE status = 'active';

            CREATE TABLE group_invitations (
                id bigserial PRIMARY KEY,
                study_group_id bigint NOT NULL, leader_id bigint NOT NULL,
                FOREIGN KEY (study_group_id,leader_id) REFERENCES study_groups(id,leader_id) ON DELETE RESTRICT,
                user_id bigint REFERENCES member_profiles(user_id) ON DELETE SET NULL CHECK (user_id <> leader_id),
                recipient_digest char(64) NOT NULL, suffix char(4) NOT NULL CHECK (suffix ~ '^[0-9]{4}$'),
                status varchar(10) NOT NULL CHECK (status IN ('pending','accepted','declined','cancelled','expired')),
                CHECK (user_id IS NOT NULL OR status <> 'accepted'),
                expires_at timestamptz NOT NULL,
                created_at timestamptz NOT NULL, updated_at timestamptz NOT NULL,
                CHECK (status NOT IN ('accepted','declined') OR updated_at < expires_at),
                UNIQUE (id,study_group_id,user_id,status)
            );
            CREATE UNIQUE INDEX one_group_invitation_per_recipient ON group_invitations(study_group_id,recipient_digest)
                WHERE status = 'pending';
            CREATE UNIQUE INDEX one_group_invitation_per_member ON group_invitations(study_group_id,user_id)
                WHERE status = 'pending';
            CREATE INDEX group_daily_invitation_limit ON group_invitations(study_group_id,recipient_digest,created_at DESC);
            CREATE INDEX incoming_group_invitations ON group_invitations(user_id,status,id DESC);
            CREATE INDEX outgoing_group_invitations ON group_invitations(study_group_id,id DESC);

            CREATE TABLE group_memberships (
                id bigserial PRIMARY KEY,
                study_group_id bigint NOT NULL, leader_id bigint NOT NULL,
                FOREIGN KEY (study_group_id,leader_id) REFERENCES study_groups(id,leader_id) ON DELETE RESTRICT,
                user_id bigint NOT NULL REFERENCES member_profiles(user_id) ON DELETE RESTRICT,
                status varchar(8) NOT NULL CHECK (status IN ('active','removed','left')),
                group_invitation_id bigint UNIQUE,
                CHECK ((user_id = leader_id) = (group_invitation_id IS NULL)),
                CHECK (user_id <> leader_id OR status = 'active'),
                -- Only the creator can bypass this FK. Otherwise the exact invitation,
                -- group and recipient must match a permanently accepted decision.
                decision varchar(10) GENERATED ALWAYS AS ('accepted'::varchar) STORED,
                FOREIGN KEY (group_invitation_id,study_group_id,user_id,decision)
                    REFERENCES group_invitations(id,study_group_id,user_id,status) ON DELETE RESTRICT,
                creator_id bigint GENERATED ALWAYS AS (CASE WHEN user_id = leader_id THEN user_id END) STORED,
                created_at timestamptz NOT NULL, updated_at timestamptz NOT NULL,
                UNIQUE (study_group_id,creator_id)
            );
            ALTER TABLE study_groups ADD CONSTRAINT study_group_has_creator
                FOREIGN KEY (id,leader_id) REFERENCES group_memberships(study_group_id,creator_id)
                DEFERRABLE INITIALLY DEFERRED;
            CREATE UNIQUE INDEX one_active_group_membership ON group_memberships(study_group_id,user_id) WHERE status = 'active';
            CREATE INDEX member_study_groups ON group_memberships(user_id,study_group_id) WHERE status = 'active';
            CREATE INDEX group_membership_history ON group_memberships(study_group_id,updated_at DESC);

            CREATE TABLE participant_concerns (
                id bigserial PRIMARY KEY,
                group_membership_id bigint NOT NULL REFERENCES group_memberships(id) ON DELETE RESTRICT,
                category varchar(16) NOT NULL CHECK (category IN ('safety','privacy','access','other')),
                description text NOT NULL,
                submission uuid NOT NULL,
                status varchar(10) NOT NULL DEFAULT 'submitted' CHECK (status = 'submitted'),
                created_at timestamptz NOT NULL DEFAULT now(),
                UNIQUE (group_membership_id,submission)
            );

            CREATE TRIGGER protect_group BEFORE DELETE OR UPDATE OF id,leader_id,name,objective,subject,grade,language,format,area,accommodation,created_at
                ON study_groups FOR EACH STATEMENT EXECUTE FUNCTION borututor_preserve_access_history();
            CREATE TRIGGER protect_invitation BEFORE DELETE OR UPDATE OF id,study_group_id,leader_id,recipient_digest,suffix,created_at
                ON group_invitations FOR EACH STATEMENT EXECUTE FUNCTION borututor_preserve_access_history();
            CREATE TRIGGER protect_membership BEFORE DELETE OR UPDATE OF id,study_group_id,leader_id,user_id,group_invitation_id,created_at
                ON group_memberships FOR EACH STATEMENT EXECUTE FUNCTION borututor_preserve_access_history();
            CREATE TRIGGER protect_concern BEFORE DELETE OR UPDATE ON participant_concerns
                FOR EACH STATEMENT EXECUTE FUNCTION borututor_preserve_access_history();
            -- An unsolicited invitation must never prevent account deletion.
            -- Only the cascading profile deletion may detach its recipient.
            CREATE TRIGGER protect_recipient BEFORE UPDATE OF user_id ON group_invitations
                FOR EACH ROW WHEN (pg_trigger_depth() = 0 OR NEW.user_id IS NOT NULL OR OLD.status = 'accepted')
                EXECUTE FUNCTION borututor_preserve_access_history();
            CREATE TRIGGER final_invitation BEFORE UPDATE OF status,expires_at,updated_at ON group_invitations
                FOR EACH ROW WHEN (OLD.status <> 'pending') EXECUTE FUNCTION borututor_preserve_access_history();
            CREATE TRIGGER final_membership BEFORE UPDATE ON group_memberships
                FOR EACH ROW WHEN (OLD.status <> 'active') EXECUTE FUNCTION borututor_preserve_access_history();
            CREATE TRIGGER final_group BEFORE UPDATE ON study_groups
                FOR EACH ROW WHEN (OLD.status <> 'active') EXECUTE FUNCTION borututor_preserve_access_history();
            SQL);
    }

    public function down(): void
    {
        if (DB::table('study_groups')->exists()) {
            throw new LogicException('Preserve membership and private reports before rollback.');
        }
        DB::statement('DROP TABLE participant_concerns, group_memberships, group_invitations, study_groups');
    }
};
