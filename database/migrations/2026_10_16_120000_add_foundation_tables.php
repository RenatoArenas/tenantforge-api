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
        if (Schema::getConnection()->getDriverName() === 'pgsql') {
            DB::statement('CREATE EXTENSION IF NOT EXISTS citext');
            DB::statement('ALTER TABLE users ALTER COLUMN email TYPE citext USING email::citext');
        }

        if (! Schema::hasColumn('users', 'is_platform_admin')) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('is_platform_admin')->default(false);
                $table->boolean('is_active')->default(true);
            });
        }

        $this->convertUserIdToUuid();

        Schema::table('tenants', function (Blueprint $table) {
            $table->string('name', 120)->nullable();
            $table->string('slug', 63)->nullable()->unique();
            $table->string('status', 32)->default('provisioning')->index();
            $table->text('provision_error')->nullable();
        });

        DB::table('tenants')->whereNull('slug')->update([
            'slug' => DB::raw('id'),
            'name' => DB::raw('id'),
            'status' => 'ready',
        ]);

        Schema::create('tenant_user', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('tenant_id');
            $table->uuid('user_id');
            $table->string('role', 32);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->unique(['tenant_id', 'user_id']);
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_user');
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn(['name', 'slug', 'status', 'provision_error']);
        });
    }

    private function convertUserIdToUuid(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'pgsql') {
            return;
        }

        $column = DB::selectOne(
            "select data_type from information_schema.columns where table_schema = 'public' and table_name = 'users' and column_name = 'id'"
        );

        if (! $column || ! str_contains((string) $column->data_type, 'int')) {
            return;
        }

        DB::statement('ALTER TABLE sessions DROP CONSTRAINT IF EXISTS sessions_user_id_foreign');
        DB::statement('ALTER TABLE sessions DROP COLUMN IF EXISTS user_id');
        DB::statement('ALTER TABLE sessions ADD COLUMN user_id uuid NULL');

        DB::statement('ALTER TABLE users ADD COLUMN id_uuid uuid');
        DB::statement('UPDATE users SET id_uuid = gen_random_uuid()');
        DB::statement('ALTER TABLE users DROP CONSTRAINT users_pkey');
        DB::statement('ALTER TABLE users DROP COLUMN id');
        DB::statement('ALTER TABLE users RENAME COLUMN id_uuid TO id');
        DB::statement('ALTER TABLE users ADD PRIMARY KEY (id)');
        DB::statement('ALTER TABLE users ALTER COLUMN id SET NOT NULL');
    }
};
