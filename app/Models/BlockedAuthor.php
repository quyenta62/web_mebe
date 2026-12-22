<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A seller whose posts are never shown. Facebook gives no ID here, so the display name is the key. */
class BlockedAuthor extends Model
{
    protected $fillable = ['name'];
}
