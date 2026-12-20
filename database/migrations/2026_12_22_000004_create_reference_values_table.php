<?php

declare(strict_types=1);

use App\Queries\ReferenceData;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reference_values', static function (Blueprint $table): void {
            $table->string('code', 48)->primary();
            $table->string('group_name', 32);
            $table->boolean('active')->default(true);
        });
        DB::statement(<<<'SQL'
            ALTER TABLE reference_values
                ADD CONSTRAINT reference_code_valid CHECK (code ~ '^[a-z][a-zA-Z0-9]+$'),
                ADD CONSTRAINT reference_group_valid CHECK (group_name IN
                    ('subject', 'grade', 'teaching_language', 'method', 'area', 'accommodation', 'format'))
            SQL);
        Schema::table('users', static fn (Blueprint $table) => $table->text('accommodations')->nullable());
    }

    public function down(): void
    {
        if (DB::table('users')->whereNotNull('accommodations')->exists() ||
            DB::table('reference_values')->where('active', false)->orWhereNotIn('code', array_merge(...array_values(ReferenceData::VALUES)))->exists()) {
            throw new LogicException('Preserve saved accommodations and edited references before rolling back.');
        }
        Schema::table('users', static fn (Blueprint $table) => $table->dropColumn('accommodations'));
        Schema::drop('reference_values');
    }
};
