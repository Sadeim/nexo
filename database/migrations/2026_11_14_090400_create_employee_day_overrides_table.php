<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One barber, one date, something different from their usual week.
 *
 * The dentist on Thursday, a late start after a flight, a day off that is
 * nobody else's business. This beats the weekly row, which beats the shop's
 * hours — and the shop's hours still cap it, so "custom" can only ever be a
 * narrower slice of a day the shop is open.
 *
 * set_by is recorded because these are edited from two places by two kinds of
 * person: a barber from the portal and Ahmed from either. When a barber finds
 * a Tuesday marked off that they did not mark, the screen has to be able to
 * say who did.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_day_overrides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('date');

            // 'off'    — not working that day at all.
            // 'custom' — working, but between these times.
            $table->enum('status', ['off', 'custom']);

            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->string('note')->nullable();

            // Polymorphic by hand rather than morphs(): the two authors live
            // on different guards (employees and admins) and neither is a
            // Laravel "user" the other could be mistaken for.
            $table->enum('set_by_type', ['employee', 'admin'])->nullable();
            $table->unsignedBigInteger('set_by_id')->nullable();

            $table->timestamps();

            // One override per barber per day — the same reason the weekly
            // table is unique per weekday.
            $table->unique(['employee_id', 'date']);

            // The roster is read a day at a time, for every barber at once.
            $table->index('date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_day_overrides');
    }
};
