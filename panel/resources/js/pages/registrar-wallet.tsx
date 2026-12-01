import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import {
    ArrowDown,
    ArrowLeft,
    ArrowUp,
    CheckCircle2,
    Download,
    ExternalLink,
    Pencil,
    Percent,
    Plus,
    RefreshCw,
    Trash2,
    Wallet,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { api, errorMessage, money } from '../api';
import { alertDialog, ask } from '../dialog';
import { Button, Card, ErrorNote, Field, Input, Modal, QueryState, Select } from '../ui';
import { StatCards } from './client-tabs';
import {
    actions,
    ConnectionStatus,
    DomainPicker,
    inCurrency,
    label,
    refreshKeys,
    RegistrarForm,
    SyncButton,
    TestButton,
    txnStyle,
    type Charge,
    type Deposit,
    type Ledger,
    type Registrar,
    type RegistrarTxn,
    type TxnPage,
} from './registrars';

const DEPOSIT_METHODS = [
    { value: 'bkash', label: 'bKash' },
    { value: 'card', label: 'Card' },
    { value: 'bank', label: 'Bank Transfer' },
    { value: 'other', label: 'Other' },
];

type DepositPrefill = {
    paid_on?: string;
    method?: string;
    amount_bdt?: string;
    fee_bdt?: string;
    credited?: string;
    reference?: string;
    note?: string;
};

function DepositModal({
    registrar,
    deposit,
    prefill,
    onClose,
    onSaved,
}: {
    registrar: Registrar;
    deposit: Deposit | null;
    prefill?: DepositPrefill | null;
    onClose: () => void;
    onSaved: () => void;
}) {
    const today = new Date().toISOString().slice(0, 10);
    const feePct = registrar.fee_percent ?? 0;
    const isBdt = registrar.currency === 'BDT';

    const [form, setForm] = useState({
        paid_on: deposit?.paid_on ?? prefill?.paid_on ?? today,
        method: deposit?.method ?? prefill?.method ?? 'card',
        amount_bdt: deposit?.amount_bdt ?? prefill?.amount_bdt ?? '',
        fee_bdt: deposit?.fee_bdt ?? prefill?.fee_bdt ?? '',
        credited: deposit?.credited ?? prefill?.credited ?? '',
        reference: deposit?.reference ?? prefill?.reference ?? '',
        note: deposit?.note ?? prefill?.note ?? '',
    });

    const calcFee = (amountStr: string) => {
        const n = Number(amountStr);
        if (!Number.isFinite(n) || n <= 0) return '0.00';

        return ((n * feePct) / 100).toFixed(2);
    };

    const handleAmountChange = (val: string) => {
        setForm((prev) => ({
            ...prev,
            amount_bdt: val,
            fee_bdt: !deposit && feePct > 0 ? calcFee(val) : prev.fee_bdt,
            credited: !deposit && isBdt ? val : prev.credited,
        }));
    };

    const save = useMutation({
        mutationFn: async () => {
            const payload = {
                ...form,
                fee_bdt: form.fee_bdt === '' ? '0' : form.fee_bdt,
            };
            if (deposit) {
                return (await api.put(`/registrars/${registrar.code}/deposits/${deposit.id}`, payload)).data;
            }

            return (await api.post(`/registrars/${registrar.code}/deposits`, payload)).data;
        },
        onSuccess: () => {
            onSaved();
            onClose();
        },
    });

    const totalCost = (Number(form.amount_bdt || 0) + Number(form.fee_bdt || 0)).toFixed(2);

    return (
        <Modal title={deposit ? 'Edit Deposit' : `Record Deposit · ${registrar.name}`} onClose={onClose}>
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    save.mutate();
                }}
                className="space-y-3"
            >
                <div className="grid gap-3 sm:grid-cols-2">
                    <Field label="Date">
                        <Input type="date" required value={form.paid_on} onChange={(e) => setForm({ ...form, paid_on: e.target.value })} />
                    </Field>
                    <Field label="Method">
                        <Select value={form.method} onChange={(e) => setForm({ ...form, method: e.target.value })}>
                            {DEPOSIT_METHODS.map((m) => (
                                <option key={m.value} value={m.value}>
                                    {m.label}
                                </option>
                            ))}
                        </Select>
                    </Field>
                </div>

                <div className="grid gap-3 sm:grid-cols-2">
                    <Field label="Amount (BDT)">
                        <Input
                            type="number"
                            required
                            min="0.01"
                            step="0.01"
                            placeholder="e.g. 3200"
                            value={form.amount_bdt}
                            onChange={(e) => handleAmountChange(e.target.value)}
                        />
                    </Field>
                    <Field label="Fee (BDT)">
                        <Input
                            type="number"
                            min="0"
                            step="0.01"
                            placeholder="0.00"
                            value={form.fee_bdt}
                            onChange={(e) => setForm({ ...form, fee_bdt: e.target.value })}
                        />
                        {feePct > 0 && (
                            <button
                                type="button"
                                className="mt-1 cursor-pointer text-[11px] font-medium text-accent hover:underline"
                                onClick={() => setForm((f) => ({ ...f, fee_bdt: calcFee(f.amount_bdt) }))}
                            >
                                Apply {feePct}% ({calcFee(form.amount_bdt)})
                            </button>
                        )}
                    </Field>
                </div>

                <div className="grid gap-3 sm:grid-cols-2">
                    <Field label={`Credited at ${registrar.name} (${registrar.currency})`}>
                        <Input
                            type="number"
                            required
                            min="0.01"
                            step="0.01"
                            value={form.credited}
                            onChange={(e) => setForm({ ...form, credited: e.target.value })}
                        />
                    </Field>
                    <Field label="Transaction / Reference ID">
                        <Input
                            maxLength={255}
                            placeholder="Optional"
                            value={form.reference}
                            onChange={(e) => setForm({ ...form, reference: e.target.value })}
                        />
                    </Field>
                </div>

                <Field label="Note">
                    <Input maxLength={255} placeholder="Optional note" value={form.note} onChange={(e) => setForm({ ...form, note: e.target.value })} />
                </Field>

                <div className="flex items-center justify-between rounded-xl bg-slate-50 px-3 py-2 text-xs text-slate-600">
                    <span>Total Paid (Amount + Fee)</span>
                    <span className="font-semibold text-slate-900 tabular-nums">{money(totalCost)}</span>
                </div>

                <ErrorNote error={save.error} />
                <div className="flex justify-end gap-2 pt-2">
                    <Button type="button" variant="ghost" onClick={onClose}>
                        Cancel
                    </Button>
                    <Button disabled={save.isPending}>{save.isPending ? 'Saving...' : deposit ? 'Update Deposit' : 'Save Deposit'}</Button>
                </div>
            </form>
        </Modal>
    );
}

