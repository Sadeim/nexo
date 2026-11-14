<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who chose this barber: the customer, or the shop?
 *
 * barber_id has never been able to say. A booking that names Eddie might be a
 * customer who asked for Eddie or a manager who handed Eddie an unassigned
 * walk-up an hour later, and the two mean different things to the barber
 * reading them — the second is news.
 *
 * NULL for every booking taken before this column existed, and for every
 * booking that still means "any available barber".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->enum('assigned_by', ['customer', 'manager'])
                ->nullable()
                ->after('barber_id');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn('assigned_by');
        });
    }
};
