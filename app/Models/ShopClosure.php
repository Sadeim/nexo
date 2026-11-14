<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A day the shop is shut. See the migration for why it outranks everything. */
class ShopClosure extends Model
{
    protected $fillable = ['date', 'note'];

    protected $casts = ['date' => 'date'];
}
