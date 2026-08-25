<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            // Auto-incrementing id doubles as the final, reliable tie-break
            // for "record created first" (Rule 2), since it is assigned in
            // strict insertion order by the database.
            $table->id();
            $table->string('name');
            $table->string('service_required');

            // Original arrival date/time. This never changes once set
            // (Rule 4 - the waiting-time clock never resets).
            $table->dateTime('arrival_at');

            // Original priority never changes (Rule 3). Effective priority
            // is always derived, never stored, so it can't drift out of
            // sync with the waiting-time rules.
            $table->enum('original_priority', ['normal', 'priority', 'emergency']);

            $table->enum('status', ['waiting', 'being_served', 'completed', 'cancelled'])
                ->default('waiting');

            $table->timestamps();

            $table->index(['status', 'original_priority']);
            $table->index('arrival_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
