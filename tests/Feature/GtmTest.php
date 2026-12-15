<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Setting;
use App\Models\TrackingEvent;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GtmTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(['graph.facebook.com/*' => Http::response(['events_received' => 1], 200)]);
    }

    private function enableGtm(array $extra = []): void
    {
        $this->settings($extra + ['gtm.enabled' => true, 'gtm.container_id' => 'GTM-ABC1234']);
    }

    private function actingAsAdmin(): void
    {
        $u = User::factory()->create();
        $u->forceFill(['is_admin' => true])->save();
        $this->actingAs($u);
    }

    private function purchaseFrom(string $html): ?array
    {
        return preg_match('~dataLayer\.push\((\{"event":"purchase".*?\})\);\n~s', $html, $m) ? json_decode($m[1], true) : null;
    }

    public function test_nothing_is_loaded_while_gtm_is_off(): void
    {
        $this->seedStore();
        $this->settings(['gtm.container_id' => 'GTM-ABC1234']);
        $this->get('/')->assertOk()->assertDontSee('googletagmanager', false)->assertDontSee('js/gtm.js', false);
    }

    public function test_gtm_loads_on_store_pages_with_meta_off_and_never_in_admin(): void
    {
        $this->seedStore();
        $this->enableGtm();
        $this->get('/')->assertOk()->assertSee('googletagmanager.com/gtm.js', false)->assertSee('"GTM-ABC1234"', false)
            ->assertSee('ns.html?id=GTM-ABC1234', false)->assertSee('js/gtm.js', false)->assertSee('"pixelId":null', false);
        $this->get('/page/privacy')->assertOk()->assertSee('GTM-ABC1234', false);
        $this->actingAsAdmin();
        $this->get('/admin/orders')->assertOk()->assertDontSee('googletagmanager', false);
    }

    public function test_consent_is_respected(): void
    {
        $this->seedStore();
        $this->enableGtm(['consent.mode' => 'opt_in']);
        $this->get('/')->assertOk()->assertDontSee('googletagmanager', false);
    }

    public function test_purchase_is_sent_once_with_order_data_and_hashed_phone(): void
    {
        $p = $this->seedStore();
        $this->enableGtm();
        $url = $this->postJson('/checkout', $this->checkoutPayload($p))->assertOk()->json('redirect');
        $order = Order::sole();

        $html = $this->get($url)->assertOk()->getContent();
        $e = $this->purchaseFrom($html);
        $this->assertSame($order->order_number, $e['ecommerce']['transaction_id']);
        $this->assertEquals(1190, $e['ecommerce']['value']);
        $this->assertSame('BDT', $e['ecommerce']['currency']);
        $this->assertSame('HSCC', $e['ecommerce']['items'][0]['item_id']);
        $this->assertSame(hash('sha256', '+8801712345678'), $e['user_data']['sha256_phone_number']);
        $this->assertStringNotContainsString('Rahim', json_encode($e));
        $this->assertStringNotContainsString('01712345678', json_encode($e));
        // analytics gets a clean address, not the private invoice link
        $this->assertStringContainsString('page_location: "'.url('/order/complete').'"', $html);
        // GTM must be started before the purchase message
        $this->assertLessThan(strpos($html, '"event":"purchase"'), strpos($html, 'gtm.start'));

        $this->assertNull($this->purchaseFrom($this->get($url)->assertOk()->getContent()));
    }

    public function test_meta_purchase_is_the_same_with_gtm_on_or_off(): void
    {
        $p = $this->seedStore();
        $this->enableMeta();
        $pixel = [];
        foreach ([false, true] as $i => $gtm) {
            $this->enableGtm(['gtm.enabled' => $gtm]);
            $url = $this->postJson('/checkout', $this->checkoutPayload($p, ['phone' => '0171234567'.$i]))->assertOk()->json('redirect');
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertSame($gtm, $this->purchaseFrom($html) !== null);
            $this->assertSame(1, substr_count($html, "fbq('track', 'Purchase'"));
            preg_match('~"params":(\{.*?\}),"advancedMatching"~', $html, $m);
            $pixel[] = $m[1];
            $this->app['auth']->forgetGuards();
            $this->defaultCookies = [];
        }
        $this->assertSame($pixel[0], $pixel[1]);
        $this->assertSame(2, TrackingEvent::where('event_name', 'Purchase')->where('browser_sent', true)->count());
    }

    public function test_settings_are_saved_cleaned_and_validated(): void
    {
        $this->seedStore();
        $this->actingAsAdmin();
        $this->get('/admin/settings')->assertOk()->assertSee('Google Tag Manager')->assertDontSee('Download GTM setup file');

        $this->put('/admin/settings', ['gtm_enabled' => '1'])->assertSessionHasErrors('gtm_container_id');
        $this->put('/admin/settings', ['gtm_container_id' => 'UA-1', 'gtm_ga4_id' => 'x', 'gtm_tiktok_pixel_id' => '1', 'gtm_google_ads_label' => 'abcdefgh12'])
            ->assertSessionHasErrors(['gtm_container_id', 'gtm_ga4_id', 'gtm_tiktok_pixel_id', 'gtm_google_ads_id']);
        $this->assertSame(0, Setting::count());

        $this->put('/admin/settings', [
            'gtm_enabled' => '1', 'gtm_container_id' => ' gtm-abc1234 ', 'gtm_google_ads_id' => 'AW-123456789', 'gtm_google_ads_label' => 'AbC-D_efG12',
        ])->assertSessionHasNoErrors();
        $s = new Settings;
        $this->assertSame('GTM-ABC1234', $s->get('gtm.container_id'));
        $this->assertSame('123456789', $s->get('gtm.google_ads_id'));
        $this->get('/admin/settings')->assertSee('Download GTM setup file');
    }

    public function test_container_file_has_tags_only_for_saved_platforms(): void
    {
        $this->seedStore();
        $this->get('/admin/settings/gtm-container')->assertRedirect('/admin/login');
        $this->actingAsAdmin();
        $this->get('/admin/settings/gtm-container')->assertRedirect('/admin/settings')->assertSessionHasErrors('gtm');

        $this->enableGtm(['gtm.tiktok_pixel_id' => 'C4ABCDEFGHIJKLMNOPQR']);
        $v = json_decode($this->get('/admin/settings/gtm-container')->assertOk()->streamedContent(), true)['containerVersion'];
        $this->assertSame(['TikTok Pixel'], array_column($v['tag'], 'name'));

        $this->enableGtm(['gtm.ga4_id' => 'G-ABCDEFG123', 'gtm.google_ads_id' => '123456789', 'gtm.google_ads_label' => 'AbC-D_efG12']);
        $json = $this->get('/admin/settings/gtm-container')->assertOk()->streamedContent();
        $v = json_decode($json, true)['containerVersion'];
        $this->assertCount(6, $v['tag']);
        $this->assertStringNotContainsString('__PIXEL_ID__', $json);
        $this->assertStringNotContainsString('fbq', $json);

        // every trigger and variable a tag refers to exists in the file
        $triggers = [...array_column($v['trigger'], 'triggerId'), '2147479553', '2147479573'];
        foreach ($v['tag'] as $tag) {
            $this->assertSame([], array_diff($tag['firingTriggerId'], $triggers), $tag['name']);
        }
        preg_match_all('~\{\{([^}_][^}]*)\}\}~', $json, $m);
        $this->assertSame([], array_diff($m[1], [...array_column($v['variable'], 'name'), 'Event']));
    }
}
