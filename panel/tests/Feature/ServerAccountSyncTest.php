<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Product;
use App\Models\Server;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ServerAccountSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_sync_counts_server_accounts_and_reports_differences(): void
    {
        Http::fake(['*/json-api/listaccts*' => Http::response([
            'metadata' => ['result' => 1],
            'data' => ['acct' => [
                ['user' => 'acme', 'domain' => 'acme.com', 'suspended' => 0],
                ['user' => 'beta', 'domain' => 'beta.com', 'suspended' => 1],
                ['user' => 'gamma1', 'domain' => 'gamma.com', 'suspended' => 0],
                ['user' => 'stray', 'domain' => 'stray.com', 'suspended' => 0],
            ]],
        ])]);

        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();
        $this->actingAs($admin);

        $server = Server::create(['name' => 'Earth', 'module' => 'cpanel', 'hostname' => 'earth.test', 'username' => 'root', 'credentials' => 'token']);
        $client = Client::create(['name' => 'Acme', 'email' => 'acme@example.com']);
        $product = Product::create(['name' => 'Starter', 'type' => 'shared_hosting', 'module' => 'cpanel']);
        $make = fn (array $attrs) => Service::create([
            'client_id' => $client->id, 'product_id' => $product->id, 'server_id' => $server->id,
            'cycle' => 'monthly', 'recurring_amount' => 100, ...$attrs,
        ]);

        $make(['domain' => 'acme.com', 'remote_id' => 'acme', 'status' => 'active']);
        $make(['domain' => 'beta.com', 'remote_id' => 'beta', 'status' => 'active']);          // suspended on the server
        $gamma = $make(['domain' => 'gamma.com', 'status' => 'active']);                       // no username yet: linked by domain
        $make(['domain' => 'gone.com', 'remote_id' => 'gone', 'status' => 'suspended']);       // not on the server
        $make(['domain' => 'old.com', 'remote_id' => 'old', 'status' => 'terminated']);        // not live: ignored

        $this->postJson("/api/servers/{$server->id}/sync")->assertOk()->assertJsonPath('ok', true);

        $server->refresh();
        $this->assertSame(4, $server->accounts_total);
        $this->assertSame(3, $server->accounts_active);
        $this->assertSame(1, $server->accounts_suspended);
        $this->assertNotNull($server->accounts_synced_at);
        $this->assertSame('gamma1', $gamma->fresh()->remote_id);

        $report = $server->accounts_sync_report;
        $this->assertSame(3, $report['matched']);
        $this->assertSame(['stray'], array_column($report['unlinked'], 'username'));
        $this->assertSame(['gone.com'], array_column($report['missing'], 'domain'));
        $this->assertSame([['beta.com', 'active', 'suspended']], array_map(fn ($m) => [$m['domain'], $m['panel'], $m['server']], $report['mismatched']));

        $row = collect($this->getJson('/api/servers')->assertOk()->json())->firstWhere('id', $server->id);
        $this->assertSame(3, $row['accounts_active']);
        $this->assertSame(3, $row['active_services_count']);
        $this->assertTrue($row['can_sync']);
        $this->assertSame(['linked' => 1, 'missing' => 1, 'unlinked' => 1, 'mismatched' => 1], $row['sync_counts']);
        $this->assertArrayNotHasKey('accounts_sync_report', $row);
    }

    public function test_failed_sync_keeps_last_counts_and_saves_the_error(): void
    {
        Http::fake(['*' => Http::response(['metadata' => ['result' => 0, 'reason' => 'Access denied']])]);

        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();
        $this->actingAs($admin);

        $server = Server::create(['name' => 'Mars', 'module' => 'cpanel', 'hostname' => 'mars.test', 'username' => 'root', 'credentials' => 'token']);
        $server->forceFill(['accounts_active' => 7, 'accounts_total' => 8])->save();

        $this->postJson("/api/servers/{$server->id}/sync")->assertOk()->assertJsonPath('ok', false);

        $server->refresh();
        $this->assertSame(7, $server->accounts_active);
        $this->assertStringContainsString('Access denied', $server->accounts_sync_error);
    }
}
