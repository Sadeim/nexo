<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One change to a POS order after it was rung up, or one override of the
 * duplicate-order lock. Append-only (see the create_pos_order_audits
 * migration for what each field means).
 */
class PosOrderAudit extends Model
{
    public const FIELD_EMPLOYEE = 'employee_id';

    public const FIELD_OVERRIDE = 'override';

    public const UPDATED_AT = null;

    protected $fillable = ['order_id', 'field', 'old_value', 'new_value', 'admin_id', 'reason'];

    protected $casts = ['created_at' => 'datetime'];

    public function order()
    {
        return $this->belongsTo(PosOrder::class, 'order_id');
    }

    public function admin()
    {
        return $this->belongsTo(Admin::class);
    }
}
