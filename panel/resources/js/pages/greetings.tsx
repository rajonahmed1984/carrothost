import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import type { AxiosError } from 'axios';
import { Pencil, RotateCcw, Send, Square } from 'lucide-react';
import { useState } from 'react';
import { api, errorMessage } from '../api';
import { alertDialog, ask } from '../dialog';
import { Button, Card, QueryState, Status, Table } from '../ui';
import { Switch, TemplateEditor } from './email-templates';

type Template = { key: string; name: string; date: string | null; next: string | null; subject: string; is_active: boolean; customized: boolean; last_sent_at: string | null };
type Sending = {
    id: number; name: string; subject: string; audience: string; status: 'sending' | 'done' | 'stopped'; created_at: string;
    total: number; sent: number; failed: number; automatic: boolean; by: string | null; error: string | null;
};
type Audience = 'all' | 'active';
type Data = { templates: Template[]; audiences: Record<Audience, number>; unsubscribed: number; hour: number; per_minute: number; history: Sending[] };

const day = (date: string) => new Date(`${date}T00:00:00`).toLocaleDateString('en-GB', { day: 'numeric', month: 'long', year: 'numeric' });
const when = (iso: string) => new Date(iso).toLocaleString('en-GB', { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });

/** Admin > System > Greetings: yearly greetings that go out by themselves, and the ones sent by hand. */
export function GreetingsPage() {
    const qc = useQueryClient();
    const query = useQuery({
        queryKey: ['greetings'],
        queryFn: async () => (await api.get<Data>('/greetings')).data,
        refetchInterval: (q) => (q.state.data?.history.some((g) => g.status === 'sending') ? 10000 : false),
    });
    const [audience, setAudience] = useState<Audience>('all');
    const [editing, setEditing] = useState<string | null>(null);
    const done = (data: Data) => qc.setQueryData(['greetings'], data);
    const fail = (e: unknown) => void alertDialog(errorMessage(e));

    const toggle = useMutation({
        mutationFn: ({ key, on }: { key: string; on: boolean }) => api.post(`/settings/email-templates/${key}/toggle`, { is_active: on }),
        onSettled: () => qc.invalidateQueries({ queryKey: ['greetings'] }),
        onError: fail,
    });
    const send = useMutation({
        mutationFn: async ({ key, audience: to, repeat }: { key: string; audience: Audience; repeat: boolean }) => (await api.post<Data>(`/greetings/${key}/send`, { audience: to, confirm_repeat: repeat })).data,
        onSuccess: done,
        onError: (e, vars): void => {
            const repeat = (e as AxiosError<{ errors?: Record<string, string[]> }>).response?.data?.errors?.confirm_repeat?.[0];
            if (repeat) ask(`${repeat} Send it again?`, () => { send.mutate({ ...vars, repeat: true }); });
            else fail(e);
        },
    });
    const act = useMutation({
        mutationFn: async ({ id, action }: { id: number; action: 'stop' | 'retry' }) => (await api.post<Data>(`/greetings/${id}/${action}`)).data,
        onSuccess: done,
        onError: fail,
    });

    const d = query.data;
    const switchAuto = (t: Template, on: boolean) => {
        if (!on || !d) return toggle.mutate({ key: t.key, on });
        const now = new Date();
        const today = t.date === `${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
        ask(
            `Email "${t.name}" to all clients (${d.audiences.all} now) every year by itself?\n\n${today ? `Today is the day: unless it already went out, it starts within a minute, or at ${d.hour}:00 AM if that is still to come.` : `The next one goes out on ${day(t.next!)} at ${d.hour}:00 AM.`}`,
            () => toggle.mutate({ key: t.key, on }),
        );
    };
    const sendNow = (t: Template) => d && ask(
        `Send "${t.subject}" to ${d.audiences[audience]} client(s) now?\n\nEmails that have gone out cannot be taken back. Use Edit to read it or send yourself a test first.`,
        () => send.mutate({ key: t.key, audience, repeat: false }),
    );

    const list = (templates: Template[]) => (
        <ul className="divide-y divide-slate-100">
            {templates.map((t) => (
                <li key={t.key} className="flex flex-wrap items-center gap-3 px-4 py-3">
                    <div className="min-w-0 flex-1 basis-60">
                        <div className="flex flex-wrap items-center gap-1.5">
                            <span className="text-sm font-semibold text-slate-900">{t.name}</span>
                            {t.customized && <span className="rounded-full bg-sky-100 px-2 py-0.5 text-[10px] font-bold text-sky-700">Customized</span>}
                        </div>
                        <div className="truncate text-xs text-slate-600">{t.subject}</div>
                        <div className="text-xs text-slate-500">
                            {t.next && (t.is_active ? `Next: ${day(t.next)}` : `Automatic sending is off (${day(t.next)})`)}
                            {t.next && t.last_sent_at && ' · '}
                            {t.last_sent_at ? `Last sent ${when(t.last_sent_at)}` : !t.next && 'Not sent yet'}
                        </div>
                    </div>
                    {t.date && (
                        <span className="inline-flex items-center gap-2 text-xs font-semibold text-slate-600">
                            Auto <Switch name={`Send ${t.name} every year`} on={t.is_active} disabled={toggle.isPending} onChange={(on) => switchAuto(t, on)} />
                        </span>
                    )}
                    <Button type="button" variant="ghost" onClick={() => setEditing(t.key)}><Pencil size={14} /> Edit</Button>
                    <Button type="button" variant={t.date ? 'ghost' : 'primary'} disabled={send.isPending} onClick={() => sendNow(t)}><Send size={14} /> Send now</Button>
                </li>
            ))}
        </ul>
    );

    return (
        <QueryState query={query}>
            {d && (
                <div className="space-y-4">
                    <Card title="Who gets Send now">
                        <div className="flex flex-wrap items-center gap-x-6 gap-y-2 px-4 py-3 text-sm text-slate-700">
                            {([['all', 'All clients except closed accounts'], ['active', 'Only clients with an active service or domain']] as const).map(([value, text]) => (
                                <label key={value} className="flex cursor-pointer items-center gap-2">
                                    <input type="radio" name="audience" checked={audience === value} onChange={() => setAudience(value)} />
                                    {text} ({d.audiences[value]})
                                </label>
                            ))}
                            <span className="text-xs text-slate-500">Emails go out {d.per_minute} a minute. Automatic ones go to all clients. Every email has an unsubscribe link{d.unsubscribed > 0 && `; ${d.unsubscribed} client(s) have unsubscribed and are left out`}.</span>
                        </div>
                    </Card>
                    <div className="grid items-start gap-4 xl:grid-cols-2">
                        <Card title="Fixed date: sent by itself every year">{list(d.templates.filter((t) => t.date))}</Card>
                        <Card title="Date changes: you press Send now">{list(d.templates.filter((t) => !t.date))}</Card>
                    </div>
                    <Card title="Sent greetings">
                        <Table
                            rows={d.history}
                            empty="No greeting has been sent yet."
                            columns={[
                                { header: 'Greeting', cell: (g) => <div><div className="font-semibold text-slate-900">{g.name}</div><div className="text-xs text-slate-500">{g.automatic ? 'Automatic' : `Sent by ${g.by ?? 'a removed user'}`}</div></div> },
                                { header: 'Started', cell: (g) => when(g.created_at) },
                                { header: 'To', cell: (g) => (g.audience === 'active' ? 'Active clients' : 'All clients') },
                                { header: 'Sent', cell: (g) => <div>{g.sent} of {g.total}{g.failed > 0 && <div className="max-w-60 text-xs text-rose-600">{g.failed} failed: {g.error}</div>}</div> },
                                { header: 'Status', cell: (g) => <Status value={g.status} /> },
                                {
                                    header: '', align: 'right', cell: (g) => g.status === 'sending'
                                        ? <Button variant="link-danger" disabled={act.isPending} onClick={() => ask(`Stop "${g.name}"? The ${g.total - g.sent - g.failed} email(s) not sent yet will not go out.`, () => act.mutate({ id: g.id, action: 'stop' }))}><Square size={12} /> Stop</Button>
                                        : g.status === 'done' && g.failed > 0 && <Button variant="link" disabled={act.isPending} onClick={() => ask(`Send the ${g.failed} failed email(s) again?`, () => act.mutate({ id: g.id, action: 'retry' }))}><RotateCcw size={12} /> Retry failed</Button>,
                                },
                            ]}
                        />
                    </Card>
                    {editing && <TemplateEditor templateKey={editing} onClose={() => setEditing(null)} />}
                </div>
            )}
        </QueryState>
    );
}
