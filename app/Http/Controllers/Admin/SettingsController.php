<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Gtm;
use App\Support\Settings;
use Illuminate\Http\Request;

/** Meta, GTM, Clarity and Bizmation settings. Saved values override .env. */
class SettingsController extends Controller
{
    public const EVENTS = ['PageView', 'ViewContent', 'AddToCart', 'InitiateCheckout', 'Purchase', 'ReturningVisitor', 'SectionView', 'VideoProgress', 'CTAClick', 'IncompleteOrder'];

    private const SECRETS = ['meta.access_token', 'bizmation.access_token'];

    public function edit(Settings $settings)
    {
        return view('admin.settings', ['s' => $settings, 'events' => self::EVENTS]);
    }

    /** Ready-made GTM container with the saved platform IDs: GTM → Admin → Import Container. */
    public function gtmContainer()
    {
        if (! Gtm::platforms()) {
            return redirect()->route('admin.settings.edit')->withErrors(['gtm' => 'Save at least one ID (GA4, Google Ads or TikTok) first.']);
        }

        return response()->streamDownload(
            fn () => print(json_encode(Gtm::containerExport(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)),
            'gtm-container.json', ['Content-Type' => 'application/json']
        );
    }

    public function update(Request $request, Settings $settings)
    {
        // Pasted IDs often carry spaces, lower case or the AW- prefix.
        $request->merge([
            'gtm_container_id' => strtoupper(trim((string) $request->input('gtm_container_id'))) ?: null,
            'gtm_ga4_id' => strtoupper(trim((string) $request->input('gtm_ga4_id'))) ?: null,
            'gtm_google_ads_id' => preg_replace('/^AW-/i', '', trim((string) $request->input('gtm_google_ads_id'))) ?: null,
            'gtm_google_ads_label' => trim((string) $request->input('gtm_google_ads_label')) ?: null,
            'gtm_tiktok_pixel_id' => strtoupper(trim((string) $request->input('gtm_tiktok_pixel_id'))) ?: null,
        ]);
        $v = $request->validate([
            'meta_pixel_id' => ['nullable', 'regex:/^\d{8,20}$/'],
            'meta_access_token' => ['nullable', 'string', 'max:1000'],
            'meta_test_event_code' => ['nullable', 'regex:/^[A-Za-z0-9]{3,40}$/'],
            'gtm_container_id' => ['nullable', 'required_if:gtm_enabled,1', 'regex:/^GTM-[A-Z0-9]{4,12}$/'],
            'gtm_ga4_id' => ['nullable', 'regex:/^G-[A-Z0-9]{6,14}$/'],
            'gtm_google_ads_id' => ['nullable', 'required_with:gtm_google_ads_label', 'regex:/^\d{8,12}$/'],
            'gtm_google_ads_label' => ['nullable', 'regex:/^[A-Za-z0-9_-]{8,40}$/'],
            'gtm_tiktok_pixel_id' => ['nullable', 'regex:/^[A-Z0-9]{15,30}$/'],
            'clarity_project_id' => ['nullable', 'regex:/^[a-z0-9]{6,20}$/'],
            'bizmation_access_token' => ['nullable', 'string', 'max:2000'],
            'bizmation_inventory_id' => ['nullable', 'regex:/^\d{1,12}$/'],
        ], [
            'meta_pixel_id.regex' => 'Pixel ID must be digits only.',
            'gtm_container_id.required_if' => 'Enter the GTM container ID, or turn GTM off.',
            'gtm_container_id.regex' => 'GTM container ID must look like GTM-XXXXXXX.',
            'gtm_ga4_id.regex' => 'GA4 measurement ID must look like G-XXXXXXXXXX.',
            'gtm_google_ads_id.required_with' => 'Enter the Google Ads conversion ID together with the label.',
            'gtm_google_ads_id.regex' => 'Google Ads conversion ID must look like AW-123456789.',
            'gtm_google_ads_label.regex' => 'Google Ads conversion label looks wrong (letters, digits, - and _).',
            'gtm_tiktok_pixel_id.regex' => 'TikTok Pixel ID looks wrong (capital letters and digits, about 20 characters).',
            'clarity_project_id.regex' => 'Clarity project ID looks wrong (lowercase letters and digits).',
            'bizmation_inventory_id.regex' => 'Inventory ID must be a number.',
        ]);

        $values = [
            'meta.enabled' => $request->boolean('meta_enabled'),
            'meta.browser_enabled' => $request->boolean('meta_browser_enabled'),
            'meta.server_enabled' => $request->boolean('meta_server_enabled'),
            'meta.pixel_id' => $v['meta_pixel_id'] ?? null,
            'meta.test_event_code' => $v['meta_test_event_code'] ?? null,
            'gtm.enabled' => $request->boolean('gtm_enabled'),
            'gtm.container_id' => $v['gtm_container_id'] ?? null,
            'gtm.ga4_id' => $v['gtm_ga4_id'] ?? null,
            'gtm.google_ads_id' => $v['gtm_google_ads_id'] ?? null,
            'gtm.google_ads_label' => $v['gtm_google_ads_label'] ?? null,
            'gtm.tiktok_pixel_id' => $v['gtm_tiktok_pixel_id'] ?? null,
            'clarity.enabled' => $request->boolean('clarity_enabled'),
            'clarity.project_id' => $v['clarity_project_id'] ?? null,
            'bizmation.enabled' => $request->boolean('bizmation_enabled'),
            'checkout.capture_abandoned' => $request->boolean('capture_incomplete'),
            'bizmation.inventory_id' => $v['bizmation_inventory_id'] ?? null,
        ];
        foreach (self::EVENTS as $e) {
            $values['meta.event.'.$e] = $request->boolean('event_'.$e);
        }

        // Secrets: blank = keep the saved value; "remove" checkbox clears it.
        foreach (self::SECRETS as $key) {
            $field = str_replace('.', '_', $key);
            if ($request->boolean('clear_'.$field)) {
                $values[$key] = null;
            } elseif (($v[$field] ?? '') !== '') {
                $values[$key] = trim($v[$field]);
            }
        }

        if ($request->boolean('new_tester_key')) {
            $values['tester.key'] = \Illuminate\Support\Str::random(32);
        }

        $settings->save($values);

        return redirect()->route('admin.settings.edit')->with('ok', 'Settings saved.');
    }
}
