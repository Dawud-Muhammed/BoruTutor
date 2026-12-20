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
        Schema::table('users', static fn (Blueprint $table) => $table->string('locale', 2)->nullable());
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_locale_allowed CHECK (locale IN ('en', 'am', 'om', 'ti', 'so', 'aa'))");
    }

    public function down(): void
    {
        if (DB::table('users')->whereNotNull('locale')->exists()) {
            throw new LogicException('Preserve saved language preferences before removing this column.');
        }
        Schema::table('users', static fn (Blueprint $table) => $table->dropColumn('locale'));
    }
};
