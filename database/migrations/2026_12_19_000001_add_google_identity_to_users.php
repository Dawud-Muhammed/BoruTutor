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
        Schema::table('users', function (Blueprint $table): void {
            $table->char('google_id_hash', 64)->nullable()->unique('users_google_identity_unique');
        });

        DB::statement("ALTER TABLE users ADD CONSTRAINT users_google_verified_member
            CHECK (google_id_hash IS NULL OR (mobile_verified_at IS NOT NULL AND google_id_hash ~ '^[a-f0-9]{64}$'))");
    }

    public function down(): void
    {
        if (DB::table('users')->whereNotNull('google_id_hash')->exists()) {
            throw new LogicException('Disconnect Google accounts before removing this sign-in method.');
        }

        Schema::table('users', static fn (Blueprint $table) => $table->dropColumn('google_id_hash'));
    }
};
