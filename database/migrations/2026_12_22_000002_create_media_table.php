<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('owner_id')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->unique(['public_id', 'owner_id']);
            $table->string('purpose', 40);
            $table->string('visibility', 20);
            $table->string('status', 20);
            $table->string('disk', 40);
            $table->string('storage_key')->unique();
            $table->string('mime_type', 100);
            $table->integer('byte_size');
            $table->char('sha256', 64);
            $table->integer('width');
            $table->integer('height');
            $table->timestampTz('delete_after')->nullable()->index();
            $table->timestampTz('retain_until')->nullable();
            $table->timestampsTz();
        });
        DB::statement(<<<'SQL'
            ALTER TABLE media
                ADD CONSTRAINT media_photo_format CHECK (purpose = 'profile_photo' AND visibility = 'private'
                    AND disk = 'private-media' AND mime_type = 'image/jpeg'
                    AND storage_key ~ '^photos/[a-f0-9]{48}[.]jpg$'
                    AND width = 256 AND height = 256 AND byte_size BETWEEN 1 AND 262144
                    AND sha256 ~ '^[a-f0-9]{64}$'),
                ADD CONSTRAINT media_state CHECK (status IN ('staged','active','retired','failed')
                    AND (status = 'active') = (delete_after IS NULL))
            SQL);
        DB::statement("CREATE UNIQUE INDEX media_one_active_photo ON media (owner_id) WHERE purpose = 'profile_photo' AND status = 'active'");
        Schema::table('users', function (Blueprint $table): void {
            $table->uuid('photo_uuid')->nullable();
            $table->bigInteger('photo_revision')->default(0);
            $table->foreign(['photo_uuid', 'id'], 'users_owned_photo')->references(['public_id', 'owner_id'])->on('media');
        });
        DB::statement('ALTER TABLE users ADD CONSTRAINT users_photo_revision CHECK (photo_revision >= 0)');
    }

    public function down(): void
    {
        if (DB::table('media')->exists() || DB::table('users')->where('photo_revision', '>', 0)->exists()) {
            throw new LogicException('Cannot discard media or profile photo revisions.');
        }
        Schema::table('users', function (Blueprint $table): void {
            $table->dropForeign('users_owned_photo');
            $table->dropColumn(['photo_uuid', 'photo_revision']);
        });
        Schema::drop('media');
    }
};
