<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Participant extends Model
{
    protected $guarded = [];

    public function attendances(): HasMany { return $this->hasMany(Attendance::class); }
    public function reviews(): HasMany { return $this->hasMany(Review::class); }
    public function messageLogs(): HasMany { return $this->hasMany(MessageLog::class); }
}