function ChargeModal({
    registrar,
    charge,
    onClose,
    onSaved,
}: {
    registrar: Registrar;
    charge: Charge | null;
    onClose: () => void;
    onSaved: () => void;
}) {
    const today = new Date().toISOString().slice(0, 10);
    const isSynced = charge?.source === 'sync';
    const [domain, setDomain] = useState<{ id: number; name: string } | null>(
        charge?.domain ? { id: charge.domain.id, name: charge.domain.name } : null,
    );
    const [form, setForm] = useState({
        type: charge?.type ?? 'debit',
        charged_at: charge?.charged_at ? charge.charged_at.slice(0, 10) : today,
        amount: charge?.amount ?? '',
        action: charge?.action ?? 'register',
        description: charge?.description ?? '',
    });

    const save = useMutation({
        mutationFn: async () => {
            const payload = isSynced
                ? { domain_id: domain?.id ?? null, action: form.action }
                : { ...form, domain_id: domain?.id ?? null };
            if (charge) {
                return (await api.put(`/registrars/${registrar.code}/charges/${charge.id}`, payload)).data;
            }

            return (await api.post(`/registrars/${registrar.code}/charges`, payload)).data;
        },
        onSuccess: () => {
            onSaved();
            onClose();
        },
    });

    return (
        <Modal title={charge ? 'Update Charge' : `Add Manual Charge · ${registrar.name}`} onClose={onClose}>
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    save.mutate();
                }}
                className="space-y-3"
            >
                <Field label="Link Domain (optional)">
                    <DomainPicker value={domain} onChange={setDomain} />
                </Field>

                <div className="grid gap-3 sm:grid-cols-2">
                    <Field label="Action">
                        <Select value={form.action} onChange={(e) => setForm({ ...form, action: e.target.value })}>
                            {actions.map((a) => (
                                <option key={a} value={a}>
                                    {label(a)}
                                </option>
                            ))}
                        </Select>
                    </Field>
                    {!isSynced && (
                        <Field label="Type">
                            <Select value={form.type} onChange={(e) => setForm({ ...form, type: e.target.value as 'debit' | 'credit' })}>
                                <option value="debit">Charge (Debit)</option>
                                <option value="credit">Refund (Credit)</option>
                            </Select>
                        </Field>
                    )}
                </div>

                {!isSynced && (
                    <>
                        <div className="grid gap-3 sm:grid-cols-2">
                            <Field label="Date">
                                <Input
                                    type="date"
                                    required
                                    value={form.charged_at}
                                    onChange={(e) => setForm({ ...form, charged_at: e.target.value })}
                                />
                            </Field>
                            <Field label={`Amount (${registrar.currency})`}>
                                <Input
                                    type="number"
                                    required
                                    min="0.01"
                                    step="0.01"
                                    value={form.amount}
                                    onChange={(e) => setForm({ ...form, amount: e.target.value })}
                                />
                            </Field>
                        </div>
                        <Field label="Description">
                            <Input
                                maxLength={255}
                                placeholder="e.g. Registration of example.com"
                                value={form.description}
                                onChange={(e) => setForm({ ...form, description: e.target.value })}
                            />
                        </Field>
                    </>
                )}

                <ErrorNote error={save.error} />
                <div className="flex justify-end gap-2 pt-2">
                    <Button type="button" variant="ghost" onClick={onClose}>
                        Cancel
                    </Button>
                    <Button disabled={save.isPending}>{save.isPending ? 'Saving...' : 'Save Charge'}</Button>
                </div>
            </form>
        </Modal>
    );
}

