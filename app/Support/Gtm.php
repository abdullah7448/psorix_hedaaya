<?php

namespace App\Support;

use App\Models\Order;
use Illuminate\Http\Request;

/**
 * Google Tag Manager. Runs beside the Meta Pixel / Conversions API and shares nothing with it:
 * no Meta tag is in the container and switching either one off never affects the other.
 *
 * The site only fills window.dataLayer (GA4 e-commerce names). Where the data goes (GA4, Google Ads / YouTube,
 * TikTok, ...) is set up inside GTM.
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

    /**
     * dataLayer message for a new order. Name and phone are sent only as SHA-256 hashes, in the format
     * Google enhanced conversions and TikTok advanced matching expect (phone in E.164, names in lower case).
     */
    public static function purchase(Order $order): array
    {
        $order->loadMissing('items.product.category');
        $items = $order->items->map(fn ($i) => array_filter([
            'item_id' => $i->product?->contentId() ?? (string) $i->product_id,
            'item_name' => $i->product_name,
            'item_category' => $i->product?->category?->name,
            'price' => (float) $i->unit_price,
            'quantity' => (int) $i->quantity,
        ], fn ($v) => $v !== null))->values();
        $value = (float) $order->total;
        $currency = setting('store.currency', 'BDT');

        return [
            'event' => 'purchase',
            'event_id' => 'purchase.'.$order->order_number,
            // Same data in two shapes: "ecommerce" for GA4 / Google Ads, the plain keys for TikTok and others.
            'ecommerce' => [
                'transaction_id' => $order->order_number,
                'currency' => $currency,
                'value' => $value,
                'shipping' => (float) $order->delivery_charge,
                'items' => $items->all(),
            ],
            'transaction_id' => $order->order_number,
            'value' => $value,
            'currency' => $currency,
            'content_type' => 'product',
            'contents' => $items->map(fn ($i) => [
                'content_id' => $i['item_id'], 'content_name' => $i['item_name'], 'content_type' => 'product',
                'price' => $i['price'], 'quantity' => $i['quantity'],
            ])->all(),
            'new_customer' => ! Order::where('customer_phone', $order->customer_phone)->where('id', '<', $order->id)->exists(),
            'visitor_id' => $order->visitor_id,
            'user_data' => self::userData($order),
        ];
    }

    private static function userData(Order $order): array
    {
        $hash = fn (?string $v) => $v === null || $v === '' ? null : hash('sha256', $v);
        $phone = Phone::normalize($order->customer_phone);
        $name = preg_split('/\s+/u', mb_strtolower(trim((string) $order->customer_name)), -1, PREG_SPLIT_NO_EMPTY);

        return array_filter([
            'sha256_phone_number' => $phone ? $hash('+88'.$phone) : null,
            'sha256_external_id' => $hash($order->visitor_id),
            'address' => array_filter([
                'sha256_first_name' => $hash($name[0] ?? null),
                'sha256_last_name' => count($name) > 1 ? $hash(end($name)) : null,
                'country' => strtoupper((string) setting('store.country_code', 'bd')),
            ]),
        ]);
    }
}
