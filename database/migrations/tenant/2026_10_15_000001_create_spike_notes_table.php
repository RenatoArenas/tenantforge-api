<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('spike_notes', function (Blueprint $table) {
            $table->id();
            $table->string('body');
            $table->timestamps();
        });

        // Seed one row so smoke can report count > 0 after optional insert
    }

    public function down(): void
    {
        Schema::dropIfExists('spike_notes');
    }
};
