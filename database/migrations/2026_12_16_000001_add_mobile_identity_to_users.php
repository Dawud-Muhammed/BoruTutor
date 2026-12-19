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
            $table->string('email')->nullable()->change();
            $table->string('mobile', 13)->nullable()->unique('users_mobile_unique');
            $table->timestamp('mobile_verified_at')->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->integer('session_version')->default(0);
        });
        DB::statement(<<<'SQL'
            ALTER TABLE users
              ADD CONSTRAINT users_mobile_canonical CHECK (mobile ~ '^\+251[79][0-9]{8}$'),
              ADD CONSTRAINT users_verified_mobile_present CHECK (mobile_verified_at IS NULL OR mobile IS NOT NULL),
              ADD CONSTRAINT users_session_version_valid CHECK (session_version >= 0)
        SQL);
    }

    public function down(): void
    {
        if (DB::table('users')->whereNull('email')->orWhereNotNull('mobile')
            ->orWhereNotNull('suspended_at')->orWhere('session_version', '>', 0)->exists()) {
            throw new LogicException('The starter schema cannot represent current account data.');
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['mobile', 'mobile_verified_at', 'suspended_at', 'session_version']);
            $table->string('email')->nullable(false)->change();
        });
    }
};
