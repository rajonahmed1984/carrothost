<?php

namespace Tests\Feature;

use App\Mail\CustomerNotice;
use App\Models\Client;
use App\Models\Greeting;
use App\Models\GreetingRecipient;
use App\Models\User;
use App\Services\GreetingService;
use App\Support\EmailTemplates;
use App\Support\GreetingTemplates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\TestCase;

class GreetingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        EmailTemplates::forget();
        $this->actingAs(tap(User::factory()->create(), fn (User $admin) => $admin->forceFill(['is_admin' => true])->save()));
        foreach (['active' => 'karim', 'inactive' => 'rahim', 'closed' => 'gone'] as $status => $name) {
            Client::create(['name' => ucfirst($name).' Khan', 'email' => "{$name}@example.com", 'status' => $status]);
        }
    }

    private function cron(string $time): void
    {
        $this->travelTo(Carbon::parse($time));
        $this->artisan('greetings:send')->assertSuccessful();
    }

    private function auto(string $key, bool $on = true): void
    {
        $this->postJson("/api/settings/email-templates/{$key}/toggle", ['is_active' => $on])->assertOk();
    }

    public function test_a_fixed_date_greeting_goes_out_once_a_year_at_nine(): void
    {
        Mail::fake();
        $this->cron('2028-01-01 10:00');
        Mail::assertNothingSent(); // Off until an admin turns it on.

        $this->auto('greeting_new_year');
        $this->cron('2028-12-31 10:00');
        $this->cron('2029-01-01 08:59');
        Mail::assertNothingSent();

        $this->cron('2029-01-01 09:00');
        $this->cron('2029-01-01 09:01');
        Mail::assertSentCount(2);
        Mail::assertSent(CustomerNotice::class, fn (CustomerNotice $m) => $m->hasTo('karim@example.com')
            && str_starts_with($m->subjectLine, 'Happy New Year 2029') && str_contains($m->richBody, 'Dear Karim Khan'));
        Mail::assertSent(CustomerNotice::class, fn (CustomerNotice $m) => $m->hasTo('rahim@example.com'));
        Mail::assertNotSent(CustomerNotice::class, fn (CustomerNotice $m) => $m->hasTo('gone@example.com'));
        $this->assertSame('done', Greeting::sole()->status);

        $this->cron('2030-01-01 09:00');
        Mail::assertSentCount(4);
    }

    public function test_a_moving_date_greeting_is_sent_by_hand_with_the_edited_wording(): void
    {
        Mail::fake();
        $this->putJson('/api/settings/email-templates/greeting_eid_ul_fitr', ['subject' => 'Eid Mubarak {$client_first_name}', 'body' => '<p>ঈদ মোবারক {$client_name}</p>'])->assertOk();
        $this->postJson('/api/greetings/greeting_eid_ul_fitr/send', ['audience' => 'active'])->assertOk()
            ->assertJsonPath('history.0.status', 'sending')->assertJsonPath('history.0.total', 1);
        Mail::assertNothingSent(); // The request only lists who gets it.

        $this->postJson('/api/greetings/greeting_eid_ul_fitr/send', ['audience' => 'active'])->assertJsonValidationErrors('greeting');
        $this->artisan('greetings:send');
        Mail::assertSent(CustomerNotice::class, fn (CustomerNotice $m) => $m->hasTo('karim@example.com') && $m->subjectLine === 'Eid Mubarak Karim' && str_contains($m->richBody, 'ঈদ মোবারক Karim Khan'));
        Mail::assertSentCount(1);

        $this->postJson('/api/greetings/greeting_eid_ul_fitr/send', ['audience' => 'all'])->assertJsonValidationErrors('confirm_repeat');
        $this->postJson('/api/greetings/greeting_eid_ul_fitr/send', ['audience' => 'all', 'confirm_repeat' => true])->assertOk();
        $this->artisan('greetings:send');
        Mail::assertSentCount(3);
    }

    public function test_a_greeting_sent_by_hand_is_not_repeated_automatically(): void
    {
        Mail::fake();
        $this->travelTo(Carbon::parse('2029-01-01 08:00'));
        $this->auto('greeting_new_year');
        $this->postJson('/api/greetings/greeting_new_year/send', ['audience' => 'all'])->assertOk();
        $this->cron('2029-01-01 09:00');
        $this->cron('2029-01-01 09:01');
        Mail::assertSentCount(2);
    }

    public function test_emails_go_out_in_batches_and_can_be_stopped(): void
    {
        Mail::fake();
        $this->postJson('/api/greetings/greeting_ramadan/send', ['audience' => 'all'])->assertOk();
        $this->assertSame(1, app(GreetingService::class)->sendBatch(1));
        Mail::assertSentCount(1);

        $id = Greeting::sole()->id;
        $this->postJson("/api/greetings/{$id}/stop")->assertOk()->assertJsonPath('history.0.status', 'stopped');
        $this->artisan('greetings:send');
        Mail::assertSentCount(1);
        $this->postJson("/api/greetings/{$id}/stop")->assertJsonValidationErrors('greeting');
    }

    public function test_failed_emails_show_why_and_can_be_retried(): void
    {
        $mailer = app('mail.manager');
        Mail::shouldReceive('to')->andThrow(new RuntimeException('Mail server is down'));
        $this->postJson('/api/greetings/greeting_ramadan/send', ['audience' => 'active'])->assertOk();
        $this->artisan('greetings:send');
        $this->getJson('/api/greetings')->assertJsonPath('history.0.status', 'done')->assertJsonPath('history.0.failed', 1)->assertJsonPath('history.0.error', 'Mail server is down');

        Mail::swap(new \Illuminate\Support\Testing\Fakes\MailFake($mailer));
        $this->postJson('/api/greetings/'.Greeting::sole()->id.'/retry')->assertOk();
        $this->artisan('greetings:send');
        $this->assertSame('sent', GreetingRecipient::sole()->status);
        $this->postJson('/api/greetings/'.Greeting::sole()->id.'/retry')->assertJsonValidationErrors('greeting');
    }

    public function test_clients_can_unsubscribe_from_greetings_only(): void
    {
        Mail::fake();
        $karim = Client::firstWhere('email', 'karim@example.com');
        $this->postJson('/api/greetings/greeting_ramadan/send', ['audience' => 'all'])->assertOk();
        app(GreetingService::class)->sendBatch(1);

        $url = null;
        Mail::assertSent(CustomerNotice::class, function (CustomerNotice $m) use (&$url) {
            $url = $m->unsubscribeUrl;
            $m->assertSeeInHtml($url);
            $m->assertSeeInText($url);
            $m->assertDontSeeInHtml('Open client area');
            $m->assertDontSeeInText('Open client area');

            return $m->headers()->text['List-Unsubscribe'] === "<{$url}>" && $m->headers()->text['List-Unsubscribe-Post'] === 'List-Unsubscribe=One-Click';
        });
        $this->assertSame($karim->greetingUnsubscribeUrl(), $url);

        // Opening the link (as mail scanners do) changes nothing; the button and one-click do.
        $this->get($url)->assertOk()->assertSee('Stop greeting emails?')->assertDontSee('<script', false);
        $this->assertNull($karim->refresh()->greetings_opt_out_at);
        $this->post($url, ['List-Unsubscribe' => 'One-Click'])->assertOk()->assertSee('You are unsubscribed');
        $this->assertNotNull($karim->refresh()->greetings_opt_out_at);

        // One who unsubscribes while a greeting is going out does not get it.
        $rahim = Client::firstWhere('email', 'rahim@example.com');
        $this->post($rahim->greetingUnsubscribeUrl())->assertOk();
        $this->artisan('greetings:send');
        Mail::assertSentCount(1);
        $this->assertSame('done', Greeting::sole()->status);
        $this->getJson('/api/greetings')->assertJsonPath('audiences.all', 0)->assertJsonPath('unsubscribed', 2);

        $this->post($url, ['subscribe' => 1])->assertOk()->assertSee('Stop greeting emails?');
        $this->getJson('/api/greetings')->assertJsonPath('audiences.all', 1);

        $this->get("/greetings/unsubscribe/{$rahim->id}/".$karim->greetingToken())->assertNotFound();
        $this->post("/greetings/unsubscribe/{$rahim->id}/".str_repeat('a', 64))->assertNotFound();
    }

    public function test_other_emails_have_no_unsubscribe_link(): void
    {
        $mail = new CustomerNotice(sender: 'billing', subjectLine: 'Invoice', heading: '', body: 'Pay', url: 'https://example.com', button: 'Pay', richBody: '<p>Pay</p>');
        $mail->assertDontSeeInHtml('Unsubscribe');
        $this->assertSame([], $mail->headers()->text);
    }

    public function test_every_greeting_previews_and_is_admin_only(): void
    {
        foreach (GreetingTemplates::definitions() as $key => $d) {
            $html = $this->postJson("/api/settings/email-templates/{$key}/preview", ['subject' => $d['subject'], 'body' => $d['body']])->assertOk()->json('html');
            $this->assertStringNotContainsString('{$', $html);
        }
        Mail::fake();
        $this->postJson('/api/settings/email-templates/greeting_ramadan/test', ['email' => 'me@example.com', 'subject' => 'Hi', 'body' => '<p>Hi</p>'])->assertOk();
        Mail::assertSent(CustomerNotice::class, fn (CustomerNotice $m) => $m->button === '');
        $this->getJson('/api/greetings')->assertOk()->assertJsonPath('audiences', ['all' => 2, 'active' => 1]);

        $support = tap(User::factory()->create(), fn (User $u) => $u->forceFill(['is_admin' => true, 'role' => 'support'])->save());
        $this->actingAs($support)->getJson('/api/greetings')->assertForbidden();
        $this->postJson('/api/greetings/greeting_ramadan/send', ['audience' => 'all'])->assertForbidden();
    }
}
