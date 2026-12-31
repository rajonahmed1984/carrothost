<?php

namespace App\Services;

use App\Mail\CustomerNotice;
use App\Models\ActivityLog;
use App\Models\Client;
use App\Models\Greeting;
use App\Models\GreetingRecipient;
use App\Support\EmailTemplates;
use App\Support\GreetingTemplates;
use App\Support\MailFrom;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Greeting emails to every client. Starting one only lists who gets it; cron then sends a few each
 * minute, so the mail server is not flooded and hosting setup is not held up.
 */
class GreetingService
{
    /** Emails sent per cron minute. */
    public const PER_MINUTE = 30;

    /** Automatic greetings start at this hour, in the app's time zone. */
    public const HOUR = 9;

    /** The same greeting within this many days needs a second confirmation. */
    public const REPEAT_DAYS = 30;

    /** Who gets it: everyone whose account is open, or only clients with something running. Never the unsubscribed. */
    public function audience(string $audience): Builder
    {
        return Client::query()->whereIn('status', $audience === 'active' ? ['active'] : Client::CAN_SIGN_IN)
            ->whereNull('greetings_opt_out_at')->whereNotNull('email')->where('email', '!=', '');
    }

    public function start(string $template, string $audience = 'all', ?int $userId = null, ?string $autoKey = null): Greeting
    {
        $current = EmailTemplates::current($template);

        $greeting = DB::transaction(function () use ($template, $audience, $userId, $autoKey, $current) {
            $greeting = Greeting::create([
                'template' => $template, 'audience' => $audience, 'auto_key' => $autoKey, 'user_id' => $userId,
                'subject' => $current['subject'], 'body' => $current['body'], 'status' => 'sending',
            ]);
            // Two accounts with one address get one email.
            $this->audience($audience)->select('id', 'email')->chunkById(500, fn ($clients) => GreetingRecipient::insertOrIgnore(
                $clients->map(fn (Client $c) => ['greeting_id' => $greeting->id, 'client_id' => $c->id, 'email' => strtolower(trim($c->email)), 'status' => 'pending'])->all()
            ));

            return $greeting;
        });
        ActivityLog::record('greeting.started', $greeting, ['template' => $template, 'audience' => $audience, 'automatic' => $autoKey !== null, 'count' => $greeting->recipients()->count()]);

        return $greeting;
    }

    /** Starts today's automatic greetings that are switched on. Each goes out once a year. */
    public function startDue(): int
    {
        if (now()->hour < self::HOUR) {
            return 0;
        }

        $started = 0;
        foreach (GreetingTemplates::definitions() as $key => $definition) {
            if ($definition['date'] !== now()->format('m-d') || ! EmailTemplates::current($key)['is_active'] || $this->recent($key)) {
                continue;
            }
            $this->start($key, autoKey: $key.':'.now()->year);
            $started++;
        }

        return $started;
    }

    /** The last time this greeting went out, if it was not long ago. */
    public function recent(string $template): ?Greeting
    {
        return Greeting::where('template', $template)->where('created_at', '>=', now()->subDays(self::REPEAT_DAYS))->latest('id')->first();
    }

    /** Sends the next few emails of the oldest greeting still going out. */
    public function sendBatch(int $limit = self::PER_MINUTE): int
    {
        $sent = 0;
        foreach (Greeting::where('status', 'sending')->orderBy('id')->get() as $greeting) {
            foreach ($greeting->recipients()->with('client')->where('status', 'pending')->orderBy('id')->limit($limit)->get() as $recipient) {
                // Stop pressed while this batch was running.
                if (Greeting::whereKey($greeting->id)->value('status') !== 'sending') {
                    continue 2;
                }
                $limit--;
                $sent += $this->sendOne($greeting, $recipient) ? 1 : 0;
            }
            if (! $greeting->recipients()->where('status', 'pending')->exists()) {
                Greeting::whereKey($greeting->id)->where('status', 'sending')->update(['status' => 'done']);
            }
            if ($limit <= 0) {
                break;
            }
        }

        return $sent;
    }

    private function sendOne(Greeting $greeting, GreetingRecipient $recipient): bool
    {
        // Unsubscribed after this greeting was started (or before a retry).
        if (Client::whereKey($recipient->client_id)->whereNotNull('greetings_opt_out_at')->exists()) {
            $recipient->delete();

            return false;
        }

        // Marked before sending: if the process dies here, nobody gets the same greeting twice.
        $claimed = GreetingRecipient::whereKey($recipient->id)->where('status', 'pending')
            ->update(['status' => 'failed', 'error' => 'Interrupted while sending. It may have arrived.']);
        if (! $claimed) {
            return false;
        }

        try {
            $mail = EmailTemplates::fill($greeting->subject, $greeting->body, [
                ...CustomerMailer::clientValues($recipient->client),
                'year' => $greeting->created_at->year,
            ]);
            Mail::to($recipient->email)->send((new CustomerNotice(
                sender: MailFrom::SUPPORT, subjectLine: $mail['subject'], heading: '', body: $mail['text'],
                url: url('/'), button: 'Open client area', richBody: $mail['html'],
            ))->unsubscribe($recipient->client->greetingUnsubscribeUrl()));
        } catch (Throwable $e) {
            $recipient->forceFill(['status' => 'failed', 'error' => mb_strimwidth($e->getMessage(), 0, 480, '...')])->save();

            return false;
        }
        GreetingRecipient::whereKey($recipient->id)->update(['status' => 'sent', 'error' => null, 'sent_at' => now()]);

        return true;
    }
}
