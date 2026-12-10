<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Middleware\AdminIdleTimeout;
use App\Models\ActivityLog;
use App\Models\AdminDeviceToken;
use App\Models\ChatMessage;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Ticket;
use App\Models\User;
use App\Services\ChatService;
use App\Support\Auth\Portal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Supports the CarrotHost Android Admin app:
 *  - Issues a long-lived hashed device token after OTP sign-in so the mobile app stays signed in
 *    across idle timeouts (protected on-device by Biometric/PIN lock).
 *  - Provides live order, support ticket, and chat summaries for native push-style notifications.
 */
class MobileAuthController extends Controller
{
    private const TOKEN_TTL_DAYS = 90;

    private const MAX_TOKENS_PER_USER = 10;

    /** Issued only when already authenticated via OTP on the web guard. */
    public function issueDeviceToken(Request $request)
    {
        /** @var User $user */
        $user = $request->user('web');
        $data = $request->validate([
            'device_name' => 'nullable|string|max:120',
        ]);

        // Prune expired tokens and cap active devices per admin.
        AdminDeviceToken::where('user_id', $user->id)->where('expires_at', '<=', now())->delete();
        $excess = AdminDeviceToken::where('user_id', $user->id)->orderByDesc('id')->pluck('id')->slice(self::MAX_TOKENS_PER_USER - 1);
        if ($excess->isNotEmpty()) {
            AdminDeviceToken::whereIn('id', $excess)->delete();
        }

        $plain = Str::random(64);
        $expiresAt = now()->addDays(self::TOKEN_TTL_DAYS);

        $record = AdminDeviceToken::create([
            'user_id' => $user->id,
            'device_name' => trim((string) ($data['device_name'] ?? 'Android Admin App')) ?: 'Android Admin App',
            'token_hash' => hash('sha256', $plain),
            'last_used_at' => now(),
            'expires_at' => $expiresAt,
        ]);

        ActivityLog::record('admin.mobile_device_registered', $user, ['device_id' => $record->id, 'device_name' => $record->device_name]);

        return [
            'token' => $plain,
            'expires_at' => $expiresAt->toIso8601String(),
            'user' => $user->only('id', 'name', 'email', 'role'),
        ];
    }

    /** Exchanges a valid device token for an active web session cookie without repeating OTP. */
    public function resumeSession(Request $request)
    {
        $user = $this->authenticateDeviceToken($request);
        if (! $user) {
            return response()->json(['message' => 'Device token is invalid or expired.'], 401);
        }

        Auth::guard('web')->login($user, true);
        $request->session()->regenerate();
        $request->session()->put(AdminIdleTimeout::KEY, now()->timestamp);

        ActivityLog::record('admin.mobile_resumed', $user, ['ip' => $request->ip()]);

        return [
            'ok' => true,
            'user' => $user->only('id', 'name', 'email', 'role'),
        ];
    }

    /** Revokes the current device token when the admin explicitly logs out on mobile. */
    public function revokeDeviceToken(Request $request)
    {
        $plain = $this->bearerOrInput($request);
        if ($plain !== '') {
            $row = AdminDeviceToken::where('token_hash', hash('sha256', $plain))->first();
            if ($row) {
                ActivityLog::record('admin.mobile_device_revoked', $row->user, ['device_id' => $row->id]);
                $row->delete();
            }
        }

        return response()->noContent();
    }

    /**
     * Live counts and latest actionable items for native Android notifications.
     * Accepts either an active web session or a valid mobile Bearer device token.
     */
    public function notifications(Request $request, ChatService $chat)
    {
        $user = $request->user('web');
        if ($user && ! Portal::allows(Portal::ADMIN, $user)) {
            $user = null;
        }
        $user ??= $this->authenticateDeviceToken($request);

        if (! $user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $latestOrder = Order::with('client:id,name')
            ->where('status', 'pending')
            ->latest('id')
            ->first();

        $latestTicket = Ticket::with('client:id,name')
            ->whereIn('status', Ticket::AWAITING_REPLY)
            ->latest('last_reply_at')
            ->latest('id')
            ->first();

        $latestChat = ChatMessage::with('client:id,name,chat_staff_read_id')
            ->whereNull('user_id')
            ->whereHas('client', fn ($q) => $q->whereColumn('chat_messages.id', '>', 'clients.chat_staff_read_id'))
            ->latest('id')
            ->first();

        return [
            'counts' => [
                'pending_orders' => Order::where('status', 'pending')->count(),
                'awaiting_tickets' => Ticket::whereIn('status', Ticket::AWAITING_REPLY)->count(),
                'unread_chat' => $chat->unreadForStaff(),
                'unpaid_invoices' => Invoice::unpaidNotOverdue()->count(),
                'overdue_invoices' => Invoice::overdue()->count(),
            ],
            'latest' => [
                'order' => $latestOrder ? [
                    'id' => $latestOrder->id,
                    'order_number' => $latestOrder->order_number,
                    'client_name' => $latestOrder->client?->name ?? 'Client',
                    'amount' => $latestOrder->amount,
                    'currency' => $latestOrder->currency,
                    'created_at' => $latestOrder->created_at?->toIso8601String(),
                ] : null,
                'ticket' => $latestTicket ? [
                    'id' => $latestTicket->id,
                    'subject' => $latestTicket->subject,
                    'status' => $latestTicket->status,
                    'client_name' => $latestTicket->client?->name ?? 'Client',
                    'updated_at' => ($latestTicket->last_reply_at ?? $latestTicket->updated_at)?->toIso8601String(),
                ] : null,
                'chat' => $latestChat ? [
                    'id' => $latestChat->id,
                    'client_id' => $latestChat->client_id,
                    'client_name' => $latestChat->client?->name ?? 'Client',
                    'message' => Str::limit((string) ($latestChat->message ?: 'Sent an attachment'), 120),
                    'created_at' => $latestChat->created_at?->toIso8601String(),
                ] : null,
            ],
        ];
    }

    private function authenticateDeviceToken(Request $request): ?User
    {
        $plain = $this->bearerOrInput($request);
        if ($plain === '') {
            return null;
        }

        $record = AdminDeviceToken::with('user')
            ->where('token_hash', hash('sha256', $plain))
            ->where('expires_at', '>', now())
            ->first();

        $user = $record?->user;
        if (! $record || ! $user || ! Portal::allows(Portal::ADMIN, $user)) {
            return null;
        }

        $record->forceFill([
            'last_used_at' => now(),
            'expires_at' => now()->addDays(self::TOKEN_TTL_DAYS),
        ])->save();

        return $user;
    }

    private function bearerOrInput(Request $request): string
    {
        return trim((string) ($request->bearerToken() ?: $request->input('token', '')));
    }
}
