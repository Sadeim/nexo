<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Days the shop is shut that its weekly hours do not explain — Christmas, a
 * family emergency, the afternoon the boiler went.
 *
 * A closure beats everything: no slots for anybody, the date strip greys the
 * day out, and the header carries the note. It deliberately does NOT touch
 * bookings that already exist on that date; the shop rings those customers.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_closures', function (Blueprint $table) {
            $table->id();
            // Unique: a day is closed or it is not. Two rows for one date
            // would make "which note do we show?" a question with no answer.
            $table->date('date')->unique();
            $table->string('note')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_closures');
    }
};
