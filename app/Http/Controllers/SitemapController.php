<?php

namespace App\Http\Controllers;

use App\Models\Berita;
use App\Models\Campaign;
use Illuminate\Http\Response;

class SitemapController extends Controller
{
    public function __invoke(): Response
    {
        $staticUrls = [
            ['loc' => route('home'), 'changefreq' => 'daily', 'priority' => '1.0'],
            ['loc' => route('donasi'), 'changefreq' => 'hourly', 'priority' => '0.9'],
            ['loc' => route('berita.index'), 'changefreq' => 'daily', 'priority' => '0.8'],
            ['loc' => route('tentang'), 'changefreq' => 'monthly', 'priority' => '0.6'],
            ['loc' => route('syarat.ketentuan'), 'changefreq' => 'yearly', 'priority' => '0.3'],
            ['loc' => route('pusat.bantuan'), 'changefreq' => 'monthly', 'priority' => '0.4'],
            ['loc' => route('kalkulator.index'), 'changefreq' => 'monthly', 'priority' => '0.5'],
        ];

        $campaigns = Campaign::query()
            ->where('publication_status', 'published')
            ->where('is_active', true)
            // Keep sitemap eligibility aligned with CampaignController::show().
            // A campaign must be active and pass the same public approval gate
            // used by the public detail route.
            ->where(function ($query) {
                $query->where('campaign_type', 'regular')
                    ->orWhere('approval_status', 'approved')
                    ->orWhereNull('approval_status');
            })
            ->get(['slug', 'custom_slug', 'updated_at'])
            ->map(fn (Campaign $campaign) => [
                'loc' => $campaign->public_url,
                'lastmod' => $campaign->updated_at,
                'changefreq' => 'daily',
                'priority' => '0.8',
            ]);

        $news = Berita::query()
            ->where('publication_status', 'published')
            ->latest()
            ->get(['slug', 'custom_slug', 'updated_at'])
            ->map(fn (Berita $berita) => [
                'loc' => route('berita.show', $berita->custom_slug ?: $berita->slug),
                'lastmod' => $berita->updated_at,
                'changefreq' => 'weekly',
                'priority' => '0.7',
            ]);

        return response()
            ->view('sitemap', [
                'urls' => collect($staticUrls)->concat($campaigns)->concat($news),
            ])
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }
}