type WalletTab = 'transactions' | 'deposits' | 'charges';

export function RegistrarWalletPage() {
    const { code = '' } = useParams<{ code: string }>();
    const qc = useQueryClient();

    const [tab, setTab] = useState<WalletTab>('transactions');
    const [txnPage, setTxnPage] = useState(1);
    const [txnType, setTxnType] = useState<'' | RegistrarTxn['type']>('');
    const [txnSearch, setTxnSearch] = useState('');
    const [editingRegistrar, setEditingRegistrar] = useState(false);
    const [depositModal, setDepositModal] = useState<{ deposit: Deposit | null; prefill?: DepositPrefill } | null>(null);
    const [chargeModal, setChargeModal] = useState<{ charge: Charge | null } | null>(null);

    const registrarQuery = useQuery({
        queryKey: ['/registrars/show', code],
        queryFn: async () => (await api.get<Registrar>(`/registrars/${code}`)).data,
        enabled: !!code,
    });

    const r = registrarQuery.data;

    const [feeInput, setFeeInput] = useState('');
    useEffect(() => {
        if (r) setFeeInput(String(r.fee_percent ?? 0));
    }, [r?.fee_percent]);

    const txnsQuery = useQuery({
        queryKey: ['/registrars/transactions', code, txnPage],
        queryFn: async () => (await api.get<TxnPage>(`/registrars/${code}/transactions`, { params: { page: txnPage } })).data,
        placeholderData: keepPreviousData,
        retry: false,
        enabled: !!r && !!r.has_api_key,
    });

    const ledgerQuery = useQuery({
        queryKey: ['/registrars/ledger', code],
        queryFn: async () => (await api.get<Ledger>(`/registrars/${code}/ledger`)).data,
        enabled: !!code,
    });

    const refreshAll = () => {
        refreshKeys(qc, code);
        qc.invalidateQueries({ queryKey: ['/registrars/show', code] });
        qc.invalidateQueries({ queryKey: ['/registrars/transactions', code] });
    };

    useEffect(() => {
        if (txnsQuery.data) {
            qc.invalidateQueries({ queryKey: ['registrars'] });
            qc.invalidateQueries({ queryKey: ['/registrars/show', code] });
        }
    }, [txnsQuery.data?.balance]);

    const updateFee = useMutation({
        mutationFn: async () => (await api.put<Registrar>(`/registrars/${code}/fee`, { fee_percent: feeInput })).data,
        onSuccess: () => {
            refreshAll();
        },
        onError: (e) => alertDialog(errorMessage(e)),
    });

    const importDeposits = useMutation({
        mutationFn: async () => (await api.post<{ imported: number; message: string }>(`/registrars/${code}/deposits/import`)).data,
        onSuccess: (res) => {
            refreshAll();
            alertDialog(res.message);
        },
        onError: (e) => alertDialog(errorMessage(e)),
    });

    const deleteDeposit = useMutation({
        mutationFn: (id: number) => api.delete(`/registrars/${code}/deposits/${id}`),
        onSuccess: refreshAll,
        onError: (e) => alertDialog(errorMessage(e)),
    });

    const deleteCharge = useMutation({
        mutationFn: (id: number) => api.delete(`/registrars/${code}/charges/${id}`),
        onSuccess: refreshAll,
        onError: (e) => alertDialog(errorMessage(e)),
    });

    const cur = r?.currency ?? 'BDT';
    const feePct = r?.fee_percent ?? 0;
    const recordedRefs = new Set(txnsQuery.data?.recorded_references ?? []);

    const filteredTxns = (txnsQuery.data?.rows ?? []).filter((t) => {
        if (txnType && t.type !== txnType) return false;
        const q = txnSearch.trim().toLowerCase();
        if (q && !t.description.toLowerCase().includes(q) && !t.id.toLowerCase().includes(q)) return false;

        return true;
    });

    const exampleFee = ((3200 * feePct) / 100).toFixed(2).replace(/\.00$/, '');
    const exampleTotal = (3200 + (3200 * feePct) / 100).toFixed(2).replace(/\.00$/, '');

    return (
        <div className="space-y-4">
            {/* Top Bar */}
            <div className="flex flex-wrap items-center justify-between gap-3">
                <Link
                    to="/admin/settings/registrars"
                    className="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-500 hover:text-accent"
                >
                    <ArrowLeft size={14} /> Back to Domain Registrars
                </Link>

                {r && (
                    <div className="flex flex-wrap items-center gap-2">
                        {r.code === 'resellcube' && (
                            <a
                                href="https://manage.resellcube.com/servlet/ListTransactionsServlet"
                                target="_blank"
                                rel="noreferrer"
                                className="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                            >
                                <ExternalLink size={13} /> ResellCube Transactions
                            </a>
                        )}
                        <SyncButton code={r.code} />
                        <TestButton code={r.code} />
                        <Button type="button" variant="ghost" onClick={() => setEditingRegistrar(true)}>
                            Edit Credentials
                        </Button>
                    </div>
                )}
            </div>

            <QueryState query={registrarQuery}>
                {r && (
                    <>
                        {/* Registrar Header & Fee % Update Bar */}
                        <Card
                            title={`${r.name} Wallet`}
                            action={
                                <div className="flex flex-wrap items-center gap-3">
                                    <ConnectionStatus registrar={r} checking={false} />
                                    <form
                                        onSubmit={(e) => {
                                            e.preventDefault();
                                            updateFee.mutate();
                                        }}
                                        className="flex flex-wrap items-center gap-2 rounded-xl border border-slate-200 bg-slate-50 px-3 py-1.5"
                                    >
                                        <span className="text-xs font-semibold text-slate-700">Transaction Fee %:</span>
                                        <input
                                            type="number"
                                            aria-label="Transaction fee percentage"
                                            min="0"
                                            max="100"
                                            step="0.01"
                                            className="ui-input h-7 w-20 bg-white px-2 text-xs tabular-nums"
                                            value={feeInput}
                                            onChange={(e) => setFeeInput(e.target.value)}
                                        />
                                        <Button
                                            type="submit"
                                            disabled={updateFee.isPending}
                                            className="h-7 px-2.5 text-xs"
                                        >
                                            {updateFee.isPending ? 'Saving...' : 'Update Fee'}
                                        </Button>
                                    </form>
                                </div>
                            }
                        >
                            <div className="flex flex-wrap items-center justify-between gap-2 text-xs text-slate-600">
                                <div className="flex flex-wrap items-center gap-x-5 gap-y-1">
                                    <span>
                                        <span className="font-semibold text-slate-800">Reseller ID:</span> {r.reseller_id ?? '-'}
                                    </span>
                                    <span>
                                        <span className="font-semibold text-slate-800">Currency:</span> {cur}
                                    </span>
                                    <span>
                                        <span className="font-semibold text-slate-800">Last Sync:</span>{' '}
                                        {r.last_synced_at ? new Date(r.last_synced_at).toLocaleString() : 'Never'}
                                    </span>
                                </div>
                                <span className="text-slate-500">
                                    Current fee rule: <strong>{feePct}%</strong> per transaction (e.g.{' '}
                                    <span className="tabular-nums">3,200 + {exampleFee} = {exampleTotal}</span>)
                                </span>
                            </div>
                        </Card>

                        {/* Stat Cards */}
                        <StatCards
                            items={[
                                {
                                    label: 'Available Balance (Registrar API)',
                                    value: r.api_balance === null ? '-' : inCurrency(r.api_balance, cur),
                                    icon: <Wallet size={20} />,
                                    tone: 'bg-emerald-100 text-emerald-700',
                                },
                                {
                                    label: 'Transaction Fee Rate',
                                    value: `${feePct}%`,
                                    icon: <Percent size={20} />,
                                    tone: 'bg-sky-100 text-sky-700',
                                },
                                {
                                    label: 'Deposited + Fees (Ledger)',
                                    value: money(r.wallet.sent_bdt + r.wallet.fees_bdt),
                                    icon: <ArrowDown size={20} />,
                                    tone: 'bg-amber-100 text-amber-700',
                                },
                                {
                                    label: 'Spent on Domains (Ledger)',
                                    value: inCurrency(r.wallet.spent, cur),
                                    icon: <ArrowUp size={20} />,
                                    tone: 'bg-[var(--accent-soft)] text-accent',
                                },
                            ]}
                        />

                        {/* Tabs */}
                        <section className="card overflow-hidden">
                            <header className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-4 py-3">
                                <div className="flex flex-wrap gap-1.5" role="tablist">
                                    {(
                                        [
                                            ['transactions', `Registrar Transactions${txnsQuery.data ? ` (${txnsQuery.data.total})` : ''}`],
                                            ['deposits', `Deposits & Fees (${ledgerQuery.data?.deposits.length ?? 0})`],
                                            ['charges', `Domain Charges (${ledgerQuery.data?.charges.length ?? 0})`],
                                        ] as [WalletTab, string][]
                                    ).map(([key, text]) => (
                                        <button
                                            key={key}
                                            type="button"
                                            role="tab"
                                            aria-selected={tab === key}
                                            onClick={() => setTab(key)}
                                            className={`filter-tab ${tab === key ? 'filter-tab-active' : ''}`}
                                        >
                                            {text}
                                        </button>
                                    ))}
                                </div>

                                <div className="flex flex-wrap items-center gap-2">
                                    {tab === 'transactions' && r.has_api_key && (
                                        <>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                disabled={txnsQuery.isFetching}
                                                onClick={() => txnsQuery.refetch()}
                                            >
                                                <RefreshCw size={13} className={txnsQuery.isFetching ? 'animate-spin' : ''} /> Refresh
                                            </Button>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                disabled={importDeposits.isPending}
                                                onClick={() =>
                                                    ask(
                                                        `Import all unrecorded top-up (Payment) transactions from ${r.name} as deposits with ${feePct}% fee?`,
                                                        () => importDeposits.mutate(),
                                                    )
                                                }
                                            >
                                                <Download size={13} /> {importDeposits.isPending ? 'Importing...' : 'Import Top-ups as Deposits'}
                                            </Button>
                                        </>
                                    )}
                                    {tab === 'deposits' && (
                                        <Button type="button" onClick={() => setDepositModal({ deposit: null })}>
                                            <Plus size={14} /> Add Deposit
                                        </Button>
                                    )}
                                    {tab === 'charges' && (
                                        <Button type="button" onClick={() => setChargeModal({ charge: null })}>
                                            <Plus size={14} /> Add Manual Charge
                                        </Button>
                                    )}
                                </div>
                            </header>

                            {/* Tab 1: Live Registrar Transactions */}
                            {tab === 'transactions' && (
                                <div className="space-y-3 p-4">
                                    {!r.has_api_key ? (
                                        <p className="rounded-xl bg-amber-50 p-6 text-center text-sm text-amber-900">
                                            Save the Reseller ID and API key first to fetch live transactions from {r.name}.
                                        </p>
                                    ) : txnsQuery.isError ? (
                                        <ErrorNote error={txnsQuery.error} />
                                    ) : !txnsQuery.data ? (
                                        <p className="py-10 text-center text-sm text-slate-500">
                                            Reading live transactions from {r.name}...
                                        </p>
                                    ) : (
                                        <>
                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                <div className="flex flex-wrap gap-1.5">
                                                    {(
                                                        [
                                                            ['', 'All'],
                                                            ['receipt', 'Payments (Top-ups)'],
                                                            ['debit', 'Charges'],
                                                            ['credit', 'Refunds'],
                                                        ] as ['' | RegistrarTxn['type'], string][]
                                                    ).map(([k, lbl]) => (
                                                        <button
                                                            key={k}
                                                            type="button"
                                                            onClick={() => setTxnType(k)}
                                                            className={`rounded-lg px-2.5 py-1 text-xs font-semibold ${
                                                                txnType === k
                                                                    ? 'bg-slate-900 text-white'
                                                                    : 'bg-slate-100 text-slate-600 hover:bg-slate-200'
                                                            }`}
                                                        >
                                                            {lbl}
                                                        </button>
                                                    ))}
                                                </div>
                                                <input
                                                    type="search"
                                                    aria-label="Filter transactions"
                                                    className="ui-input h-9 w-full sm:w-64"
                                                    placeholder="Search Txn ID or description..."
                                                    value={txnSearch}
                                                    onChange={(e) => setTxnSearch(e.target.value)}
                                                />
                                            </div>

                                            {filteredTxns.length === 0 ? (
                                                <p className="rounded-xl bg-slate-50 px-4 py-8 text-center text-sm text-slate-500">
                                                    No transactions match this filter.
                                                </p>
                                            ) : (
                                                <div className="overflow-x-auto rounded-xl border border-slate-200">
                                                    <table className="w-full min-w-[54rem] text-sm">
                                                        <thead className="bg-slate-50 text-left text-xs font-semibold text-slate-500 uppercase">
                                                            <tr>
                                                                <th className="px-3 py-2.5">Date</th>
                                                                <th className="px-3 py-2.5">Txn ID</th>
                                                                <th className="px-3 py-2.5">Type</th>
                                                                <th className="px-3 py-2.5">Description</th>
                                                                <th className="px-3 py-2.5 text-right">Amount</th>
                                                                <th className="px-3 py-2.5 text-right">Fee ({feePct}%)</th>
                                                                <th className="px-3 py-2.5 text-right">Total</th>
                                                                <th className="px-3 py-2.5 text-right">Action</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody className="divide-y divide-slate-100">
                                                            {filteredTxns.map((t) => {
                                                                const recorded = t.type === 'receipt' && recordedRefs.has(t.id);
                                                                const hasFee = t.type !== 'credit' && Number(t.fee_amount) > 0;

                                                                return (
                                                                    <tr key={t.id} className="hover:bg-slate-50/60">
                                                                        <td className="px-3 py-2.5 whitespace-nowrap tabular-nums">
                                                                            {new Date(t.at).toLocaleDateString('en-GB')}
                                                                            <span className="block text-[11px] text-slate-500">
                                                                                {new Date(t.at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })}
                                                                            </span>
                                                                        </td>
                                                                        <td className="px-3 py-2.5 font-mono text-xs text-slate-600">{t.id}</td>
                                                                        <td className="px-3 py-2.5">
                                                                            <span
                                                                                className={`rounded-full px-2 py-0.5 text-[11px] font-semibold ${txnStyle[t.type][1]}`}
                                                                            >
                                                                                {txnStyle[t.type][0]}
                                                                            </span>
                                                                        </td>
                                                                        <td className="px-3 py-2.5 text-slate-700">{t.description || '-'}</td>
                                                                        <td className={`px-3 py-2.5 text-right font-medium whitespace-nowrap tabular-nums ${txnStyle[t.type][2]}`}>
                                                                            {t.type === 'debit' ? '-' : '+'}
                                                                            {inCurrency(t.amount, cur)}
                                                                        </td>
                                                                        <td className="px-3 py-2.5 text-right whitespace-nowrap text-amber-700 tabular-nums">
                                                                            {hasFee ? inCurrency(t.fee_amount, cur) : '-'}
                                                                        </td>
                                                                        <td className="px-3 py-2.5 text-right font-semibold whitespace-nowrap text-slate-900 tabular-nums">
                                                                            {t.type === 'debit' ? '-' : '+'}
                                                                            {inCurrency(t.total_amount, cur)}
                                                                        </td>
                                                                        <td className="px-3 py-2.5 text-right whitespace-nowrap">
                                                                            {t.type === 'receipt' ? (
                                                                                recorded ? (
                                                                                    <span className="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-semibold text-emerald-700">
                                                                                        <CheckCircle2 size={12} /> Recorded
                                                                                    </span>
                                                                                ) : (
                                                                                    <Button
                                                                                        type="button"
                                                                                        variant="link"
                                                                                        onClick={() =>
                                                                                            setDepositModal({
                                                                                                deposit: null,
                                                                                                prefill: {
                                                                                                    paid_on: t.at.slice(0, 10),
                                                                                                    method: 'card',
                                                                                                    amount_bdt: cur === 'BDT' ? t.amount : '',
                                                                                                    fee_bdt: cur === 'BDT' ? t.fee_amount : '',
                                                                                                    credited: t.amount,
                                                                                                    reference: t.id,
                                                                                                    note: t.description,
                                                                                                },
                                                                                            })
                                                                                        }
                                                                                    >
                                                                                        Record Deposit
                                                                                    </Button>
                                                                                )
                                                                            ) : (
                                                                                <span className="text-xs text-slate-400">-</span>
                                                                            )}
                                                                        </td>
                                                                    </tr>
                                                                );
                                                            })}
                                                        </tbody>
                                                    </table>
                                                </div>
                                            )}

                                            <div className="flex flex-wrap items-center justify-between gap-2 text-xs text-slate-500">
                                                <span>
                                                    {txnsQuery.data.total} transaction(s) at {r.name}
                                                    {txnsQuery.isFetching ? ' · loading...' : ''}
                                                </span>
                                                {txnsQuery.data.pages > 1 && (
                                                    <span className="flex items-center gap-2">
                                                        <Button
                                                            type="button"
                                                            variant="ghost"
                                                            disabled={txnPage <= 1 || txnsQuery.isFetching}
                                                            onClick={() => setTxnPage(txnPage - 1)}
                                                        >
                                                            Newer
                                                        </Button>
                                                        <span>
                                                            Page {txnsQuery.data.page} of {txnsQuery.data.pages}
                                                        </span>
                                                        <Button
                                                            type="button"
                                                            variant="ghost"
                                                            disabled={txnPage >= txnsQuery.data.pages || txnsQuery.isFetching}
                                                            onClick={() => setTxnPage(txnPage + 1)}
                                                        >
                                                            Older
                                                        </Button>
                                                    </span>
                                                )}
                                            </div>
                                        </>
                                    )}
                                </div>
                            )}

                            {/* Tab 2: Deposits & Fees */}
                            {tab === 'deposits' && (
                                <QueryState query={ledgerQuery}>
                                    {ledgerQuery.data && (
                                        <div className="p-4">
                                            {ledgerQuery.data.deposits.length === 0 ? (
                                                <p className="rounded-xl bg-slate-50 px-4 py-8 text-center text-sm text-slate-500">
                                                    No deposits recorded yet. Add a deposit or import top-ups from Registrar Transactions.
                                                </p>
                                            ) : (
                                                <div className="overflow-x-auto rounded-xl border border-slate-200">
                                                    <table className="w-full min-w-[50rem] text-sm">
                                                        <thead className="bg-slate-50 text-left text-xs font-semibold text-slate-500 uppercase">
                                                            <tr>
                                                                <th className="px-3 py-2.5">Date</th>
                                                                <th className="px-3 py-2.5">Method</th>
                                                                <th className="px-3 py-2.5 text-right">Amount</th>
                                                                <th className="px-3 py-2.5 text-right">Fee</th>
                                                                <th className="px-3 py-2.5 text-right">Total Paid</th>
                                                                <th className="px-3 py-2.5 text-right">Credited</th>
                                                                <th className="px-3 py-2.5 text-right">Rate</th>
                                                                <th className="px-3 py-2.5">Reference / Note</th>
                                                                <th className="px-3 py-2.5 text-right">Actions</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody className="divide-y divide-slate-100">
                                                            {ledgerQuery.data.deposits.map((d) => {
                                                                const totalPaid = Number(d.amount_bdt) + Number(d.fee_bdt);

                                                                return (
                                                                    <tr key={d.id} className="hover:bg-slate-50/60">
                                                                        <td className="px-3 py-2.5 whitespace-nowrap tabular-nums">{d.paid_on}</td>
                                                                        <td className="px-3 py-2.5 capitalize">{d.method}</td>
                                                                        <td className="px-3 py-2.5 text-right tabular-nums">{money(d.amount_bdt)}</td>
                                                                        <td className="px-3 py-2.5 text-right text-amber-700 tabular-nums">{money(d.fee_bdt)}</td>
                                                                        <td className="px-3 py-2.5 text-right font-semibold tabular-nums">{money(totalPaid)}</td>
                                                                        <td className="px-3 py-2.5 text-right font-medium text-emerald-700 tabular-nums">
                                                                            {inCurrency(d.credited, cur)}
                                                                        </td>
                                                                        <td className="px-3 py-2.5 text-right text-xs text-slate-500 tabular-nums">
                                                                            {d.rate.toFixed(4)}
                                                                        </td>
                                                                        <td className="px-3 py-2.5 text-xs text-slate-600">
                                                                            {d.reference && <div className="font-mono">{d.reference}</div>}
                                                                            {d.note && <div className="text-slate-500">{d.note}</div>}
                                                                        </td>
                                                                        <td className="px-3 py-2.5 text-right whitespace-nowrap">
                                                                            <div className="inline-flex items-center gap-1">
                                                                                <button
                                                                                    type="button"
                                                                                    aria-label="Edit deposit"
                                                                                    onClick={() => setDepositModal({ deposit: d })}
                                                                                    className="icon-btn h-8 w-8 text-slate-600"
                                                                                >
                                                                                    <Pencil size={14} />
                                                                                </button>
                                                                                <button
                                                                                    type="button"
                                                                                    aria-label="Delete deposit"
                                                                                    disabled={deleteDeposit.isPending}
                                                                                    onClick={() =>
                                                                                        ask(`Delete this ${money(d.amount_bdt)} deposit?`, () =>
                                                                                            deleteDeposit.mutate(d.id),
                                                                                        )
                                                                                    }
                                                                                    className="icon-btn h-8 w-8 text-rose-600"
                                                                                >
                                                                                    <Trash2 size={14} />
                                                                                </button>
                                                                            </div>
                                                                        </td>
                                                                    </tr>
                                                                );
                                                            })}
                                                        </tbody>
                                                    </table>
                                                </div>
                                            )}
                                        </div>
                                    )}
                                </QueryState>
                            )}

                            {/* Tab 3: Synced & Manual Charges */}
                            {tab === 'charges' && (
                                <QueryState query={ledgerQuery}>
                                    {ledgerQuery.data && (
                                        <div className="p-4">
                                            {ledgerQuery.data.charges.length === 0 ? (
                                                <p className="rounded-xl bg-slate-50 px-4 py-8 text-center text-sm text-slate-500">
                                                    No charges recorded yet. Press Sync to fetch domain charges from {r.name}.
                                                </p>
                                            ) : (
                                                <div className="overflow-x-auto rounded-xl border border-slate-200">
                                                    <table className="w-full min-w-[52rem] text-sm">
                                                        <thead className="bg-slate-50 text-left text-xs font-semibold text-slate-500 uppercase">
                                                            <tr>
                                                                <th className="px-3 py-2.5">Date</th>
                                                                <th className="px-3 py-2.5">Type</th>
                                                                <th className="px-3 py-2.5">Domain / Description</th>
                                                                <th className="px-3 py-2.5">Action</th>
                                                                <th className="px-3 py-2.5 text-right">Amount</th>
                                                                <th className="px-3 py-2.5 text-right">Cost (BDT incl. fee)</th>
                                                                <th className="px-3 py-2.5">Source</th>
                                                                <th className="px-3 py-2.5 text-right">Actions</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody className="divide-y divide-slate-100">
                                                            {ledgerQuery.data.charges.map((c) => (
                                                                <tr key={c.id} className="hover:bg-slate-50/60">
                                                                    <td className="px-3 py-2.5 whitespace-nowrap text-xs text-slate-600 tabular-nums">
                                                                        {new Date(c.charged_at).toLocaleDateString('en-GB')}
                                                                    </td>
                                                                    <td className="px-3 py-2.5">
                                                                        <span
                                                                            className={`rounded-full px-2 py-0.5 text-[11px] font-semibold ${txnStyle[c.type][1]}`}
                                                                        >
                                                                            {txnStyle[c.type][0]}
                                                                        </span>
                                                                    </td>
                                                                    <td className="px-3 py-2.5">
                                                                        {c.domain ? (
                                                                            <Link
                                                                                className="table-action-link font-medium"
                                                                                to={
                                                                                    c.domain.client_id
                                                                                        ? `/admin/clients/${c.domain.client_id}?tab=domains&view=${c.domain.id}`
                                                                                        : `/admin/domain-registrations/${c.domain.id}`
                                                                                }
                                                                            >
                                                                                {c.domain.name}
                                                                            </Link>
                                                                        ) : (
                                                                            <span className="text-slate-400">Unmatched</span>
                                                                        )}
                                                                        {c.description && <div className="text-xs text-slate-500">{c.description}</div>}
                                                                    </td>
                                                                    <td className="px-3 py-2.5 capitalize">{c.action}</td>
                                                                    <td className="px-3 py-2.5 text-right whitespace-nowrap tabular-nums">
                                                                        {inCurrency(c.amount, cur)}
                                                                    </td>
                                                                    <td className="px-3 py-2.5 text-right font-semibold whitespace-nowrap tabular-nums">
                                                                        {money(c.cost_bdt)}
                                                                        {c.unfunded && (
                                                                            <span
                                                                                className="ml-1.5 rounded-full bg-amber-50 px-1.5 py-0.5 text-[10px] font-medium text-amber-700"
                                                                                title="No deposit covered this charge; priced using rate + fee %"
                                                                            >
                                                                                est.
                                                                            </span>
                                                                        )}
                                                                    </td>
                                                                    <td className="px-3 py-2.5">
                                                                        <span className="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] text-slate-600 capitalize">
                                                                            {c.source}
                                                                        </span>
                                                                    </td>
                                                                    <td className="px-3 py-2.5 text-right whitespace-nowrap">
                                                                        <div className="inline-flex items-center gap-1">
                                                                            <button
                                                                                type="button"
                                                                                aria-label="Edit charge"
                                                                                onClick={() => setChargeModal({ charge: c })}
                                                                                className="icon-btn h-8 w-8 text-slate-600"
                                                                            >
                                                                                <Pencil size={14} />
                                                                            </button>
                                                                            {c.source === 'manual' && (
                                                                                <button
                                                                                    type="button"
                                                                                    aria-label="Delete charge"
                                                                                    disabled={deleteCharge.isPending}
                                                                                    onClick={() =>
                                                                                        ask('Delete this manual charge?', () =>
                                                                                            deleteCharge.mutate(c.id),
                                                                                        )
                                                                                    }
                                                                                    className="icon-btn h-8 w-8 text-rose-600"
                                                                                >
                                                                                    <Trash2 size={14} />
                                                                                </button>
                                                                            )}
                                                                        </div>
                                                                    </td>
                                                                </tr>
                                                            ))}
                                                        </tbody>
                                                    </table>
                                                </div>
                                            )}
                                        </div>
                                    )}
                                </QueryState>
                            )}
                        </section>
                    </>
                )}
            </QueryState>

            {editingRegistrar && r && <RegistrarForm registrar={r} onClose={() => { setEditingRegistrar(false); refreshAll(); }} />}
            {depositModal && r && (
                <DepositModal
                    registrar={r}
                    deposit={depositModal.deposit}
                    prefill={depositModal.prefill}
                    onClose={() => setDepositModal(null)}
                    onSaved={refreshAll}
                />
            )}
            {chargeModal && r && (
                <ChargeModal
                    registrar={r}
                    charge={chargeModal.charge}
                    onClose={() => setChargeModal(null)}
                    onSaved={refreshAll}
                />
            )}
        </div>
    );
}
