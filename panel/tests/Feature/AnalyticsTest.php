<?php

namespace Tests\Feature;

use App\Support\Analytics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** GA4 and the Meta Pixel report the page's address, so pages with a secret in it never load them. */
class AnalyticsTest extends TestCase
{
    use RefreshDatabase;

    public static function secretPages(): array
    {
        $token = str_repeat('aB3', 20);
        $contacts = "/account/contacts?verify_token={$token}";

        return [
            'client password reset' => ["/reset-password/{$token}?email=a%40example.com"],
            'admin password reset' => ["/admin/reset-password/{$token}?email=a%40example.com"],
            'contact verification' => [$contacts],
            'sign-in on the way to it' => ['/login?redirect='.rawurlencode($contacts)],
            'encoded twice' => ['/login?redirect='.rawurlencode('/register?redirect='.rawurlencode($contacts))],
            'sign-in on the way to a pay link' => ['/login?redirect='.rawurlencode('/pay/'.substr($token, 0, 40))],
            'admin area' => ['/admin/clients/5'],
            'admin home' => ['/admin'],
        ];
    }

    #[DataProvider('secretPages')]
    public function test_a_page_with_a_secret_loads_no_tags(string $url): void
    {
        $response = $this->get($url)->assertOk();
        $this->assertDoesNotMatchRegularExpression('/googletagmanager|google-analytics|facebook/', $response->headers->get('Content-Security-Policy'));
        $response
            ->assertDontSee('googletagmanager.com')
            ->assertDontSee('facebook')
            ->assertDontSee('analyticsIds')
            ->assertSee('<meta name="referrer" content="strict-origin">', false);
    }

    public function test_a_pay_link_only_gives_the_ids_for_a_cleaned_purchase(): void
    {
        $response = $this->get('/pay/'.Str::random(40).'?payment=success')->assertOk();
        $csp = $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString('https://www.googletagmanager.com', $csp);
        $this->assertStringNotContainsString('facebook', $csp);
        $this->assertInlineScriptsMayRun($response);
        $response
            ->assertDontSee('googletagmanager.com')
            ->assertDontSee('facebook')
            ->assertSee('analyticsIds')
            ->assertSee(Analytics::GA4_ID)
            ->assertSee('<meta name="referrer" content="strict-origin">', false);
    }

    public function test_ordinary_customer_pages_are_still_tracked(): void
    {
        foreach (['/', '/login', '/register', '/invoices/5?payment=success', '/store/webuzo-hosting/starter', '/order-domain?domain=mytoken.com&action=register', '/login?redirect=%2Fstore%2Fwebuzo-hosting%2Fstarter'] as $url) {
            $response = $this->get($url)->assertOk();
            $csp = $response->headers->get('Content-Security-Policy');
            $this->assertMatchesRegularExpression('#script-src [^;]*https://www\.googletagmanager\.com https://connect\.facebook\.net#', $csp);
            $this->assertMatchesRegularExpression('#connect-src [^;]*https://\*\.google-analytics\.com [^;]*https://www\.facebook\.com#', $csp);
            $this->assertInlineScriptsMayRun($response);
            $response
                ->assertSee('googletagmanager.com/gtag/js?id='.Analytics::GA4_ID, false)
                ->assertSee("fbq('init', '".Analytics::META_PIXEL_ID."')", false)
                ->assertDontSee('analyticsIds');
        }
    }

    public function test_ga4_may_send_its_hits(): void
    {
        foreach (['/login', '/pay/'.Str::random(40)] as $url) {
            $csp = $this->get($url)->assertOk()->headers->get('Content-Security-Policy');
            preg_match('/connect-src ([^;]*)/', $csp, $connect);
            $sources = explode(' ', $connect[1]);
            // A wildcard host does not cover the bare domain, so it has to be listed itself.
            foreach (['https://analytics.google.com', 'https://*.google-analytics.com', 'https://www.google.com/g/collect'] as $source) {
                $this->assertContains($source, $sources, $url);
            }
        }
    }

    /** Every inline script carries the nonce that the response's policy asks for. */
    private function assertInlineScriptsMayRun(TestResponse $response): void
    {
        preg_match("/'nonce-([^']+)'/", $response->headers->get('Content-Security-Policy'), $nonce);
        preg_match_all('/<script(?![^>]*\bsrc=)[^>]*>/', $response->getContent(), $scripts);
        $this->assertNotEmpty($scripts[0]);
        foreach ($scripts[0] as $script) {
            $this->assertStringContainsString('nonce="'.$nonce[1].'"', $script);
        }
    }
}
