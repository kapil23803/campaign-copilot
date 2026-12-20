<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Campaign extends Model
{
    public const DRAFT = 'draft';
    public const APPROVED = 'approved';
    public const SENT = 'sent';

    protected $guarded = [];
    protected $casts = ['approved_at' => 'datetime', 'sent_at' => 'datetime'];

    public function recipients(): BelongsToMany
    {
        return $this->belongsToMany(Participant::class, 'campaign_recipients');
    }

    public function messageLogs(): HasMany { return $this->hasMany(MessageLog::class); }
}
