<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FonnteMessage extends Model
{
    protected $fillable = [
        'message_id',
        'provider_state_id',
        'payment_id',
        'direction',
        'target',
        'message',
        'status',
        'state',
        'delivery_status',
        'requested_at',
        'delivered_at',
        'read_at',
        'replied_at',
        'message_type',
        'schedule',
        'url',
        'recurring',
        'source',
    ];

    protected $casts = [
        'requested_at' => 'datetime',
        'delivered_at' => 'datetime',
        'read_at' => 'datetime',
        'replied_at' => 'datetime',
    ];
}
