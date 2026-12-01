<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Domain;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Service;
use App\Services\DashboardService;
use App\Services\Security\AuditVerifier;
use App\Support\Currency;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(DashboardService $dashboard)
    {
        return [
            'currency' => Currency::BASE,
            'overdue_invoices' => Invoice::where('status', 'unpaid')->whereDate('due_date', '<', today())->count(),
            'pending_orders' => Order::where('status', 'pending')->count(),
            'suspended_services' => Service::where('status', 'suspended')->count(),
            'pending_cancellations' => \App\Services\CancellationService::pending(Service::query())->count(),
            'pending_module_actions' => $dashboard->pendingModuleActions(),
            // Where the tile goes: services first, the domain list when only domains wait.
            'pending_module_actions_split' => $dashboard->pendingModuleActionsSplit(),
            'billing' => $dashboard->billing(),
            'charts' => [
                'today' => $dashboard->chart('today'),
                'month' => $dashboard->chart('month'),
                'year' => $dashboard->chart('year'),
            ],
            'automation' => $dashboard->automation(),
            'health' => $dashboard->health(),
            'client_activity' => $dashboard->clientActivity(),
            'activity' => $dashboard->recentActivity(),
            'servers' => $dashboard->servers(),
            'attention' => [
                'services' => Service::with('client:id,name', 'product:id,name')
                    ->whereIn('provision_status', ['failed', 'manual_required', 'awaiting_accept'])->latest()->limit(10)->get(),
                'domains' => Domain::with('client:id,name')
                    ->whereIn('provision_status', ['failed', 'manual_required'])->latest()->limit(10)->get(),
            ],
        ];
    }

    public function activity(Request $request)
    {
        return $this->activityQuery($request)->paginate(50);
    }

    public function verifyActivity(AuditVerifier $verifier)
    {
        $result = $verifier->verify();
        ActivityLog::record('audit.verified', context: ['ok' => $result['ok'], 'checked' => $result['checked']]);

        return $result;
    }

    public function exportActivity(Request $request)
    {
        $rows = $this->activityQuery($request)->limit(5000)->get();
        ActivityLog::record('audit.exported', context: ['count' => $rows->count()]);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['ID', 'Timestamp', 'Actor', 'Actor Email', 'Role', 'Action', 'Subject', 'IP', 'User Agent', 'Context']);
            foreach ($rows as $row) {
                fputcsv($out, [
                    $row->id,
                    $row->created_at?->toIso8601String(),
                    $row->user?->name ?? 'System',
                    $row->user?->email ?? '',
                    $row->user?->role ?? '',
                    $row->action,
                    $row->subject_type ? class_basename($row->subject_type).' #'.$row->subject_id : '',
                    $row->ip ?? '',
                    $row->user_agent ?? '',
                    $row->context ? json_encode($row->context, JSON_UNESCAPED_SLASHES) : '',
                ]);
            }
            fclose($out);
        }, 'audit-trail-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function activityQuery(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $category = (string) $request->query('category', '');

        $prefixes = match ($category) {
            'auth' => ['login.', 'admin.', 'client.login', 'client.impersonat', 'logout', 'password.'],
            'access' => ['access.'],
            'secrets' => ['secret.'],
            'staff' => ['staff.'],
            'settings' => ['settings.', 'gateway.', 'registrar.', 'server.', 'audit.'],
            default => [],
        };

        return ActivityLog::with('user:id,name,email,role')
            ->when($prefixes !== [], fn ($query) => $query->where(function ($w) use ($prefixes) {
                foreach ($prefixes as $prefix) {
                    $w->orWhere('action', 'like', "{$prefix}%");
                }
            }))
            ->when($q !== '', fn ($query) => $query->where(function ($w) use ($q) {
                $w->where('action', 'like', "%{$q}%")
                    ->orWhere('ip', 'like', "%{$q}%")
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%"));
            }))
            ->latest('id');
    }

    public function meta()
    {
        $names = fn (string $key) => collect(config("billing.{$key}"))
            ->map(fn ($item, $code) => ['code' => $code, 'name' => $item['name'], 'connected' => (bool) $item['class']])
            ->values();

        return [
            'currency' => Currency::BASE,
            'default_currency' => Currency::default(),
            'usd_rate' => Currency::bdtRate('USD'),
            'cycles' => array_keys(config('billing.cycles')),
            'modules' => $names('provisioning_modules'),
            'registrars' => $names('registrars'),
            'ticket_departments' => config('billing.ticket_departments'),
        ];
    }
}
