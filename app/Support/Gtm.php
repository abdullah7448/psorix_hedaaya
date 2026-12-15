<?php

namespace App\Support;

use App\Models\Order;
use Illuminate\Http\Request;

/**
 * Google Tag Manager. Runs beside the Meta Pixel / Conversions API and shares nothing with it:
 * no Meta tag is in the container and switching either one off never affects the other.
 *
 * The site only fills window.dataLayer (GA4 e-commerce names). What is sent to GA4, Google Ads (YouTube)
 * and TikTok is decided by the tags in the GTM container; containerExport() builds a ready-made one.
 */
class Gtm
{
    public const EVENTS = ['view_item', 'add_to_cart', 'begin_checkout', 'purchase'];
    public const EXTRA_EVENTS = ['section_view', 'video_progress', 'cta_click', 'contact_click', 'returning_visitor'];

    /** Container ID to load for this visitor, or null (off, not configured, or no consent). */
    public static function id(Request $request): ?string
    {
        $id = (string) setting('gtm.container_id', '');

        return app(Settings::class)->bool('gtm.enabled') && $id !== '' && Consent::allowsMarketing($request) ? $id : null;
    }

    /** dataLayer message for a new order. The phone is sent only as a SHA-256 hash (E.164, as Google and TikTok require). */
    public static function purchase(Order $order): array
    {
        $order->loadMissing('items.product.category');
        $phone = Phone::normalize($order->customer_phone);

        return [
            'event' => 'purchase',
            'event_id' => 'purchase.'.$order->order_number,
            'ecommerce' => [
                'transaction_id' => $order->order_number,
                'currency' => setting('store.currency', 'BDT'),
                'value' => (float) $order->total,
                'shipping' => (float) $order->delivery_charge,
                'items' => $order->items->map(fn ($i) => array_filter([
                    'item_id' => $i->product?->contentId() ?? (string) $i->product_id,
                    'item_name' => $i->product_name,
                    'item_category' => $i->product?->category?->name,
                    'price' => (float) $i->unit_price,
                    'quantity' => (int) $i->quantity,
                ], fn ($v) => $v !== null))->values()->all(),
            ],
            'user_data' => $phone ? ['sha256_phone_number' => hash('sha256', '+88'.$phone)] : null,
        ];
    }

    /** IDs saved for the ready-made container. */
    public static function platforms(): array
    {
        return array_filter([
            'ga4' => (string) setting('gtm.ga4_id', ''),
            'ads' => (string) setting('gtm.google_ads_id', ''),
            'tiktok' => (string) setting('gtm.tiktok_pixel_id', ''),
        ]);
    }

