<?php

namespace Tests\Feature;

use App\Mail\AdminNotice;
use App\Models\Server;
use App\Models\User;
use App\Services\ServerUptime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ServerUptimeTest extends TestCase
{
    use RefreshDatabase;

    private Server $server;

    /** @var list<int|null> HTTP status per check; null = no connection */
    private array $answers = [];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $admin = User::factory()->create(['email' => 'boss@example.com']);
        $admin->forceFill(['is_admin' => true])->save();
        $this->server = Server::create(['name' => 'Earth', 'module' => 'webuzo', 'hostname' => 'earth.test', 'username' => 'root', 'credentials' => 'token']);
        Server::create(['name' => 'Old box', 'module' => 'cpanel', 'hostname' => 'old.test', 'username' => 'root', 'credentials' => 'token', 'is_active' => false]);

        Http::fake(function ($request) {
            $this->assertSame('https://earth.test/', (string) $request->url(), 'only active servers are checked');
            $status = array_shift($this->answers);
            if ($status === null) {
                throw new ConnectionException('cURL error 28: Connection timed out');
            }

            return Http::response('', $status);
        });
    }

    private function run_checks(int $times): void
    {
        for ($i = 0; $i < $times; $i++) {
            $this->artisan('servers:uptime')->assertSuccessful();
        }
    }

    public function test_one_failed_check_is_ignored_two_in_a_row_email_once(): void
    {
        $this->answers = [null];
        $this->run_checks(1);
        Mail::assertNothingQueued();

        $this->answers = [503, null];
        $this->run_checks(2);
        Mail::assertQueued(AdminNotice::class, function (AdminNotice $mail) {
            return $mail->hasTo('boss@example.com') && $mail->subjectLine === 'Server down - Earth'
                && str_contains($mail->render(), 'earth.test');
        });
        // Still down on the next check: no second email.
        Mail::assertQueued(AdminNotice::class, 1);
        $this->assertDatabaseHas('activity_logs', ['action' => 'server.down']);
    }

    public function test_the_first_good_answer_after_an_outage_emails_the_downtime(): void
    {
        $this->answers = [null, null, 403];
        $this->run_checks(3);

        Mail::assertQueued(AdminNotice::class, fn (AdminNotice $mail) => $mail->subjectLine === 'Server back up - Earth'
            && str_contains($mail->render(), 'Downtime'));
        Mail::assertQueued(AdminNotice::class, 2);
        $this->assertDatabaseHas('activity_logs', ['action' => 'server.up']);
        $this->assertSame(['fails' => 0, 'down_since' => null], Cache::get(ServerUptime::cacheKey($this->server)));
    }

    public function test_any_http_answer_below_502_counts_as_up(): void
    {
        $this->answers = [403, 404, 500, 301];
        $this->run_checks(4);

        Mail::assertNothingQueued();
        $this->assertSame(0, Cache::get(ServerUptime::cacheKey($this->server))['fails']);
    }

    public function test_the_email_can_be_turned_off_in_settings(): void
    {
        config(['billing.admin_notifications.server_down' => false]);
        $this->answers = [null, null];
        $this->run_checks(2);

        Mail::assertNothingQueued();
        $this->assertDatabaseHas('activity_logs', ['action' => 'server.down']);
    }

    public function test_hostnames_with_a_scheme_or_port_are_reduced_to_the_host(): void
    {
        $this->assertSame('earth.test', ServerUptime::host('https://earth.test:2005/login'));
        $this->assertSame('earth.test', ServerUptime::host('earth.test'));
    }
}
