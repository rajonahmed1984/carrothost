<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Client;
use App\Models\Greeting;
use App\Services\GreetingService;
use App\Support\EmailTemplates;
use App\Support\GreetingTemplates;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/** Admin > System > Greetings. The wording is edited through EmailTemplateController. */
class GreetingController extends Controller
{
    public function index(GreetingService $greetings)
    {
        $history = Greeting::with('user:id,name')->withCount([
            'recipients as total',
            'recipients as sent' => fn ($q) => $q->where('status', 'sent'),
            'recipients as failed' => fn ($q) => $q->where('status', 'failed'),
        ])->latest('id')->limit(30)->get();
        $definitions = GreetingTemplates::definitions();
        $last = Greeting::selectRaw('template, max(created_at) as at')->groupBy('template')->pluck('at', 'template');

        return [
            'templates' => collect($definitions)->map(fn (array $d, string $key) => [
                'key' => $key,
                'name' => $d['name'],
                'date' => $d['date'],
                'next' => $d['date'] ? $this->next($d['date']) : null,
                ...collect(EmailTemplates::current($key))->only('subject', 'is_active', 'customized')->all(),
                'last_sent_at' => isset($last[$key]) ? Carbon::parse($last[$key])->toISOString() : null,
            ])->values(),
            'audiences' => ['all' => $greetings->audience('all')->distinct()->count('email'), 'active' => $greetings->audience('active')->distinct()->count('email')],
            'unsubscribed' => Client::whereIn('status', Client::CAN_SIGN_IN)->whereNotNull('greetings_opt_out_at')->count(),
            'hour' => GreetingService::HOUR,
            'per_minute' => GreetingService::PER_MINUTE,
            'history' => $history->map(fn (Greeting $g) => [
                ...$g->only('id', 'template', 'subject', 'audience', 'status', 'created_at', 'total', 'sent', 'failed'),
                'name' => $definitions[$g->template]['name'] ?? $g->template,
                'automatic' => $g->auto_key !== null,
                'by' => $g->user?->name,
                'error' => $g->failed ? $g->recipients()->where('status', 'failed')->latest('id')->value('error') : null,
            ]),
        ];
    }

    public function send(Request $request, string $key, GreetingService $greetings)
    {
        $definition = GreetingTemplates::definitions()[$key] ?? abort(404);
        $data = $request->validate(['audience' => 'required|in:all,active', 'confirm_repeat' => 'boolean']);

        $lock = Cache::lock('greeting-send', 60);
        if (! $lock->get()) {
            throw ValidationException::withMessages(['greeting' => 'Another greeting is being started right now. Try again in a moment.']);
        }

        try {
            if (Greeting::where('template', $key)->where('status', 'sending')->exists()) {
                throw ValidationException::withMessages(['greeting' => "The {$definition['name']} greeting is still going out. Wait for it to finish, or stop it first."]);
            }
            if (($recent = $greetings->recent($key)) && ! ($data['confirm_repeat'] ?? false)) {
                throw ValidationException::withMessages(['confirm_repeat' => "The {$definition['name']} greeting already went out on {$recent->created_at->format('d M Y, g:i A')}. Clients will get it a second time."]);
            }
            if (! $greetings->audience($data['audience'])->exists()) {
                throw ValidationException::withMessages(['greeting' => 'No client in this group has an email address, so there is nobody to send it to.']);
            }
            $greetings->start($key, $data['audience'], $request->user()->id);
        } finally {
            $lock->release();
        }

        return $this->index($greetings);
    }

    /** Emails already sent cannot be taken back; the rest are not sent. */
    public function stop(Greeting $greeting, GreetingService $greetings)
    {
        if (! Greeting::whereKey($greeting->id)->where('status', 'sending')->update(['status' => 'stopped'])) {
            throw ValidationException::withMessages(['greeting' => 'This greeting is not going out any more, so there is nothing to stop.']);
        }
        ActivityLog::record('greeting.stopped', $greeting);

        return $this->index($greetings);
    }

    /** Tries the failed ones again. */
    public function retry(Greeting $greeting, GreetingService $greetings)
    {
        if ($greeting->status !== 'done') {
            throw ValidationException::withMessages(['greeting' => $greeting->status === 'sending' ? 'This greeting is still going out. Wait for it to finish first.' : 'This greeting was stopped, so its emails cannot be retried.']);
        }
        if (! $count = $greeting->recipients()->where('status', 'failed')->update(['status' => 'pending', 'error' => null])) {
            throw ValidationException::withMessages(['greeting' => 'No email of this greeting failed, so there is nothing to retry.']);
        }
        $greeting->update(['status' => 'sending']);
        ActivityLog::record('greeting.retried', $greeting, ['count' => $count]);

        return $this->index($greetings);
    }

    private function next(string $date): string
    {
        $next = Carbon::createFromFormat('Y-m-d', now()->year.'-'.$date)->startOfDay();

        return ($next->lt(today()) ? $next->addYear() : $next)->toDateString();
    }
}
