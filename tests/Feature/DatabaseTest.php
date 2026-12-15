<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DatabaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_required_extensions_survive_a_database_refresh(): void
    {
        $extensions = DB::table('pg_extension')->pluck('extname');

        $this->assertContains('postgis', $extensions);
        $this->assertContains('btree_gist', $extensions);
    }
}
