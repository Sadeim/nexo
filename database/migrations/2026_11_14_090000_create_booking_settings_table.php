<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The shop's booking dials, as rows rather than constants.
 *
 * Key/value on purpose. Every one of these used to be a PHP constant or an
 * env var, which meant changing the slot length was a deploy — and a deploy
 * is a thing Ahmed cannot do. A new dial is now a row and a form field, not
 * a migration and a release.
 *
 * The table may legitimately be EMPTY: App\Services\ShopSettings holds the
 * default for every key and only reads a row to override it. That is what
 * makes a fresh install, a test database and a half-filled form all behave
 * the same as the shop does today.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            // Text, not a typed column: one row holds "20" and another holds
            // a paragraph of closed_message. ShopSettings casts on the way out.
            $table->text('value')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_settings');
    }
};
