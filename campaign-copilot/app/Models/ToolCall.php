<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ToolCall extends Model
{
    protected $guarded = [];
    protected $casts = ['arguments' => 'array', 'result' => 'array', 'is_error' => 'boolean'];
}
