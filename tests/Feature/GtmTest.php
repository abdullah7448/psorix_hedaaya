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
        $this->assertSame(hash('sha256', 'md'), $e['user_data']['address']['sha256_first_name']);
        $this->assertSame(hash('sha256', 'uddin'), $e['user_data']['address']['sha256_last_name']);
        $this->assertSame('BD', $e['user_data']['address']['country']);
        $this->assertTrue($e['new_customer']);
        // plain keys (TikTok format) carry the same order
        $this->assertSame($order->order_number, $e['transaction_id']);
        $this->assertEquals(1190, $e['value']);
        $this->assertSame('HSCC', $e['contents'][0]['content_id']);
        $this->assertStringContainsString('page_type: "order_complete"', $html);
        $this->assertStringNotContainsStringIgnoringCase('rahim', json_encode($e));
        $this->assertStringNotContainsString('01712345678', json_encode($e));
        // analytics gets a clean address, not the private invoice link
        $this->assertStringContainsString('page_location: "'.url('/order/complete').'"', $html);
        // GTM must be started before the purchase message
        $this->assertLessThan(strpos($html, '"event":"purchase"'), strpos($html, 'gtm.start'));

        $this->assertNull($this->purchaseFrom($this->get($url)->assertOk()->getContent()));
    }

    public function test_repeat_customer_is_not_marked_new(): void
    {
        $p = $this->seedStore();
        $this->enableGtm(['tester.key' => 'k1']);
        $this->postJson('/checkout', $this->checkoutPayload($p))->assertOk();
        $first = Order::sole();
        $second = $first->replicate(['order_number', 'public_token', 'idempotency_key', 'purchase_event_id']);
        $second->forceFill(['order_number' => 'HDTEST2', 'public_token' => str_repeat('b', 48), 'idempotency_key' => 'k-2', 'purchase_event_id' => 'purchase.test-2'])->save();

        $this->assertTrue(\App\Support\Gtm::purchase($first)['new_customer']);
        $this->assertFalse(\App\Support\Gtm::purchase($second)['new_customer']);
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

    public function test_settings_need_only_a_valid_container_id(): void
    {
        $this->seedStore();
        $this->actingAsAdmin();
        $this->get('/admin/settings')->assertOk()->assertSee('Google Tag Manager')->assertSee('begin_checkout');

        $this->put('/admin/settings', ['gtm_enabled' => '1'])->assertSessionHasErrors('gtm_container_id');
        $this->put('/admin/settings', ['gtm_container_id' => 'UA-1'])->assertSessionHasErrors('gtm_container_id');
        $this->assertSame(0, Setting::count());

        $this->put('/admin/settings', ['gtm_enabled' => '1', 'gtm_container_id' => ' gtm-abc1234 '])->assertSessionHasNoErrors();
        $this->assertSame('GTM-ABC1234', (new Settings)->get('gtm.container_id'));
        $this->get('/')->assertOk()->assertSee('"GTM-ABC1234"', false);
    }
}
