<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A barber's ordinary week. Absent = follows the shop, which is what every
 * barber does until somebody says otherwise.
 */
class EmployeeWeeklyHour extends Model
{
    protected $fillable = ['employee_id', 'weekday', 'is_off', 'start_time', 'end_time'];

    protected $casts = [
        'weekday' => 'integer',
        'is_off' => 'boolean',
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }
}
