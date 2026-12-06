<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Campaign;
use App\Models\Campaign_Fundraiser;
use App\Models\Campaign_Fundraiser_Alias;
use App\Models\Campaign_Url_Alias;

/**
 * Everything that can be served directly at /{value}:
 * system routes, automatic campaign slugs, campaign custom URLs (current and
 * retired) and fundraiser short aliases (current and retired).
 *
 * Each source has its own unique index, but no single index spans them, so a
 * value free in one table can still shadow a link owned by another. Every
 * place that creates one of these values asks this class first.
 */
final class RootUrl
{
    public const ROUTE = 'route';
    public const CAMPAIGN_SLUG = 'campaign_slug';
    public const CAMPAIGN_URL = 'campaign_url';
    public const CAMPAIGN_OLD_URL = 'campaign_old_url';
    public const SHORT_ALIAS = 'short_alias';
    public const SHORT_ALIAS_HISTORY = 'short_alias_history';

    /**
     * Returns which kind of root URL already owns $value, or null when it is free.
     *
     * @param int|null $ignoreCampaignId   campaign that may keep its own slug / URLs
     * @param int|null $ignoreFundraiserId fundraiser that may keep its own short alias
     */
    public static function conflict(string $value, ?int $ignoreCampaignId = null, ?int $ignoreFundraiserId = null): ?string
    {
        if (in_array(strtolower($value), Campaign::reservedCustomSlugs(), true)) {
            return self::ROUTE;
        }

        $otherCampaign = fn ($query) => $query->when(
            $ignoreCampaignId !== null,
            fn ($q) => $q->where('id', '!=', $ignoreCampaignId)
        );

        if ($otherCampaign(Campaign::where('slug', $value))->exists()) {
            return self::CAMPAIGN_SLUG;
        }

        if ($otherCampaign(Campaign::where('custom_slug', $value))->exists()) {
            return self::CAMPAIGN_URL;
        }

        if (Campaign_Url_Alias::where('custom_slug', $value)
            ->when($ignoreCampaignId !== null, fn ($q) => $q->where('campaign_id', '!=', $ignoreCampaignId))
            ->exists()) {
            return self::CAMPAIGN_OLD_URL;
        }

        if (Campaign_Fundraiser::where('short_alias', $value)
            ->when($ignoreFundraiserId !== null, fn ($q) => $q->where('id', '!=', $ignoreFundraiserId))
            ->exists()) {
            return self::SHORT_ALIAS;
        }

        if (Campaign_Fundraiser_Alias::where('alias', $value)->where('alias_type', 'short')->exists()) {
            return self::SHORT_ALIAS_HISTORY;
        }

        return null;
    }
}
