<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Client;
use Illuminate\Http\Request;

/**
 * The unsubscribe link in greeting emails. No login: the token in the link is the key.
 * Opening it changes nothing, since mail scanners open every link; the button (or the mail
 * app's own Unsubscribe, which posts here) does.
 */
class GreetingUnsubscribeController extends Controller
{
    public function show(int $client, string $token)
    {
        return $this->page($this->find($client, $token));
    }

    public function update(Request $request, int $client, string $token)
    {
        $client = $this->find($client, $token);
        $subscribe = $request->boolean('subscribe');

        if ($subscribe === ($client->greetings_opt_out_at !== null)) {
            $client->forceFill(['greetings_opt_out_at' => $subscribe ? null : now()])->save();
            ActivityLog::record($subscribe ? 'greeting.resubscribed' : 'greeting.unsubscribed', $client);
        }

        return $this->page($client);
    }

    private function find(int $id, string $token): Client
    {
        $client = Client::find($id);
        abort_unless($client && hash_equals($client->greetingToken(), $token), 404);

        return $client;
    }

    private function page(Client $client)
    {
        return response()->view('greeting-unsubscribe', ['client' => $client, 'out' => $client->greetings_opt_out_at !== null])
            ->header('Cache-Control', 'no-store')->header('X-Robots-Tag', 'noindex');
    }
}
