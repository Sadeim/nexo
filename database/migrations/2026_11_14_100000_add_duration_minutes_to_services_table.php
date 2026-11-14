<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * How long a service takes, for the price list to say so.
 *
 * DISPLAY ONLY. Booking still holds one slot per appointment, whatever this
 * says — the slot length is the shop's `slot_minutes` setting, and a
 * forty-minute fade on a twenty-minute grid is a conversation for the day the
 * shop wants variable-length appointments, not something this column does
 * quietly.
 *
 * Twenty for every existing row, as agreed: that is the shop's slot, so it is
 * the least-wrong thing to print until Ahmed sets each one in the dashboard.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->unsignedSmallInteger('duration_minutes')->default(20)->after('price');
        });
    }

    public function down(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->dropColumn('duration_minutes');
        });
    }
};
