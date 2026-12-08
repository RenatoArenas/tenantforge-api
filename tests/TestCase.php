<?php

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    public function refreshDatabase(): void
    {
        $this->dropTenantSchemas();
        $this->artisan('migrate:fresh', $this->migrateFreshUsing());
    }

    protected function tearDown(): void
    {
        Cache::flush();
        parent::tearDown();
    }

    private function dropTenantSchemas(): void
    {
        if (config('database.default') !== 'pgsql') {
            return;
        }

        try {
            $rows = DB::select("select schema_name from information_schema.schemata where schema_name like 'tenant\\_%'");
            foreach ($rows as $row) {
                $schema = str_replace('"', '""', (string) $row->schema_name);
                DB::statement('DROP SCHEMA IF EXISTS "'.$schema.'" CASCADE');
            }
        } catch (Throwable) {
            // Testing database may not exist yet on the first call.
        }
    }
}
