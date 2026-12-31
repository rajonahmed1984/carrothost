<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\ProvisionService;
use App\Models\ActivityLog;
use App\Models\Client;
use App\Models\Domain;
use App\Models\Order;
use App\Models\Service;
use App\Models\ServiceUpgrade;
use App\Provisioning\AccountCredentials;
use App\Services\AdminNotifier;
use App\Services\BillingService;
use App\Services\CustomerMailer;
use App\Services\DomainRegistrar;
use App\Services\InvoiceActions;
use App\Services\ServiceTools;
use App\Support\DomainContact;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class OrderController extends Controller
{
    public function index(Request $request)
    {
        // services/domains: just the ids, so Manage can open the item on the client's page.
        return Order::with(['client:id,name,email', 'invoices:id,order_id,number,status,total', 'services:id,order_id', 'domains:id,order_id'])
            ->withCount(['services', 'domains'])
            ->when($request->query('status'), function ($q, $status) {
                if ($status === 'all_active') {
                    return $q->whereIn('status', ['active', 'pending']);
                }
                if ($status === 'all') {
                    return $q;
                }
                return $q->where('status', $status);
            })
            ->when($request->query('q'), function ($q, $search) {
                $q->where(function ($w) use ($search) {
                    $w->where('id', 'like', "%{$search}%")
                        ->orWhere('order_number', 'like', "%{$search}%")
                        ->orWhere('amount', 'like', "%{$search}%")
                        ->orWhere('payment_method', 'like', "%{$search}%")
                        ->orWhereHas('client', fn ($c) => $c->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"));
                });
            })
            ->latest()
            ->paginate(min($request->integer('per_page', 25), 100));
    }

    public function show(Order $order)
    {
        $order->load([
            'client',
            'services.product:id,name,type,module,server_id',
            'services.server:id,name',
            'domains',
            'invoices:id,order_id,number,status,total,due_date',
        ]);
        $used = [];

        return [
            ...$order->toArray(),
            // A product or cycle change raised from a service has no services of its own.
            'upgrades' => $this->upgradesOf($order)->map(fn (ServiceUpgrade $u) => [
                'id' => $u->id,
                'service_id' => $u->service_id,
                'domain' => $u->service?->domain,
                'old_product' => $u->oldProduct?->name,
                'new_product' => $u->newProduct?->name,
                'old_cycle' => $u->old_cycle,
                'new_cycle' => $u->new_cycle,
                'new_recurring_amount' => $u->new_recurring_amount,
                'amount_due' => $u->amount_due,
                'status' => $u->status,
            ])->values(),
            // What each domain still needs before it can go to the registrar (empty = nothing).
            'registration_gaps' => $order->domains->mapWithKeys(fn ($d) => [$d->id => DomainContact::gaps($d->setRelation('client', $order->client))]),
            // Orders placed before the amount was saved fall back to their invoices.
            'amount' => (float) $order->amount > 0 ? $order->amount : number_format((float) $order->invoices->sum('total'), 2, '.', ''),
            // A fresh, unique username and a strong password for each account not yet created.
            // A service waiting for accept was never created, even when it has a username: the
            // username is only the one planned for it, so it is offered for editing.
            'setup' => $order->services->filter(fn (Service $s) => ! $s->remote_id || $s->provision_status === 'awaiting_accept')->mapWithKeys(function (Service $s) use (&$used) {
                // A hand-made VPS: the provider's root login, entered by the admin.
                if ($s->product->isManualVps()) {
                    return [$s->id => [
                        'username' => $s->credentials['username'] ?? 'root',
                        'password' => $s->credentials['password'] ?? '',
                        'port' => (int) ($s->credentials['port'] ?? 22),
                        'server_id' => null,
                        'module' => $s->product->module,
                        'manual_vps' => true,
                    ]];
                }
                $username = $s->credentials['username'] ?? ($s->provision_status === 'awaiting_accept' ? $s->remote_id : null);
                if (! $username) {
                    $username = AccountCredentials::username((string) ($s->domain ?: $s->product->name), $s->id);
                    // Two accounts in one order must not get the same name.
                    for ($n = 1; in_array($username, $used, true); $n++) {
                        $username = substr($username, 0, 8 - strlen((string) $n)).$n;
                    }
                }
                $used[] = $username;

                return [$s->id => [
                    'username' => $username,
                    'password' => AccountCredentials::password(),
                    'server_id' => $s->server_id ?? $s->product->server_id,
                    'module' => $s->product->module,
                ]];
            }),
        ];
    }

    /**
     * Sets up the services waiting for an admin, with the username, password and server chosen
     * on the order page. Without "Run Module Create" they are only marked active (set up by hand).
     * Domains go to their registrar first with "Send to Registrar"; if one fails, nothing else is
     * done and the order stays as it was, so it can be accepted again.
     */
    public function accept(Request $request, Order $order, CustomerMailer $mailer, DomainRegistrar $registrar)
    {
        // Registering spends money, so two clicks must not run side by side.
        $lock = Cache::lock("order-accept:{$order->id}", 600);
        if (! $lock->get()) {
            throw ValidationException::withMessages(['order' => 'This order is being accepted right now. Wait a moment, then reload the page.']);
        }

        try {
            return $this->acceptOrder($request, $order->refresh(), $mailer, $registrar);
        } finally {
            $lock->release();
        }
    }

    private function acceptOrder(Request $request, Order $order, CustomerMailer $mailer, DomainRegistrar $registrar)
    {
        $data = $request->validate([
            'run_module_create' => 'boolean',
            'send_welcome_email' => 'boolean',
            'send_to_registrar' => 'boolean',
            'send_confirmation_email' => 'boolean',
            // Set once the admin agreed to register domains whose invoice is still unpaid.
            'confirm_unpaid' => 'boolean',
            'services' => 'array',
            'services.*.id' => 'required|integer',
            // Hosting usernames are checked below; a VPS login can be root, ubuntu, Administrator...
            'services.*.username' => ['nullable', 'string', 'max:32', 'regex:/^[A-Za-z_][A-Za-z0-9._-]*$/'],
            'services.*.password' => 'nullable|string|min:6|max:128',
            'services.*.port' => 'nullable|integer|between:1,65535',
            // The registrar each domain goes to; null means none (handled by hand).
            'domains' => 'array',
            'domains.*.id' => 'required|integer',
            'domains.*.registrar' => ['nullable', Rule::in(array_keys(config('billing.registrars')))],
            'services.*.server_id' => 'nullable|integer|exists:servers,id',
            // A VPS's hostname and IP, set while accepting.
            'services.*.hostname' => ['nullable', 'string', 'max:253', 'regex:/^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/i'],
            'services.*.dedicated_ip' => 'nullable|ip',
        ], [
            'services.*.username.regex' => 'A username starts with a letter and has only letters, digits, dots, dashes and underscores.',
            'services.*.hostname.regex' => 'Enter a hostname like vps.example.com.',
        ]);
        $runModule = $request->boolean('run_module_create', true);
        $welcome = $request->boolean('send_welcome_email', true);
        $chosen = collect($data['services'] ?? [])->keyBy('id');
        $number = $order->order_number ?: $order->id;

        if (in_array($order->status, ['cancelled', 'fraud'], true)) {
            throw ValidationException::withMessages(['order' => "Order #{$number} is marked {$order->status}, so it cannot be accepted. Set it back to Pending first."]);
        }

        // Accepting sets up everything not set up yet, paid or not: services waiting for
        // acceptance, and ones still waiting on the first payment or on an admin. Paying later does not
        // create them twice, since a service already queued or created is skipped then.
        $waiting = $order->services()
            ->whereIn('status', ['pending', 'active'])
            ->where(fn ($q) => $q->where('provision_status', 'awaiting_accept')
                // A service may carry its planned username before the account exists.
                ->orWhere(fn ($q) => $q->whereNull('remote_id')->whereIn('provision_status', ['none', 'manual_required', 'failed'])))
            ->get();

        // Domains not registered, transferred or recorded by hand yet.
        $domains = $order->domains()->with('client')->where('status', 'pending')->where('provision_status', '!=', 'done')->get();
        $upgrades = $this->upgradesOf($order)->where('status', 'pending');

        if ($waiting->isEmpty() && $domains->isEmpty() && $upgrades->isNotEmpty()) {
            $order->update(['status' => 'active']);
            foreach ($upgrades as $upgrade) {
                app(ServiceTools::class)->applyAccepted($upgrade);
            }
            ActivityLog::record('order.accepted', $order);

            return $this->show($order->refresh());
        }

        // A pending order with nothing left to do (its domain was registered by hand, say) is just accepted.
        if ($waiting->isEmpty() && $domains->isEmpty() && $order->status !== 'pending') {
            throw ValidationException::withMessages(['order' => $this->nothingToAccept($order)]);
        }

        foreach ($waiting as $service) {
            $username = $chosen[$service->id]['username'] ?? null;
            if ($service->product->isManualVps()) {
                // The welcome email is the client's only copy of the login, so it must be complete.
                $pick = $chosen[$service->id] ?? [];
                if ($welcome && (empty($pick['dedicated_ip'] ?? $service->dedicated_ip) || empty($pick['password'] ?? $service->credentials['password'] ?? null))) {
                    throw ValidationException::withMessages(["services.{$service->id}.dedicated_ip" => "Enter the VPS's IP and root password before sending the welcome email, or untick Send Welcome Email."]);
                }

                continue;
            }
            if ($username && ! preg_match(AccountCredentials::USERNAME_PATTERN, $username)) {
                throw ValidationException::withMessages(["services.{$service->id}.username" => 'A username starts with a letter and has only lowercase letters and digits.']);
            }
            if ($username && AccountCredentials::taken($username, $service->id)) {
                throw ValidationException::withMessages(["services.{$service->id}.username" => "The username {$username} is already used by another account."]);
            }
        }

        $this->fulfilDomains($order, $domains, $data, $registrar);

        $order->update(['status' => 'active']);

        foreach ($waiting as $service) {
            $pick = $chosen[$service->id] ?? [];
            $manualVps = $service->product->isManualVps();
            // A planned username is only a plan until the account is created.
            $credentials = array_filter([
                'username' => $pick['username'] ?? ($manualVps ? 'root' : $service->remote_id),
                'password' => $pick['password'] ?? null,
                'port' => $manualVps ? (int) ($pick['port'] ?? 22) : null,
            ]);
            $changes = ['status' => 'active'];
            // Accepted before payment: it falls due with the order's invoice, as with set-up-on-order
            // products, so overdue suspension catches it if that invoice is never paid. Paying it moves the date on.
            if (! $service->next_due_date && ($dueWith = $order->invoices()->where('status', 'unpaid')->oldest('id')->first())) {
                $changes['next_due_date'] = $dueWith->due_date;
                $changes['renewal_invoiced_for'] = $dueWith->due_date;
            }
            if ($credentials) {
                $changes['credentials'] = $credentials;
            }
            if (! empty($pick['server_id'])) {
                $changes['server_id'] = $pick['server_id'];
            }
            if (! empty($pick['hostname'])) {
                $changes['domain'] = strtolower($pick['hostname']);
            }
            if (array_key_exists('dedicated_ip', $pick)) {
                $changes['dedicated_ip'] = $pick['dedicated_ip'] ?: null;
            }

            if ($runModule && ! $manualVps) {
                // Cleared so the create job runs: it skips accounts that already have a remote id.
                $service->update([...$changes, 'remote_id' => null, 'provision_status' => 'queued']);
                ProvisionService::dispatch($service->id, 'create', $welcome);
            } else {
                // Set up by hand: keep the login given here as the account's. A VPS is known by its
                // hostname (many share the user root).
                $remote = $manualVps ? ($changes['domain'] ?? $service->domain ?: $changes['dedicated_ip'] ?? $service->dedicated_ip) : null;
                $service->update([...$changes, 'provision_status' => 'done', 'remote_id' => $remote ?: ($credentials['username'] ?? $service->remote_id)]);
                if ($welcome && $credentials) {
                    $mailer->serviceWelcome($service->refresh());
                }
            }
        }

        ActivityLog::record('order.accepted', $order);
        if ($request->boolean('send_confirmation_email', true)) {
            $mailer->orderAccepted($order);
        }
        app(AdminNotifier::class)->orderAccepted($order);

        return $this->show($order->refresh());
    }

    /**
     * Saves the registrar chosen for each domain and, when asked, registers or transfers it there.
     * One not sent stays pending and shows as waiting for an admin.
     *
     * @param  Collection<int, Domain>  $domains
     */
    private function fulfilDomains(Order $order, Collection $domains, array $data, DomainRegistrar $registrar): void
    {
        $picks = collect($data['domains'] ?? [])->keyBy('id');
        foreach ($domains as $domain) {
            if ($picks->has($domain->id)) {
                $domain->registrar = $picks[$domain->id]['registrar'] ?? null;
            }
        }

        // Without a registrar the domain is handled by hand.
        $send = ($data['send_to_registrar'] ?? false) ? $domains->filter(fn (Domain $d) => (bool) $d->registrar) : collect();

        // Everything is checked before the first one is sent, since sending cannot be undone.
        $contacts = [];
        foreach ($send as $domain) {
            if ($gaps = DomainContact::gaps($domain)) {
                throw ValidationException::withMessages(['domains' => "{$domain->name} cannot go to the registrar yet. Missing: ".implode(', ', $gaps).'. Fill these in, or untick Send to Registrar.']);
            }
            if ($domain->action === 'transfer' && ! $domain->epp_code) {
                throw ValidationException::withMessages(['domains' => "{$domain->name} has no EPP (auth) code, so the transfer cannot start. Add it on the domain page, or untick Send to Registrar."]);
            }
            $contacts[$domain->id] = DomainContact::validate(new Request(['contact' => DomainContact::defaults($domain->client)]));
        }

        $unpaid = $order->invoices()->where('status', 'unpaid')->get();
        if ($send->isNotEmpty() && $unpaid->isNotEmpty() && ! ($data['confirm_unpaid'] ?? false)) {
            $due = $unpaid->map(fn ($i) => "#{$i->number} ({$i->currency} ".number_format((float) app(BillingService::class)->balanceDue($i), 2).' due)')->implode(', ');
            throw ValidationException::withMessages(['confirm_unpaid' => ($unpaid->count() > 1 ? "Invoices {$due} are" : "Invoice {$due} is")
                .' not paid yet. Sending '.$send->pluck('name')->implode(', ').' to the registrar now spends your registrar balance.']);
        }

        foreach ($domains as $domain) {
            $domain->save();
            if (! $send->contains('id', $domain->id)) {
                $domain->update(['provision_status' => 'manual_required']);

                continue;
            }

            try {
                if ($registrar->orderId($domain, fresh: true)) {
                    // Already there, for example when an earlier try timed out: never pay for it twice.
                    $domain->update(['provision_status' => 'done']);
                    $registrar->syncToPanel($domain);
                } elseif ($domain->action === 'transfer') {
                    $registrar->transfer($domain, $contacts[$domain->id], $domain->epp_code);
                } else {
                    $registrar->register($domain, $contacts[$domain->id], max(1, (int) $domain->years));
                }
            } catch (RuntimeException $e) {
                throw ValidationException::withMessages(['domains' => "{$domain->name} was not ".($domain->action === 'transfer' ? 'transferred' : 'registered').", so the order was not accepted. {$e->getMessage()} Fix this and accept again, or untick Send to Registrar to handle the domain by hand."]);
            }
        }
    }

    /** Why there is nothing to accept, item by item. */
    private function nothingToAccept(Order $order): string
    {
        $items = [
            ...$order->services()->with('product')->get()->map(fn (Service $s) => ($s->domain ?: $s->product?->name ?: 'Service').' is '
                .(in_array($s->provision_status, ['queued', 'running'], true) ? 'being set up' : $s->status)),
            ...$order->domains()->get()->map(fn (Domain $d) => "{$d->name} is ".($d->status === 'pending' ? 'waiting at the registrar' : $d->status)),
        ];

        return 'Order #'.($order->order_number ?: $order->id).' is already accepted and has nothing left to set up'.($items ? ': '.implode(', ', $items) : '').'.';
    }

    /** @return \Illuminate\Support\Collection<int, ServiceUpgrade> */
    private function upgradesOf(Order $order)
    {
        $invoices = $order->invoices()->pluck('id');

        return $invoices->isEmpty() ? collect() : ServiceUpgrade::with(['service:id,domain', 'oldProduct:id,name', 'newProduct:id,name'])
            ->whereIn('invoice_id', $invoices)
            ->get();
    }

    public function cancel(Order $order)
    {
        if ($order->status === 'cancelled') {
            throw ValidationException::withMessages(['order' => 'This order is already cancelled.']);
        }

        $order->update(['status' => 'cancelled']);
        $order->invoices()->where('status', 'unpaid')->update(['status' => 'cancelled']);
        ActivityLog::record('order.cancelled', $order);
        app(AdminNotifier::class)->orderCancelled($order);

        return $this->show($order);
    }

    public function store(Request $request, BillingService $billing)
    {
        $data = $request->validate([
            'client_id' => 'required|exists:clients,id',
            'services' => 'array',
            'services.*.product_id' => 'required|exists:products,id',
            'services.*.cycle' => ['required', Rule::in(array_keys(config('billing.cycles')))],
            'services.*.domain' => ['nullable', 'regex:/^([a-z0-9-]+\.)+[a-z]{2,}$/i'],
            'domains' => 'array',
            'domains.*.name' => ['required', 'regex:/^([a-z0-9-]+\.)+[a-z]{2,}$/i'],
            'domains.*.action' => 'required|in:register,transfer',
            'domains.*.years' => 'required|integer|between:1,10',
            'domains.*.epp_code' => 'nullable|string|max:255',
        ]);

        if (empty($data['services']) && empty($data['domains'])) {
            return response()->json(['message' => 'Add at least one service or domain.'], 422);
        }

        $order = $billing->createOrder(Client::findOrFail($data['client_id']), $data['services'] ?? [], $data['domains'] ?? []);
        ActivityLog::record('order.created', $order);

        return response()->json($order->load('invoices'), 201);
    }

    public function batchAction(Request $request, CustomerMailer $mailer, InvoiceActions $invoices)
    {
        $data = $request->validate([
            'order_ids' => 'required|array',
            'order_ids.*' => 'integer|exists:orders,id',
            'action' => 'required|in:accept,cancel,delete',
        ]);

        $orders = Order::whereIn('id', $data['order_ids'])->get();
        $skipped = [];

        foreach ($orders as $order) {
            if ($data['action'] === 'accept') {
                $waiting = $order->services()->where('provision_status', 'awaiting_accept')->get();
                foreach ($waiting as $service) {
                    $service->update(['provision_status' => 'queued']);
                    ProvisionService::dispatch($service->id, 'create');
                }
                $order->update(['status' => 'active']);
                ActivityLog::record('order.accepted', $order);
                $mailer->orderAccepted($order);
                app(AdminNotifier::class)->orderAccepted($order);
            } elseif ($data['action'] === 'cancel') {
                $order->update(['status' => 'cancelled']);
                $order->invoices()->where('status', 'unpaid')->update(['status' => 'cancelled']);
                ActivityLog::record('order.cancelled', $order);
                app(AdminNotifier::class)->orderCancelled($order);
            } elseif ($data['action'] === 'delete') {
                // The same as deleting one order: its invoices, services and domains go too, with the same checks.
                try {
                    $this->deleteOrder($order, $invoices);
                } catch (ValidationException $e) {
                    $skipped[] = '#'.($order->order_number ?: $order->id).': '.collect($e->errors())->flatten()->first();
                }
            }
        }

        $done = count($orders) - count($skipped);

        return response()->json([
            'ok' => true,
            'count' => $done,
            'skipped' => $skipped,
            'message' => $data['action'] === 'delete'
                ? "{$done} order(s) deleted.".($skipped ? ' Not deleted: '.implode(' ', $skipped) : '')
                : null,
        ]);
    }

    public function updateStatus(Request $request, Order $order)
    {
        $data = $request->validate([
            'status' => 'required|in:pending,active,fraud,cancelled',
        ]);

        $order->update(['status' => $data['status']]);
        ActivityLog::record('order.status_updated', $order, ['status' => $data['status']]);

        return $this->show($order);
    }

    public function resendVerification(Order $order)
    {
        $client = $order->client;
        if ($client) {
            $client->emailLogs()->create([
                'to' => $client->email,
                'subject' => 'Please Confirm Your Email Address - CarrotHost',
                'body' => "Hello {$client->name},\n\nPlease verify your email address to confirm ownership of your account.\n\nThank you,\nCarrotHost Team",
            ]);
        }
        ActivityLog::record('order.verification_resent', $order);

        return response()->json(['ok' => true]);
    }

    public function saveNotes(Request $request, Order $order)
    {
        $order->update(['notes' => $request->input('notes')]);
        return $this->show($order);
    }

    /**
     * Deletes the order with its services, domains and invoices, so nothing is left behind in the
     * client area. Refused once money came in or something was set up; cancel or terminate first.
     */
    public function destroy(Order $order, InvoiceActions $invoices)
    {
        $this->deleteOrder($order, $invoices);

        return response()->json(['ok' => true]);
    }

    private function deleteOrder(Order $order, InvoiceActions $invoices): void
    {
        $order->load(['services', 'domains', 'invoices']);

        if ($order->invoices->contains(fn ($i) => $i->payments()->exists())) {
            throw ValidationException::withMessages(['order' => 'This order has payments. Use Cancel & Refund instead of deleting it.']);
        }
        if ($live = $order->services->first(fn (Service $s) => $s->remote_id || in_array($s->provision_status, ['queued', 'running'], true))) {
            throw ValidationException::withMessages(['order' => 'The account '.($live->remote_id ?: $live->domain).' is set up (or being set up) on the server. Terminate it from the service page first, or cancel the order instead.']);
        }
        if ($order->domains->contains(fn ($d) => $d->registrar_order_id)) {
            throw ValidationException::withMessages(['order' => 'A domain in this order is registered at the registrar. Cancel the order instead.']);
        }

        DB::transaction(function () use ($order, $invoices) {
            // Deleting an invoice also returns any credit applied to it.
            $order->invoices->each(fn ($invoice) => $invoices->delete($invoice));
            ActivityLog::record('order.deleted', $order->client, [
                'order' => $order->order_number ?: $order->id,
                'services' => $order->services->map(fn ($s) => trim(($s->product?->name ?? 'Service').' '.$s->domain))->all(),
                'domains' => $order->domains->pluck('name')->all(),
                'invoices' => $order->invoices->pluck('number')->all(),
            ]);
            $order->services->each->delete();
            $order->domains->each->delete();
            $order->delete();
        });
    }
}
