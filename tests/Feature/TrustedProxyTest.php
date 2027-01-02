<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class TrustedProxyTest extends TestCase
{
    private function ipSeen(): string
    {
        Route::get('/_ip', fn () => request()->ip());

        return $this->withServerVariables(['REMOTE_ADDR' => '172.70.1.1', 'HTTP_X_FORWARDED_FOR' => '103.10.20.30'])
            ->get('/_ip')->getContent();
    }

    public function test_visitor_ip_is_used_behind_a_trusted_proxy(): void
    {
        config(['trustedproxy.proxies' => '*']);
        $this->assertSame('103.10.20.30', $this->ipSeen());
    }

    public function test_cloudflare_is_trusted_by_default_but_other_senders_are_not(): void
    {
        $this->assertSame('103.10.20.30', $this->ipSeen());

        $seen = $this->withServerVariables(['REMOTE_ADDR' => '8.8.8.8', 'HTTP_X_FORWARDED_FOR' => '103.10.20.30'])->get('/_ip')->getContent();
        $this->assertSame('8.8.8.8', $seen);
    }

    public function test_forwarded_header_is_ignored_without_trusted_proxies(): void
    {
        config(['trustedproxy.proxies' => null]);
        $this->assertSame('172.70.1.1', $this->ipSeen());
    }
}
