<?php

namespace App\Http\Controllers;

use App\Models\AnalyticsEvent;
use App\Models\Campaign;
use App\Services\Analytics\AnalyticsRecorder;
use Illuminate\Http\Request;

/**
 * Endpoint beacon browser. HANYA menerima event yang memang berasal dari browser
 * (donate_button_click). Event pembayaran dicatat server-side oleh observer dan
 * tidak pernah bisa diklaim lewat endpoint ini.
 */
class AnalyticsEventController extends Controller
{
    public function store(Request $request, AnalyticsRecorder $recorder)
    {
        $data = $request->validate([
            'event' => 'required|in:' . AnalyticsEvent::DONATE_BUTTON_CLICK,
            'campaign' => 'required|string|max:191',
        ]);

        if ($recorder->shouldIgnore($request)) {
            return response()->noContent();
        }

        // Campaign harus ada & publik; slug tidak dikenal diabaikan diam-diam (bukan error) agar tidak jadi oracle.
        $campaignId = Campaign::query()
            ->where(fn ($q) => $q->where('slug', $data['campaign'])->orWhere('custom_slug', $data['campaign']))
            ->value('id');

        if ($campaignId) {
            $recorder->record(AnalyticsEvent::DONATE_BUTTON_CLICK, $recorder->identity($request) + [
                'campaign_id' => $campaignId,
                'path' => $recorder->cleanPath($request),
            ]);
        }

        return response()->noContent();
    }
}
