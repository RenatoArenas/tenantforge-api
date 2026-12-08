<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cases', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('title', 200);
            $table->text('description');
            $table->string('status', 32)->default('open');
            $table->string('priority', 32)->default('medium');
            $table->uuid('assignee_user_id')->nullable();
            $table->uuid('created_by');
            $table->timestampTz('closed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'priority']);
            $table->index('assignee_user_id');
            $table->index('created_at');
        });

        Schema::create('case_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('case_id');
            $table->uuid('actor_user_id')->nullable();
            $table->uuid('impersonator_id')->nullable();
            $table->string('type', 32);
            $table->string('from_value')->nullable();
            $table->string('to_value')->nullable();
            $table->text('body')->nullable();
            $table->uuid('request_id')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('case_id')->references('id')->on('cases')->cascadeOnDelete();
            $table->index(['case_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('case_events');
        Schema::dropIfExists('cases');
    }
};
