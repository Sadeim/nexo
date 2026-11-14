<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One barber, one date, something other than their usual week. */
class EmployeeDayOverride extends Model
{
    public const STATUS_OFF = 'off';
    public const STATUS_CUSTOM = 'custom';

    public const BY_EMPLOYEE = 'employee';
    public const BY_ADMIN = 'admin';

    protected $fillable = [
        'employee_id', 'date', 'status', 'start_time', 'end_time',
        'note', 'set_by_type', 'set_by_id',
    ];

    protected $casts = ['date' => 'date'];

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * "Set by Ali · Tue 3:12 PM" — resolved here rather than in a view, so
     * the dashboard and both portals cannot word it three ways.
     *
     * Returns null when nothing recorded it, which is true of anything
     * written before set_by existed.
     */
    public function getSetByLabelAttribute(): ?string
    {
        if (! $this->set_by_type || ! $this->set_by_id) {
            return null;
        }

        $who = $this->set_by_type === self::BY_ADMIN
            ? Admin::find($this->set_by_id)?->name
            : Employee::find($this->set_by_id)?->name;

        if (! $who) {
            return null;
        }

        return 'Set by '.$who.' · '.$this->updated_at?->format('D g:i A');
    }
}
