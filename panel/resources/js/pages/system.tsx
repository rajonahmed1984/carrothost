import { useMutation } from '@tanstack/react-query';
import { CheckCircle2, Download, ShieldAlert, ShieldCheck } from 'lucide-react';
import { useState } from 'react';
import { api, basePath, errorMessage } from '../api';
import { alertDialog } from '../dialog';
import { Button, PagedTable } from '../ui';

type LogEntry = {
    id: number;
    action: string;
    subject_type: string | null;
    subject_id: number | null;
    ip: string | null;
    user_agent: string | null;
    created_at: string;
    user: { id: number; name: string; email: string; role: string } | null;
    context: Record<string, unknown> | null;
};

type VerifyResult = { ok: boolean; checked: number; problems: string[] };

const CATEGORIES = [
    { key: '', label: 'All Events' },
    { key: 'auth', label: 'Auth & Sessions' },
    { key: 'access', label: 'Access Control' },
    { key: 'secrets', label: 'Secrets' },
    { key: 'staff', label: 'Staff & Users' },
    { key: 'settings', label: 'Settings & Audit' },
];

export function ActivityPage() {
    const [search, setSearch] = useState('');
    const [category, setCategory] = useState('');
    const [verifyResult, setVerifyResult] = useState<VerifyResult | null>(null);

    const verify = useMutation({
        mutationFn: async () => (await api.post<VerifyResult>('/activity/verify')).data,
        onSuccess: setVerifyResult,
        onError: (e) => alertDialog(errorMessage(e)),
    });

    const params: Record<string, string> = {
        ...(search ? { q: search } : {}),
        ...(category ? { category } : {}),
    };

    const exportUrl = `${basePath}/api/activity/export${
        Object.keys(params).length ? `?${new URLSearchParams(params).toString()}` : ''
    }`;

    return (
        <div className="space-y-4">
            {verifyResult && (
                <div
                    role="status"
                    className={`flex items-start gap-2.5 rounded-xl border px-4 py-3 text-sm ${
                        verifyResult.ok
                            ? 'border-emerald-200 bg-emerald-50 text-emerald-900'
                            : 'border-rose-200 bg-rose-50 text-rose-900'
                    }`}
                >
                    {verifyResult.ok ? (
                        <CheckCircle2 size={18} className="mt-0.5 shrink-0 text-emerald-600" />
                    ) : (
                        <ShieldAlert size={18} className="mt-0.5 shrink-0 text-rose-600" />
                    )}
                    <div className="min-w-0 flex-1">
                        {verifyResult.ok ? (
                            <>
                                <strong>Audit chain verified:</strong> {verifyResult.checked} tamper-evident entries checked with zero breaks.
                            </>
                        ) : (
                            <>
                                <strong>Audit chain integrity alert:</strong> {verifyResult.problems.join('; ')}
                            </>
                        )}
                    </div>
                </div>
            )}

            <PagedTable<LogEntry>
                url="/activity"
                noun="entries"
                search={{ value: search, onChange: setSearch, placeholder: 'Search action, actor or IP...' }}
                tabs={{ value: category, onChange: setCategory, options: CATEGORIES }}
                params={params}
                action={
                    <div className="flex flex-wrap items-center gap-2">
                        <Button type="button" variant="ghost" disabled={verify.isPending} onClick={() => verify.mutate()}>
                            <ShieldCheck size={14} /> {verify.isPending ? 'Verifying...' : 'Verify Integrity'}
                        </Button>
                        <a
                            href={exportUrl}
                            className="ui-btn ui-btn-secondary inline-flex items-center gap-1.5 text-xs"
                        >
                            <Download size={14} /> Export CSV
                        </a>
                    </div>
                }
                empty="No activity matches this filter."
                columns={[
                    {
                        header: 'When',
                        cell: (l) => (
                            <span className="whitespace-nowrap text-xs text-slate-600 tabular-nums">
                                {new Date(l.created_at).toLocaleString()}
                            </span>
                        ),
                    },
                    {
                        header: 'Actor',
                        cell: (l) => (
                            <div className="text-xs">
                                <div className="font-medium text-slate-900">{l.user?.name ?? 'System'}</div>
                                {l.user?.email && <div className="text-slate-500">{l.user.email}</div>}
                            </div>
                        ),
                    },
                    {
                        header: 'Action',
                        cell: (l) => (
                            <div>
                                <div className="font-medium text-slate-900">
                                    {typeof l.context?.description === 'string' ? l.context.description : l.action}
                                </div>
                                {l.context && !l.context.description && (
                                    <div className="max-w-md truncate font-mono text-[11px] text-slate-500">
                                        {JSON.stringify(l.context)}
                                    </div>
                                )}
                            </div>
                        ),
                    },
                    {
                        header: 'Subject',
                        cell: (l) => (
                            <span className="text-xs text-slate-600">
                                {l.subject_type ? `${l.subject_type.split('\\').pop()} #${l.subject_id}` : '-'}
                            </span>
                        ),
                    },
                    {
                        header: 'IP Address',
                        cell: (l) => <span className="font-mono text-xs text-slate-600">{l.ip ?? '-'}</span>,
                    },
                ]}
            />
        </div>
    );
}
