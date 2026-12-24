<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AnalyticsEvent extends Model
{
    public const PAGE_VIEW = 'page_view';
    public const CAMPAIGN_VIEW = 'campaign_view';
    public const DONATE_BUTTON_CLICK = 'donate_button_click';
    public const CHECKOUT_STARTED = 'donation_checkout_started';
    public const PROOF_SUBMITTED = 'payment_proof_submitted';
    public const DONATION_CONFIRMED = 'donation_confirmed';

    public const UPDATED_AT = null;

    protected $table = 'analytics_events';

    protected $fillable = [
        'event_type', 'visitor_id', 'session_id', 'campaign_id', 'pembayaran_id',
        'path', 'referrer_host', 'occurred_at',
    ];

    protected $casts = ['occurred_at' => 'datetime'];
}
