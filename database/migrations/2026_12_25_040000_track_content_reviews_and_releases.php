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
        Schema::table('public_content_revisions', static function (Blueprint $table): void {
            $table->jsonb('reviews')->nullable();
        });
        DB::statement("ALTER TABLE public_content_revisions ADD CONSTRAINT reviews_object CHECK (reviews IS NULL OR (locale <> 'en' AND jsonb_typeof(reviews) = 'object'))");

        // A group records immutable published IDs, never a second copy of the editable text.
        Schema::create('content_releases', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('publisher_id')->constrained('users')->restrictOnDelete();
            $table->jsonb('previous');
            $table->jsonb('published');
            $table->unsignedBigInteger('previous_brand')->nullable();
            $table->unsignedBigInteger('published_brand')->nullable();
            $table->foreignId('reverses')->nullable()->unique()->constrained('content_releases')->restrictOnDelete();
            $table->timestampTz('created_at');
        });
        DB::statement("ALTER TABLE content_releases ADD CONSTRAINT release_set CHECK (jsonb_typeof(previous)='object' AND jsonb_typeof(published)='object' AND published <> '{}'::jsonb AND ((previous_brand IS NULL) = (published_brand IS NULL)))");
    }

    public function down(): void
    {
        if (DB::table('content_releases')->exists() || DB::table('public_content_revisions')->whereNotNull('reviews')->exists()) {
            throw new LogicException('Preserve publication history and translation reviews.');
        }
        Schema::drop('content_releases');
        Schema::table('public_content_revisions', static fn (Blueprint $table) => $table->dropColumn('reviews'));
    }
};
