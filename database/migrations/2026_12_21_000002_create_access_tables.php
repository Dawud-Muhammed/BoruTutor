<?php

declare(strict_types=1);

use Database\Seeders\PermissionSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', static function (Blueprint $table): void {
            $table->id();
            $table->string('name', 80);
            $table->string('description', 500);
            $table->integer('version')->default(0);
            $table->timestampTz('archived_at')->nullable();
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE roles ADD CONSTRAINT role_valid CHECK (version >= 0 AND btrim(name) <> '' AND btrim(description) <> '')");
        DB::statement('CREATE UNIQUE INDEX role_name_unique ON roles (lower(btrim(name)))');

        Schema::create('permissions', static function (Blueprint $table): void {
            $table->string('code', 60)->primary();
            $table->string('group_name', 32);
            $table->string('sensitivity', 16);
            $table->jsonb('scope_types');
            $table->boolean('available')->default(false);
            $table->unique(['code', 'available'], 'permission_status_unique');
        });
        DB::statement(<<<'SQL'
            ALTER TABLE permissions ADD CONSTRAINT permission_valid CHECK (
                code ~ '^[a-z_]+\.[a-z_]+$' AND sensitivity IN ('standard','high')
                AND jsonb_typeof(scope_types) = 'array' AND jsonb_array_length(scope_types) > 0
                AND scope_types <@ '["queue","record"]'::jsonb
            )
            SQL);
        (new PermissionSeeder)->run();

        Schema::create('role_permissions', static function (Blueprint $table): void {
            $table->foreignId('role_id')->constrained('roles', indexName: 'role_permission_role_fk');
            $table->string('permission_code', 60);
            $table->boolean('available')->default(true);
            $table->primary(['role_id', 'permission_code'], 'role_permission_pk');
            $table->foreign(['permission_code', 'available'], 'role_permission_available_fk')
                ->references(['code', 'available'])->on('permissions');
            $table->index(['permission_code', 'role_id'], 'role_permission_usage');
        });
        DB::statement('ALTER TABLE role_permissions ADD CONSTRAINT role_permission_active CHECK (available)');

        Schema::create('review_queues', static function (Blueprint $table): void {
            $table->id();
            $table->string('name', 40)->unique('review_queue_unique');
        });
        DB::table('review_queues')->insert([['name' => 'A'], ['name' => 'B']]);

        Schema::create('review_records', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('queue_id')->constrained('review_queues', indexName: 'review_record_queue_fk');
            $table->string('title', 120);
            $table->foreignId('subject_id')->nullable()->constrained('users', indexName: 'review_record_subject_fk')->nullOnDelete();
            $table->foreignId('assigned_to')->nullable();
            $table->string('assignee_category', 16)->default('staff');
            $table->foreign(['assigned_to', 'assignee_category'], 'review_record_staff_fk')
                ->references(['id', 'category'])->on('users');
            $table->boolean('open')->default(true);
            $table->boolean('consent')->default(false);
            $table->integer('version')->default(0);
            $table->timestampTz('checked_at')->nullable();
            $table->index(['queue_id', 'id'], 'review_record_queue');
            $table->index('assigned_to', 'review_record_assignee');
            $table->index('subject_id', 'review_record_subject');
        });
        DB::statement(<<<'SQL'
            ALTER TABLE review_records ADD CONSTRAINT review_assignment_valid CHECK (
                assignee_category = 'staff' AND assigned_to <> subject_id AND version >= 0
            )
            SQL);

        Schema::create('staff_grants', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('staff_id');
            $table->string('category', 16)->default('staff');
            $table->foreign(['staff_id', 'category'], 'grant_staff_fk')->references(['id', 'category'])->on('users');
            $table->foreignId('role_id')->constrained('roles', indexName: 'grant_role_fk');
            $table->foreignId('queue_id')->nullable()->constrained('review_queues', indexName: 'grant_queue_fk');
            $table->foreignId('record_id')->nullable()->constrained('review_records', indexName: 'grant_record_fk');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('revoked_at')->nullable();
            $table->index(['role_id', 'staff_id'], 'grant_role_staff');
            $table->index('queue_id', 'grant_queue');
            $table->index('record_id', 'grant_record');
        });
        DB::statement(<<<'SQL'
            ALTER TABLE staff_grants ADD CONSTRAINT grant_valid CHECK (
                category = 'staff' AND num_nonnulls(queue_id, record_id) = 1
                AND (revoked_at IS NULL OR revoked_at >= created_at)
            )
            SQL);
        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX grant_active_unique ON staff_grants (staff_id, role_id, queue_id, record_id)
            NULLS NOT DISTINCT WHERE revoked_at IS NULL
            SQL);

        Schema::create('access_events', static function (Blueprint $table): void {
            $table->id();
            // Retain the event snapshot even after deletion of an ordinary Member.
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('category', 16)->nullable();
            $table->string('action', 48);
            $table->string('target', 16);
            $table->string('reference', 40)->nullable();
            $table->jsonb('before');
            $table->jsonb('after');
            $table->string('reason', 16)->nullable();
            $table->string('outcome', 16);
            $table->uuid('request_id');
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['target', 'reference', 'id'], 'access_target_history');
            $table->index(['actor_id', 'id'], 'access_actor_history');
            $table->index(['action', 'id'], 'access_action_history');
        });
        DB::statement(<<<'SQL'
            ALTER TABLE access_events ADD CONSTRAINT access_event_valid CHECK (
                category IN ('owner','staff','member') AND outcome IN ('denied','failed','success')
                AND (actor_id IS NULL) = (category IS NULL)
            )
            SQL);
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION borututor_preserve_access_history() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                RAISE EXCEPTION 'Access history is append-only';
            END;
            $$;
            CREATE TRIGGER access_history_append_only BEFORE UPDATE OR DELETE OR TRUNCATE ON access_events
            FOR EACH STATEMENT EXECUTE FUNCTION borututor_preserve_access_history();
            SQL);
    }

    public function down(): void
    {
        if (DB::table('access_events')->exists() || DB::table('roles')->exists()
            || DB::table('review_records')->exists() || DB::table('review_queues')->whereNotIn('name', ['A', 'B'])->exists()) {
            throw new LogicException('Preserve access assignments, records and history before rolling back.');
        }
        Schema::drop('access_events');
        DB::statement('DROP FUNCTION borututor_preserve_access_history()');
        Schema::drop('staff_grants');
        Schema::drop('review_records');
        Schema::drop('review_queues');
        Schema::drop('role_permissions');
        Schema::drop('permissions');
        Schema::drop('roles');
    }
};
