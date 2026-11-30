<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Server;
use App\Models\Service;
use App\Provisioning\ListsAccounts;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Reads every account on a hosting server and compares it with the panel's services on that
 * server. Saves the counts and the differences on the server row. The panel decides service
 * status, so a status difference is only reported (billing:enforce-suspensions acts on it);
 * the one change made is filling in a missing remote_id (the account username) when the account is clearly the same.
 */
class ServerAccountSync
{
    /** Panel statuses that should have an account on the server. */
    private const LIVE = ['active', 'suspended'];

    /** Rows kept per list in the saved report. */
    private const LIST_LIMIT = 500;

    public function supports(Server $server): bool
    {
        $class = config("billing.provisioning_modules.{$server->module}.class");

        return $class && is_subclass_of($class, ListsAccounts::class);
    }

    /**
     * @return array{ok: bool, message: string, server: Server}
     */
    public function sync(Server $server): array
    {
        if (! $this->supports($server)) {
            return ['ok' => false, 'message' => 'This panel type cannot list its accounts.', 'server' => $server];
        }

        try {
            $class = config("billing.provisioning_modules.{$server->module}.class");
            $accounts = (new $class($server))->accounts();
        } catch (Throwable $e) {
            $server->forceFill(['accounts_sync_error' => mb_substr($e->getMessage(), 0, 500)])->save();
            ActivityLog::record('server.accounts_sync_failed', $server, ['error' => mb_strimwidth($e->getMessage(), 0, 300, '...')]);

            return ['ok' => false, 'message' => $e->getMessage(), 'server' => $server];
        }

        $report = $this->compare($server, collect($accounts));
        $active = collect($accounts)->where('suspended', false)->count();

        $server->forceFill([
            'accounts_total' => count($accounts),
            'accounts_active' => $active,
            'accounts_suspended' => count($accounts) - $active,
            'accounts_sync_report' => $report,
            'accounts_sync_error' => null,
            'accounts_synced_at' => now(),
            // Reading the account list proves the login works.
            'connection_ok' => true,
            'connection_error' => null,
            'connection_checked_at' => now(),
        ])->save();

        ActivityLog::record('server.accounts_synced', $server, [
            'total' => count($accounts), 'active' => $active,
            'missing' => count($report['missing']), 'unlinked' => count($report['unlinked']), 'linked' => count($report['linked']),
        ]);

        return ['ok' => true, 'message' => $this->summary($server, $report), 'server' => $server];
    }

    /** Syncs every active server that can list its accounts. */
    public function syncAll(): Collection
    {
        return Server::where('is_active', true)->orderBy('name')->get()
            ->filter(fn (Server $s) => $this->supports($s))
            ->map(fn (Server $s) => $this->sync($s))
            ->values();
    }

    private function compare(Server $server, Collection $accounts): array
    {
        $byUser = $accounts->keyBy(fn ($a) => strtolower($a['username']));
        // A domain held by two accounts is not a safe match.
        $byDomain = $accounts->filter(fn ($a) => $a['domain'])->groupBy('domain')
            ->filter(fn ($group) => $group->count() === 1)->map->first();

        $services = Service::where('server_id', $server->id)->whereIn('status', self::LIVE)->orderBy('id')->get();
        $seen = [];
        $report = ['matched' => 0, 'linked' => [], 'missing' => [], 'unlinked' => [], 'mismatched' => []];

        foreach ($services as $service) {
            $key = strtolower((string) $service->remote_id);
            $account = $key !== '' ? $byUser->get($key) : null;

            // No saved login yet: the account holding this domain is the one.
            if (! $account && ! $service->remote_id && $service->domain) {
                $account = $byDomain->get(strtolower($service->domain));
            }

            if (! $account || isset($seen[strtolower($account['username'])])) {
                $report['missing'][] = ['service_id' => $service->id, 'domain' => $service->domain, 'username' => $service->remote_id, 'status' => $service->status];

                continue;
            }

            $seen[strtolower($account['username'])] = true;
            $report['matched']++;

            if (! $service->remote_id) {
                $service->forceFill(['remote_id' => $account['username']])->save();
                $report['linked'][] = ['service_id' => $service->id, 'domain' => $service->domain, 'username' => $account['username']];
                ActivityLog::record('service.linked_by_sync', $service, ['server' => $server->name, 'username' => $account['username']]);
            }

            $panelSuspended = $service->status === 'suspended';
            if ($panelSuspended !== $account['suspended']) {
                $report['mismatched'][] = [
                    'service_id' => $service->id, 'domain' => $service->domain, 'username' => $account['username'],
                    'panel' => $service->status, 'server' => $account['suspended'] ? 'suspended' : 'active',
                ];
            }
        }

        $report['unlinked'] = $accounts->reject(fn ($a) => isset($seen[strtolower($a['username'])]))
            ->map(fn ($a) => ['username' => $a['username'], 'domain' => $a['domain'], 'suspended' => $a['suspended']])
            ->values()->all();

        foreach (['linked', 'missing', 'unlinked', 'mismatched'] as $list) {
            $report["{$list}_count"] = count($report[$list]);
            $report[$list] = array_slice($report[$list], 0, self::LIST_LIMIT);
        }

        return $report;
    }

    private function summary(Server $server, array $report): string
    {
        $parts = ["{$server->accounts_active} active, {$server->accounts_suspended} suspended on the server ({$report['matched']} matched in the panel)."];

        if ($report['linked_count']) {
            $parts[] = "{$report['linked_count']} service(s) linked to their account.";
        }
        if ($report['unlinked_count']) {
            $parts[] = "{$report['unlinked_count']} account(s) on the server are not in the panel.";
        }
        if ($report['missing_count']) {
            $parts[] = "{$report['missing_count']} panel service(s) were not found on the server.";
        }
        if ($report['mismatched_count']) {
            $parts[] = "{$report['mismatched_count']} account(s) have a different status on the server.";
        }

        return implode(' ', $parts);
    }
}
