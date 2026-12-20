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
        Schema::table('users', static function (Blueprint $table): void {
            $table->text('display_preferences')->nullable();
            $table->bigInteger('display_revision')->default(0);
        });
        DB::statement('ALTER TABLE users ADD CONSTRAINT users_display_revision_valid CHECK (display_revision >= 0)');
    }

    public function down(): void
    {
        if (DB::table('users')->whereNotNull('display_preferences')->orWhere('display_revision', '>', 0)->exists()) {
            throw new LogicException('Preserve saved display preferences and their revisions before rolling back.');
        }
        Schema::table('users', static fn (Blueprint $table) => $table->dropColumn('display_preferences', 'display_revision'));
    }
};
