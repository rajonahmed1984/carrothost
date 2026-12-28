<?php

namespace Tests\Feature;

use App\Support\Analytics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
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
        $this->get($url)->assertOk()
            ->assertDontSee('googletagmanager.com')
            ->assertDontSee('facebook')
            ->assertDontSee('analyticsIds')
            ->assertSee('<meta name="referrer" content="strict-origin">', false);
    }

    public function test_a_pay_link_only_gives_the_ids_for_a_cleaned_purchase(): void
    {
        $this->get('/pay/'.Str::random(40).'?payment=success')->assertOk()
            ->assertDontSee('googletagmanager.com')
            ->assertDontSee('facebook')
            ->assertSee('analyticsIds')
            ->assertSee(Analytics::GA4_ID)
            ->assertSee('<meta name="referrer" content="strict-origin">', false);
    }

    public function test_ordinary_customer_pages_are_still_tracked(): void
    {
        foreach (['/', '/login', '/register', '/invoices/5?payment=success', '/store/webuzo-hosting/starter', '/order-domain?domain=mytoken.com&action=register', '/login?redirect=%2Fstore%2Fwebuzo-hosting%2Fstarter'] as $url) {
            $this->get($url)->assertOk()
                ->assertSee('googletagmanager.com/gtag/js?id='.Analytics::GA4_ID, false)
                ->assertSee("fbq('init', '".Analytics::META_PIXEL_ID."')", false)
                ->assertDontSee('analyticsIds');
        }
    }
}
