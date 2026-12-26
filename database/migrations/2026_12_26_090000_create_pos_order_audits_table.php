<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every change made to a POS order after it was rung up, and every time the
 * duplicate-order lock was overridden — who, what, from what, to what, when.
 *
 *   field = 'employee_id'  an admin moved the sale to another barber
 *                          (old_value / new_value are employee ids)
 *   field = 'override'     the tablet rang this order up inside the
 *                          duplicate-order lock with the manager PIN
 *                          (new_value 'duplicate_lock', reason 'pin',
 *                          old_value the order number that held the lock)
 *
 * Append-only: rows are written, never updated, so there is no updated_at.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_order_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('pos_orders')->cascadeOnDelete();
            $table->string('field', 50);
            $table->string('old_value')->nullable();
            $table->string('new_value')->nullable();
            $table->foreignId('admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->string('reason')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['order_id', 'field']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_order_audits');
    }
};
