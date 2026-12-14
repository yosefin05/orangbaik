<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Campaign_Fundraiser_Alias extends Model
{
    protected $table = 'campaign_fundraiser_alias';

    protected $fillable = [
        'campaign_fundraiser_id',
        'alias',
        'alias_type',
    ];

    public function fundraiser(): BelongsTo
    {
        return $this->belongsTo(Campaign_Fundraiser::class, 'campaign_fundraiser_id');
    }
}
