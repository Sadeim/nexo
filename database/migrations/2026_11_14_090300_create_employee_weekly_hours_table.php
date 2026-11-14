<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A barber's ordinary week — the days they are in, and until when.
 *
 * NO ROW MEANS "follows the shop", and that is the default every barber has
 * today. The table starts empty on purpose: six barbers who have never
 * touched the screen must behave exactly as they did before it existed. Only
 * what somebody deliberately set is stored.
 *
 * The window is always read back CLAMPED inside the shop's hours for that
 * weekday (see App\Services\EmployeeAvailability), so a barber cannot open
 * the shop early or hold it open late by editing their own row.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_weekly_hours', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();

            // 0 = Sunday, matching Carbon::dayOfWeek, so no translation layer
            // sits between this column and the code that reads it.
            $table->unsignedTinyInteger('weekday');

            $table->boolean('is_off')->default(false);
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();

            $table->timestamps();

            // One answer per barber per weekday. Without this, two rows could
            // disagree and the roster would depend on insertion order.
            $table->unique(['employee_id', 'weekday']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_weekly_hours');
    }
};
