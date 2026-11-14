<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One tunable row. Read it through App\Services\ShopSettings, never directly:
 * the service is what knows the defaults, the casts and the cache, and a
 * second reader is a second answer.
 */
class BookingSetting extends Model
{
    protected $fillable = ['key', 'value'];
}