    /** GTM container file (Admin → Import Container) with tags for every platform whose ID is saved. */
    public static function containerExport(): array
    {
        $ids = self::platforms();
        $base = ['accountId' => '0', 'containerId' => '0'];
        $t = fn (string $key, string $value) => ['type' => 'TEMPLATE', 'key' => $key, 'value' => $value];
        $b = fn (string $key, bool $value) => ['type' => 'BOOLEAN', 'key' => $key, 'value' => $value ? 'true' : 'false'];
        $table = fn (string $key, array $rows) => ['type' => 'LIST', 'key' => $key, 'list' => array_map(
            fn ($name, $value) => ['type' => 'MAP', 'map' => [$t('parameter', $name), $t('parameterValue', $value)]], array_keys($rows), $rows
        )];

        // ---- variables and triggers
        $variables = $triggers = $tags = $trigger = [];
        foreach (['event_id', 'page_location', 'ecommerce', 'ecommerce.value', 'ecommerce.currency', 'ecommerce.transaction_id',
            'user_data', 'section', 'video_id', 'percent', 'button', 'method'] as $i => $name) {
            $variables[] = $base + ['variableId' => (string) ($i + 1), 'name' => 'DL - '.$name, 'type' => 'v', 'parameter' => [
                ['type' => 'INTEGER', 'key' => 'dataLayerVersion', 'value' => '2'], $b('setDefaultValue', false), $t('name', $name),
            ]];
        }
        foreach ([...self::EVENTS, ...self::EXTRA_EVENTS] as $i => $event) {
            $trigger[$event] = (string) ($i + 101);
            $triggers[] = $base + ['triggerId' => $trigger[$event], 'name' => 'Event - '.$event, 'type' => 'CUSTOM_EVENT', 'customEventFilter' => [
                ['type' => 'EQUALS', 'parameter' => [$t('arg0', '{{_event}}'), $t('arg1', $event)]],
            ]];
        }
        $allPages = '2147479553'; // GTM's built-in "All Pages" trigger
        $initialization = '2147479573'; // GTM's built-in "Initialization - All Pages" trigger

        $add = function (string $name, string $type, array $parameter, array $firing) use (&$tags, $base) {
            $tags[] = $base + ['tagId' => (string) (count($tags) + 201), 'name' => $name, 'type' => $type, 'parameter' => $parameter,
                'firingTriggerId' => $firing, 'tagFiringOption' => 'ONCE_PER_EVENT'];
        };

        // ---- tags
        if (isset($ids['ga4'])) {
            $add('GA4 - Google tag', 'googtag', [$t('tagId', $ids['ga4']), $table('configSettingsTable', ['page_location' => '{{DL - page_location}}'])], [$initialization]);
            $add('GA4 - Ecommerce events', 'gaawe', [
                $b('sendEcommerceData', true), $t('getEcommerceDataFrom', 'dataLayer'),
                $t('eventName', '{{Event}}'), $t('measurementIdOverride', $ids['ga4']),
            ], array_map(fn ($e) => $trigger[$e], self::EVENTS));
            $add('GA4 - Behaviour events', 'gaawe', [
                $b('sendEcommerceData', false),
                $table('eventSettingsTable', ['section' => '{{DL - section}}', 'video_id' => '{{DL - video_id}}', 'percent' => '{{DL - percent}}',
                    'button' => '{{DL - button}}', 'method' => '{{DL - method}}']),
                $t('eventName', '{{Event}}'), $t('measurementIdOverride', $ids['ga4']),
            ], array_map(fn ($e) => $trigger[$e], self::EXTRA_EVENTS));
        }
        if (isset($ids['ads'])) {
            // Loads on every page: keeps the ad click ID and builds remarketing audiences (Search, Display, YouTube).
            $add('Google Ads - Google tag', 'googtag', [$t('tagId', 'AW-'.$ids['ads'])], [$initialization]);
            if (($label = (string) setting('gtm.google_ads_label', '')) !== '') {
                $add('Google Ads - Purchase conversion', 'awct', [
                    $b('enableConversionLinker', true), $t('conversionCookiePrefix', '_gcl'),
                    $t('conversionId', $ids['ads']), $t('conversionLabel', $label),
                    $t('conversionValue', '{{DL - ecommerce.value}}'), $t('currencyCode', '{{DL - ecommerce.currency}}'),
                    $t('orderId', '{{DL - ecommerce.transaction_id}}'),
                ], [$trigger['purchase']]);
            }
        }
        if (isset($ids['tiktok'])) {
            $html = str_replace('__PIXEL_ID__', $ids['tiktok'], (string) file_get_contents(resource_path('gtm/tiktok.html')));
            $add('TikTok Pixel', 'html', [$t('html', $html), $b('supportDocumentWrite', false)],
                [$allPages, ...array_map(fn ($e) => $trigger[$e], self::EVENTS)]);
        }

        return [
            'exportFormatVersion' => 2,
            'exportTime' => now()->utc()->format('Y-m-d H:i:s'),
            'containerVersion' => [
                'path' => 'accounts/0/containers/0/versions/0', 'accountId' => '0', 'containerId' => '0', 'containerVersionId' => '0',
                'container' => [
                    'path' => 'accounts/0/containers/0', 'accountId' => '0', 'containerId' => '0',
                    'name' => (string) setting('store.name'), 'publicId' => (string) setting('gtm.container_id', ''), 'usageContext' => ['WEB'],
                ],
                'tag' => $tags,
                'trigger' => $triggers,
                'variable' => $variables,
                'builtInVariable' => [$base + ['type' => 'EVENT', 'name' => 'Event'], $base + ['type' => 'PAGE_URL', 'name' => 'Page URL']],
            ],
        ];
    }
}
