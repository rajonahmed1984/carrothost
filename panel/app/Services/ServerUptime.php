<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Server;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * The outside view of every active hosting server: a server cannot email anyone about its own outage,
 * so the panel (a different machine) asks each one for its HTTPS front page every five minutes.
 *
 * Any HTTP answer counts as up (a server's default page is often a 403); 502/503/504 count as down,
 * because then the web server answers but nothing behind it does. Two failed checks in a row (about
 * ten minutes) email the admins once; the first good answer after that emails them again with how long
 * it was down. Both are written to the activity log.
 */
class ServerUptime
{
    public const FAILS_TO_ALERT = 2;

    public function __construct(private readonly AdminNotifier $notifier) {}

    /** @return list<array{server: Server, ok: bool, detail: string}> */
    public function checkAll(): array
    {
        return Server::where('is_active', true)->orderBy('id')->get()
            ->map(fn (Server $server) => $this->check($server))->all();
    }

    /** @return array{server: Server, ok: bool, detail: string} */
    public function check(Server $server): array
    {
        [$ok, $detail] = $this->probe(self::host($server->hostname));
        $key = self::cacheKey($server);
        $state = Cache::get($key, ['fails' => 0, 'down_since' => null]);

        if ($ok) {
            if ($state['down_since']) {
                $since = Carbon::parse($state['down_since']);
                ActivityLog::record('server.up', $server, ['minutes_down' => (int) $since->diffInMinutes(now())]);
                $this->notifier->serverUp($server, $since);
            }
            $state = ['fails' => 0, 'down_since' => null];
        } else {
            $state['fails']++;
            if ($state['fails'] >= self::FAILS_TO_ALERT && ! $state['down_since']) {
                // It stopped answering at the first of the failed checks, one interval earlier.
                $state['down_since'] = now()->subMinutes(5 * (self::FAILS_TO_ALERT - 1))->toISOString();
                ActivityLog::record('server.down', $server, ['error' => $detail]);
                $this->notifier->serverDown($server, $detail);
            }
        }
        Cache::put($key, $state, now()->addDays(30));

        return ['server' => $server, 'ok' => $ok, 'detail' => $detail];
    }

    public static function cacheKey(Server $server): string
    {
        return "uptime.server.{$server->id}";
    }

    /** "https://earth.example.com:2005/x" -> "earth.example.com" */
    public static function host(string $hostname): string
    {
        $host = parse_url(str_contains($hostname, '://') ? $hostname : "https://{$hostname}", PHP_URL_HOST);

        return $host ?: trim($hostname);
    }

    /** @return array{0: bool, 1: string} */
    private function probe(string $host): array
    {
        try {
            $response = Http::withoutVerifying()->connectTimeout(8)->timeout(15)
                ->withHeaders(['User-Agent' => 'CarrotHost-Panel-Uptime/1.0'])
                ->get("https://{$host}/");
            $status = $response->status();

            return [! in_array($status, [502, 503, 504], true), "HTTP {$status}"];
        } catch (Throwable $e) {
            return [false, mb_strimwidth($e->getMessage(), 0, 200, '...')];
        }
    }
}
