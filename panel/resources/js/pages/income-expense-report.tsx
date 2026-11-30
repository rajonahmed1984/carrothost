import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import {
    AlertTriangle,
    ArrowDown,
    ArrowUp,
    Calendar,
    Download,
    Pencil,
    Percent,
    Plus,
    ReceiptText,
    Trash2,
    TrendingUp,
} from 'lucide-react';
import { useState } from 'react';
import { Link } from 'react-router-dom';
import { Bar, CartesianGrid, ComposedChart, Line, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import { api, errorMessage, money } from '../api';
import { alertDialog, ask } from '../dialog';
import { Button, ErrorNote, Field, Input, Modal, QueryState, Select } from '../ui';
import { StatCards } from './client-tabs';
import { monthLabel, Profit, shiftMonth, thisMonth } from './server-profit';

type ExpenseBreakdown = {
    servers: string;
    vps: string;
    domains: string;
    gateway_fees: string;
    other: string;
    total: string;
};

type PeriodTotals = {
    gross_income: string;
    refunds: string;
    income: string;
    expenses: ExpenseBreakdown;
    profit: string;
    margin: number | null;
};

type MonthRow = PeriodTotals & { month: string };
type YearRow = PeriodTotals & { year: string; months_count: number };

type ReportData = {
    from: string;
    to: string;
    months: MonthRow[];
    years: YearRow[];
    totals: PeriodTotals;
    available_years: string[];
    notes: {
        missing_vps_cost: number;
        estimated_domain_cost: number;
    };
};

type ExpenseItem = {
    id: number;
    title: string;
    category: string;
    category_label: string;
    amount: string;
    amount_bdt: string;
    currency: string;
    incurred_on: string;
    note: string | null;
    recorder?: { id: number; name: string } | null;
};

type ExpensesResponse = {
    categories: Record<string, string>;
    expenses: ExpenseItem[];
};

type ViewMode = 'monthly' | 'yearly';
type Preset = '12m' | '6m' | 'year' | 'all' | 'custom';

const axisProps = { tickLine: false, axisLine: false, tick: { fontSize: 11, fill: '#64748b' } };

function ChartTooltip({
    active,
    payload,
    label,
}: {
    active?: boolean;
    payload?: { dataKey: string; value: number; color: string; name: string }[];
    label?: string;
}) {
    if (!active || !payload?.length) return null;

    return (
        <div className="rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs shadow-lg">
            <div className="mb-1.5 font-semibold text-slate-900">{label}</div>
            {payload.map((p) => (
                <div key={p.dataKey} className="flex items-center justify-between gap-4 text-slate-600">
                    <span className="flex items-center gap-1.5">
                        <span className="h-2 w-2 rounded-full" style={{ background: p.color }} />
                        {p.name}
                    </span>
                    <span className="font-semibold text-slate-900 tabular-nums">{money(p.value)}</span>
                </div>
            ))}
        </div>
    );
}

function ExpenseFormModal({
    expense,
    categories,
    onClose,
    onSaved,
}: {
    expense: ExpenseItem | null;
    categories: Record<string, string>;
    onClose: () => void;
    onSaved: () => void;
}) {
    const today = new Date().toISOString().slice(0, 10);
    const [form, setForm] = useState({
        title: expense?.title ?? '',
        category: expense?.category ?? 'other',
        amount: expense?.amount ?? '',
        currency: expense?.currency ?? 'BDT',
        incurred_on: expense?.incurred_on ?? today,
        note: expense?.note ?? '',
    });

    const save = useMutation({
        mutationFn: async () => {
            if (expense) {
                return (await api.put(`/expenses/${expense.id}`, form)).data;
            }

            return (await api.post('/expenses', form)).data;
        },
        onSuccess: () => {
            onSaved();
            onClose();
        },
    });

    return (
        <Modal title={expense ? 'Edit Expense' : 'Add Business Expense'} onClose={onClose}>
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    save.mutate();
                }}
                className="space-y-4"
            >
                <Field label="Title">
                    <Input
                        required
                        maxLength={120}
                        placeholder="e.g. Staff Salary, Office Rent, Facebook Ads"
                        value={form.title}
                        onChange={(e) => setForm({ ...form, title: e.target.value })}
                    />
                </Field>
                <div className="grid gap-3 sm:grid-cols-2">
                    <Field label="Category">
                        <Select value={form.category} onChange={(e) => setForm({ ...form, category: e.target.value })}>
                            {Object.entries(categories).map(([key, label]) => (
                                <option key={key} value={key}>
                                    {label}
                                </option>
                            ))}
                        </Select>
                    </Field>
                    <Field label="Date">
                        <Input
                            type="date"
                            required
                            value={form.incurred_on}
                            onChange={(e) => setForm({ ...form, incurred_on: e.target.value })}
                        />
                    </Field>
                </div>
                <div className="grid gap-3 sm:grid-cols-[1fr_7rem]">
                    <Field label="Amount">
                        <Input
                            type="number"
                            required
                            min="0.01"
                            step="0.01"
                            value={form.amount}
                            onChange={(e) => setForm({ ...form, amount: e.target.value })}
                        />
                    </Field>
                    <Field label="Currency">
                        <Select value={form.currency} onChange={(e) => setForm({ ...form, currency: e.target.value })}>
                            <option value="BDT">BDT</option>
                            <option value="USD">USD</option>
                        </Select>
                    </Field>
                </div>
                <Field label="Note (optional)">
                    <Input
                        maxLength={255}
                        placeholder="Reference, invoice or details"
                        value={form.note}
                        onChange={(e) => setForm({ ...form, note: e.target.value })}
                    />
                </Field>
                <ErrorNote error={save.error} />
                <div className="flex justify-end gap-2 pt-2">
                    <Button type="button" variant="ghost" onClick={onClose}>
                        Cancel
                    </Button>
                    <Button disabled={save.isPending}>
                        {save.isPending ? 'Saving...' : expense ? 'Update Expense' : 'Add Expense'}
                    </Button>
                </div>
            </form>
        </Modal>
    );
}

function downloadCsv(filename: string, rows: string[][]) {
    const csv = rows
        .map((r) => r.map((cell) => `"${String(cell ?? '').replace(/"/g, '""')}"`).join(','))
        .join('\r\n');
    const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    a.click();
    URL.revokeObjectURL(url);
}

export function IncomeExpenseReportPage() {
    const qc = useQueryClient();
    const currentYm = thisMonth();
    const currentYear = currentYm.slice(0, 4);

    const [view, setView] = useState<ViewMode>('monthly');
    const [preset, setPreset] = useState<Preset>('12m');
    const [selectedYear, setSelectedYear] = useState(currentYear);
    const [fromMonth, setFromMonth] = useState(shiftMonth(currentYm, -11));
    const [toMonth, setToMonth] = useState(currentYm);

    const [expenseSearch, setExpenseSearch] = useState('');
    const [expenseCategory, setExpenseCategory] = useState('');
    const [editingExpense, setEditingExpense] = useState<ExpenseItem | 'new' | null>(null);

    const reportParams = (() => {
        if (view === 'yearly') {
            return { range: 'all' };
        }
        if (preset === 'year') {
            return { year: selectedYear };
        }
        if (preset === 'all') {
            return { range: 'all' };
        }
        if (preset === '6m') {
            return { from: shiftMonth(currentYm, -5), to: currentYm };
        }
        if (preset === 'custom') {
            return { from: fromMonth, to: toMonth };
        }

        return { from: shiftMonth(currentYm, -11), to: currentYm };
    })();

    const query = useQuery({
        queryKey: ['/reports/income-expense', reportParams],
        queryFn: async () => (await api.get<ReportData>('/reports/income-expense', { params: reportParams })).data,
        placeholderData: keepPreviousData,
    });

    const r = query.data;

    const expensesQuery = useQuery({
        queryKey: ['/expenses', r?.from, r?.to, expenseCategory, expenseSearch],
        queryFn: async () =>
            (
                await api.get<ExpensesResponse>('/expenses', {
                    params: {
                        from: r?.from,
                        to: r?.to,
                        category: expenseCategory || undefined,
                        q: expenseSearch || undefined,
                    },
                })
            ).data,
        enabled: !!r,
    });

    const refreshAll = () => {
        qc.invalidateQueries({ queryKey: ['/reports/income-expense'] });
        qc.invalidateQueries({ queryKey: ['/expenses'] });
    };

    const deleteExpense = useMutation({
        mutationFn: (id: number) => api.delete(`/expenses/${id}`),
        onSuccess: refreshAll,
        onError: (e) => alertDialog(errorMessage(e)),
    });

    const chartData =
        view === 'yearly'
            ? (r?.years ?? []).map((y) => ({
                  label: y.year,
                  income: Number(y.income),
                  expense: Number(y.expenses.total),
                  profit: Number(y.profit),
              }))
            : (r?.months ?? []).map((m) => ({
                  label: monthLabel(m.month),
                  income: Number(m.income),
                  expense: Number(m.expenses.total),
                  profit: Number(m.profit),
              }));

    const handleExport = () => {
        if (!r) return;
        const headers = [
            view === 'yearly' ? 'Year' : 'Month',
            'Gross Income (BDT)',
            'Refunds (BDT)',
            'Net Income (BDT)',
            'Servers (BDT)',
            'VPS (BDT)',
            'Domains (BDT)',
            'Gateway Fees (BDT)',
            'Other Expenses (BDT)',
            'Total Expense (BDT)',
            'Profit (BDT)',
            'Margin (%)',
        ];
        const body =
            view === 'yearly'
                ? [...r.years].reverse().map((y) => [
                      y.year,
                      y.gross_income,
                      y.refunds,
                      y.income,
                      y.expenses.servers,
                      y.expenses.vps,
                      y.expenses.domains,
                      y.expenses.gateway_fees,
                      y.expenses.other,
                      y.expenses.total,
                      y.profit,
                      y.margin === null ? '' : y.margin.toFixed(1),
                  ])
                : [...r.months].reverse().map((m) => [
                      m.month,
                      m.gross_income,
                      m.refunds,
                      m.income,
                      m.expenses.servers,
                      m.expenses.vps,
                      m.expenses.domains,
                      m.expenses.gateway_fees,
                      m.expenses.other,
                      m.expenses.total,
                      m.profit,
                      m.margin === null ? '' : m.margin.toFixed(1),
                  ]);
        const footer = [
            'Total',
            r.totals.gross_income,
            r.totals.refunds,
            r.totals.income,
            r.totals.expenses.servers,
            r.totals.expenses.vps,
            r.totals.expenses.domains,
            r.totals.expenses.gateway_fees,
            r.totals.expenses.other,
            r.totals.expenses.total,
            r.totals.profit,
            r.totals.margin === null ? '' : r.totals.margin.toFixed(1),
        ];

        downloadCsv(`income-expense-${view}-${r.from}-to-${r.to}.csv`, [headers, ...body, footer]);
    };

    const categories = expensesQuery.data?.categories ?? {
        salary: 'Salary & Staff',
        office: 'Office & Rent',
        marketing: 'Marketing & Ads',
        software: 'Software & Licenses',
        utility: 'Utilities & Internet',
        tax: 'Tax & Compliance',
        other: 'Other',
    };

    return (
        <div className="space-y-4">
            {/* Controls Header */}
            <div className="card flex flex-wrap items-center gap-3 px-4 py-3">
                <h2 className="mr-auto flex items-center gap-2 font-semibold text-slate-900">
                    <TrendingUp size={17} className="text-[var(--accent)]" /> Income &amp; Expense Report
                </h2>

                {/* Monthly / Yearly Toggle */}
                <div className="flex rounded-xl border border-slate-200 bg-white p-0.5" role="group" aria-label="Breakdown mode">
                    <button
                        type="button"
                        aria-pressed={view === 'monthly'}
                        onClick={() => setView('monthly')}
                        className={`cursor-pointer rounded-lg px-3 py-1.5 text-xs font-semibold ${
                            view === 'monthly' ? 'bg-[var(--accent)] text-white' : 'text-slate-600 hover:bg-slate-50'
                        }`}
                    >
                        Monthly
                    </button>
                    <button
                        type="button"
                        aria-pressed={view === 'yearly'}
                        onClick={() => setView('yearly')}
                        className={`cursor-pointer rounded-lg px-3 py-1.5 text-xs font-semibold ${
                            view === 'yearly' ? 'bg-[var(--accent)] text-white' : 'text-slate-600 hover:bg-slate-50'
                        }`}
                    >
                        Yearly
                    </button>
                </div>

                {/* Range / Year Filter for Monthly view */}
                {view === 'monthly' && (
                    <div className="flex flex-wrap items-center gap-2">
                        <div className="flex rounded-xl border border-slate-200 bg-white p-0.5" role="group" aria-label="Range">
                            {(
                                [
                                    ['6m', '6 months'],
                                    ['12m', '12 months'],
                                    ['year', 'By year'],
                                    ['all', 'All time'],
                                    ['custom', 'Custom'],
                                ] as [Preset, string][]
                            ).map(([key, label]) => (
                                <button
                                    key={key}
                                    type="button"
                                    aria-pressed={preset === key}
                                    onClick={() => setPreset(key)}
                                    className={`cursor-pointer rounded-lg px-2.5 py-1.5 text-xs font-semibold ${
                                        preset === key ? 'bg-[var(--accent)] text-white' : 'text-slate-600 hover:bg-slate-50'
                                    }`}
                                >
                                    {label}
                                </button>
                            ))}
                        </div>

                        {preset === 'year' && (
                            <select
                                aria-label="Select year"
                                className="ui-input h-9 w-auto"
                                value={selectedYear}
                                onChange={(e) => setSelectedYear(e.target.value)}
                            >
                                {(r?.available_years.length ? r.available_years : [currentYear]).map((y) => (
                                    <option key={y} value={y}>
                                        {y}
                                    </option>
                                ))}
                            </select>
                        )}

                        {preset === 'custom' && (
                            <div className="flex items-center gap-2 text-xs text-slate-600">
                                <input
                                    type="month"
                                    aria-label="From month"
                                    className="ui-input h-9 w-auto"
                                    value={fromMonth}
                                    max={toMonth}
                                    onChange={(e) => e.target.value && setFromMonth(e.target.value)}
                                />
                                <span>to</span>
                                <input
                                    type="month"
                                    aria-label="To month"
                                    className="ui-input h-9 w-auto"
                                    value={toMonth}
                                    min={fromMonth}
                                    max={currentYm}
                                    onChange={(e) => e.target.value && setToMonth(e.target.value)}
                                />
                            </div>
                        )}
                    </div>
                )}

                <div className="flex items-center gap-2">
                    <Button type="button" variant="ghost" disabled={!r} onClick={handleExport}>
                        <Download size={14} /> Export CSV
                    </Button>
                    <Button type="button" onClick={() => setEditingExpense('new')}>
                        <Plus size={14} /> Add Expense
                    </Button>
                </div>
            </div>

            {/* Warnings / Cost Notes */}
            {r && r.notes.missing_vps_cost > 0 && (
                <p className="flex items-start gap-2 rounded-xl border border-amber-200 bg-amber-50 px-4 py-2.5 text-sm text-amber-900">
                    <AlertTriangle size={16} className="mt-0.5 shrink-0" />
                    <span>
                        {r.notes.missing_vps_cost} running VPS{r.notes.missing_vps_cost > 1 ? 'es have' : ' has'} no monthly cost set, so{' '}
                        {r.notes.missing_vps_cost > 1 ? 'they are' : 'it is'} not counted in VPS expenses.{' '}
                        <Link className="font-semibold underline" to="/admin/vps-profit">
                            Review VPS Profit
                        </Link>
                    </span>
                </p>
            )}

            {/* KPI Stat Cards: Income - Expense = Profit */}
            <StatCards
                items={[
                    {
                        label: r ? `Income (${view === 'yearly' ? 'All years' : `${monthLabel(r.from)} – ${monthLabel(r.to)}`})` : 'Income',
                        value: r ? money(r.totals.income) : '-',
                        icon: <ArrowDown size={20} />,
                        tone: 'bg-emerald-100 text-emerald-700',
                    },
                    {
                        label: 'Total Expense',
                        value: r ? money(r.totals.expenses.total) : '-',
                        icon: <ReceiptText size={20} />,
                        tone: 'bg-amber-100 text-amber-700',
                    },
                    {
                        label: 'Net Profit (Income - Expense)',
                        value: r ? <Profit value={r.totals.profit} /> : '-',
                        icon: <ArrowUp size={20} />,
                        tone: 'bg-[var(--accent-soft)] text-accent',
                    },
                    {
                        label: 'Profit Margin',
                        value: r ? (r.totals.margin === null ? '-' : `${r.totals.margin.toFixed(1)}%`) : '-',
                        icon: <Percent size={20} />,
                        tone: 'bg-sky-100 text-sky-700',
                    },
                ]}
            />

            {/* Chart: Income vs Expense & Profit */}
            {r && chartData.length > 0 && (
                <section className="card p-4">
                    <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                        <h3 className="font-semibold text-slate-900">
                            {view === 'yearly' ? 'Yearly' : 'Monthly'} Income vs Expense &amp; Profit
                        </h3>
                        <div className="flex flex-wrap items-center gap-4 text-xs text-slate-600">
                            <span className="flex items-center gap-1.5">
                                <span className="h-2.5 w-2.5 rounded-sm bg-[#1f8a4c]" /> Income
                            </span>
                            <span className="flex items-center gap-1.5">
                                <span className="h-2.5 w-2.5 rounded-sm bg-[#d97706]" /> Expense
                            </span>
                            <span className="flex items-center gap-1.5">
                                <span className="h-2.5 w-2.5 rounded-sm bg-[#2f6fb0]" /> Profit
                            </span>
                        </div>
                    </div>
                    <div className="h-72">
                        <ResponsiveContainer width="100%" height="100%">
                            <ComposedChart data={chartData} barGap={4} margin={{ top: 8, right: 8, left: 0, bottom: 0 }}>
                                <CartesianGrid vertical={false} stroke="#e2e8f0" />
                                <XAxis dataKey="label" {...axisProps} minTickGap={16} />
                                <YAxis {...axisProps} width={65} />
                                <Tooltip content={<ChartTooltip />} />
                                <Bar dataKey="income" name="Income" fill="#1f8a4c" radius={[4, 4, 0, 0]} maxBarSize={32} />
                                <Bar dataKey="expense" name="Expense" fill="#d97706" radius={[4, 4, 0, 0]} maxBarSize={32} />
                                <Line
                                    type="monotone"
                                    dataKey="profit"
                                    name="Profit"
                                    stroke="#2f6fb0"
                                    strokeWidth={2.5}
                                    dot={{ r: 3, fill: '#2f6fb0' }}
                                />
                            </ComposedChart>
                        </ResponsiveContainer>
                    </div>
                </section>
            )}

            {/* Breakdown Table */}
            <section className="card overflow-hidden">
                <header className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 px-4 py-3">
                    <div>
                        <h3 className="font-semibold text-slate-900">
                            {view === 'yearly' ? 'Yearly Breakdown' : 'Monthly Breakdown'}
                        </h3>
                        <p className="text-xs text-slate-500">
                            {view === 'yearly'
                                ? 'Click any year to view its month-by-month breakdown.'
                                : 'Income minus all expenses (Servers, VPS, Domains, Gateway Fees and Other expenses) equals Net Profit.'}
                        </p>
                    </div>
                    {r && Number(r.totals.refunds) > 0 && (
                        <span className="rounded-full bg-slate-100 px-3 py-1 text-xs text-slate-600">
                            Gross payments {money(r.totals.gross_income)} · Refunds {money(r.totals.refunds)}
                        </span>
                    )}
                </header>

                <QueryState query={query}>
                    {r && (
                        <div className={`overflow-x-auto ${query.isFetching ? 'opacity-60' : ''}`}>
                            <table className="w-full min-w-[62rem] text-sm">
                                <thead className="border-b border-slate-200 bg-slate-50 text-left text-xs font-semibold text-slate-500 uppercase">
                                    <tr>
                                        <th className="px-4 py-3">{view === 'yearly' ? 'Year' : 'Month'}</th>
                                        <th className="px-4 py-3 text-right">Income</th>
                                        <th className="px-4 py-3 text-right">Servers</th>
                                        <th className="px-4 py-3 text-right">VPS</th>
                                        <th className="px-4 py-3 text-right">Domains</th>
                                        <th className="px-4 py-3 text-right">Gateway Fees</th>
                                        <th className="px-4 py-3 text-right">Other</th>
                                        <th className="px-4 py-3 text-right">Total Expense</th>
                                        <th className="px-4 py-3 text-right">Profit</th>
                                        <th className="px-4 py-3 text-right">Margin</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {view === 'yearly'
                                        ? [...r.years].reverse().map((y) => (
                                              <tr
                                                  key={y.year}
                                                  className="cursor-pointer hover:bg-slate-50/80"
                                                  onClick={() => {
                                                      setSelectedYear(y.year);
                                                      setPreset('year');
                                                      setView('monthly');
                                                  }}
                                              >
                                                  <td className="px-4 py-3 font-medium text-slate-900">
                                                      <span className="inline-flex items-center gap-1.5 text-accent hover:underline">
                                                          <Calendar size={14} /> {y.year}
                                                      </span>
                                                      <span className="ml-2 text-xs font-normal text-slate-400">
                                                          ({y.months_count} {y.months_count === 1 ? 'month' : 'months'})
                                                      </span>
                                                  </td>
                                                  <td className="px-4 py-3 text-right font-medium text-emerald-700 tabular-nums">
                                                      {money(y.income)}
                                                      {Number(y.refunds) > 0 && (
                                                          <div className="text-[11px] font-normal text-slate-400">
                                                              -{money(y.refunds)} refund
                                                          </div>
                                                      )}
                                                  </td>
                                                  <td className="px-4 py-3 text-right text-slate-600 tabular-nums">{money(y.expenses.servers)}</td>
                                                  <td className="px-4 py-3 text-right text-slate-600 tabular-nums">{money(y.expenses.vps)}</td>
                                                  <td className="px-4 py-3 text-right text-slate-600 tabular-nums">{money(y.expenses.domains)}</td>
                                                  <td className="px-4 py-3 text-right text-slate-600 tabular-nums">{money(y.expenses.gateway_fees)}</td>
                                                  <td className="px-4 py-3 text-right text-slate-600 tabular-nums">{money(y.expenses.other)}</td>
                                                  <td className="px-4 py-3 text-right font-medium text-amber-700 tabular-nums">
                                                      {money(y.expenses.total)}
                                                  </td>
                                                  <td className="px-4 py-3 text-right">
                                                      <Profit value={y.profit} />
                                                  </td>
                                                  <td className="px-4 py-3 text-right text-slate-600 tabular-nums">
                                                      {y.margin === null ? '-' : `${y.margin.toFixed(1)}%`}
                                                  </td>
                                              </tr>
                                          ))
                                        : [...r.months].reverse().map((m) => (
                                              <tr key={m.month} className="hover:bg-slate-50/60">
                                                  <td className="px-4 py-3 font-medium text-slate-900">
                                                      {monthLabel(m.month)}
                                                      {m.month === currentYm && (
                                                          <span className="ml-2 rounded-full bg-sky-50 px-2 py-0.5 text-[10px] font-bold text-sky-700">
                                                              So far
                                                          </span>
                                                      )}
                                                  </td>
                                                  <td className="px-4 py-3 text-right font-medium text-emerald-700 tabular-nums">
                                                      {money(m.income)}
                                                      {Number(m.refunds) > 0 && (
                                                          <div className="text-[11px] font-normal text-slate-400">
                                                              -{money(m.refunds)} refund
                                                          </div>
                                                      )}
                                                  </td>
                                                  <td className="px-4 py-3 text-right text-slate-600 tabular-nums">{money(m.expenses.servers)}</td>
                                                  <td className="px-4 py-3 text-right text-slate-600 tabular-nums">{money(m.expenses.vps)}</td>
                                                  <td className="px-4 py-3 text-right text-slate-600 tabular-nums">{money(m.expenses.domains)}</td>
                                                  <td className="px-4 py-3 text-right text-slate-600 tabular-nums">{money(m.expenses.gateway_fees)}</td>
                                                  <td className="px-4 py-3 text-right text-slate-600 tabular-nums">{money(m.expenses.other)}</td>
                                                  <td className="px-4 py-3 text-right font-medium text-amber-700 tabular-nums">
                                                      {money(m.expenses.total)}
                                                  </td>
                                                  <td className="px-4 py-3 text-right">
                                                      <Profit value={m.profit} />
                                                  </td>
                                                  <td className="px-4 py-3 text-right text-slate-600 tabular-nums">
                                                      {m.margin === null ? '-' : `${m.margin.toFixed(1)}%`}
                                                  </td>
                                              </tr>
                                          ))}
                                </tbody>
                                <tfoot className="border-t-2 border-slate-200 bg-slate-50/70 font-semibold">
                                    <tr>
                                        <td className="px-4 py-3">Total</td>
                                        <td className="px-4 py-3 text-right text-emerald-700 tabular-nums">{money(r.totals.income)}</td>
                                        <td className="px-4 py-3 text-right text-slate-700 tabular-nums">{money(r.totals.expenses.servers)}</td>
                                        <td className="px-4 py-3 text-right text-slate-700 tabular-nums">{money(r.totals.expenses.vps)}</td>
                                        <td className="px-4 py-3 text-right text-slate-700 tabular-nums">{money(r.totals.expenses.domains)}</td>
                                        <td className="px-4 py-3 text-right text-slate-700 tabular-nums">{money(r.totals.expenses.gateway_fees)}</td>
                                        <td className="px-4 py-3 text-right text-slate-700 tabular-nums">{money(r.totals.expenses.other)}</td>
                                        <td className="px-4 py-3 text-right text-amber-700 tabular-nums">{money(r.totals.expenses.total)}</td>
                                        <td className="px-4 py-3 text-right">
                                            <Profit value={r.totals.profit} />
                                        </td>
                                        <td className="px-4 py-3 text-right tabular-nums">
                                            {r.totals.margin === null ? '-' : `${r.totals.margin.toFixed(1)}%`}
                                        </td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    )}
                </QueryState>
                <p className="border-t border-slate-200 px-4 py-2.5 text-xs text-slate-500">
                    Income is actual cash received via payment gateways less refunds (credit applications and Mass Pay child rows are excluded to avoid double-counting).
                    Expenses include Server bills, VPS monthly costs, Domain registrar costs{r && r.notes.estimated_domain_cost > 0 ? ' (incl. TLD estimates where no charge was synced)' : ''}, Gateway fees, and Other recorded expenses. All totals are in BDT.
                </p>
            </section>

            {/* Other / Manual Expenses List */}
            <section className="card overflow-hidden">
                <header className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-4 py-3">
                    <div>
                        <h3 className="font-semibold text-slate-900">Other Business Expenses</h3>
                        <p className="text-xs text-slate-500">
                            Manual expenses (salaries, office rent, marketing, software, tax, etc.) included in the &ldquo;Other&rdquo; column above.
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <input
                            type="search"
                            aria-label="Search expenses"
                            className="ui-input h-9 w-48"
                            placeholder="Search title or note..."
                            value={expenseSearch}
                            onChange={(e) => setExpenseSearch(e.target.value)}
                        />
                        <select
                            aria-label="Filter by category"
                            className="ui-input h-9 w-44"
                            value={expenseCategory}
                            onChange={(e) => setExpenseCategory(e.target.value)}
                        >
                            <option value="">All categories</option>
                            {Object.entries(categories).map(([key, label]) => (
                                <option key={key} value={key}>
                                    {label}
                                </option>
                            ))}
                        </select>
                        <Button type="button" onClick={() => setEditingExpense('new')}>
                            <Plus size={14} /> Add Expense
                        </Button>
                    </div>
                </header>

                <QueryState query={expensesQuery}>
                    {expensesQuery.data?.expenses.length === 0 ? (
                        <p className="px-4 py-8 text-center text-sm text-slate-500">
                            No custom expenses recorded in this period. Click &ldquo;Add Expense&rdquo; to record salaries, rent, ads or other overheads.
                        </p>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[42rem] text-sm">
                                <thead className="border-b border-slate-200 bg-slate-50 text-left text-xs font-semibold text-slate-500 uppercase">
                                    <tr>
                                        <th className="px-4 py-2.5">Date</th>
                                        <th className="px-4 py-2.5">Title</th>
                                        <th className="px-4 py-2.5">Category</th>
                                        <th className="px-4 py-2.5 text-right">Amount</th>
                                        <th className="px-4 py-2.5 text-right">BDT</th>
                                        <th className="px-4 py-2.5 text-right">Actions</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {expensesQuery.data?.expenses.map((exp) => (
                                        <tr key={exp.id} className="hover:bg-slate-50/60">
                                            <td className="px-4 py-2.5 whitespace-nowrap text-slate-600 tabular-nums">{exp.incurred_on}</td>
                                            <td className="px-4 py-2.5">
                                                <div className="font-medium text-slate-900">{exp.title}</div>
                                                {exp.note && <div className="text-xs text-slate-500">{exp.note}</div>}
                                            </td>
                                            <td className="px-4 py-2.5">
                                                <span className="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-700">
                                                    {exp.category_label}
                                                </span>
                                            </td>
                                            <td className="px-4 py-2.5 text-right text-slate-600 tabular-nums">
                                                {exp.currency} {exp.amount}
                                            </td>
                                            <td className="px-4 py-2.5 text-right font-medium text-slate-900 tabular-nums">
                                                {money(exp.amount_bdt)}
                                            </td>
                                            <td className="px-4 py-2.5 text-right">
                                                <div className="inline-flex items-center gap-1">
                                                    <button
                                                        type="button"
                                                        aria-label={`Edit ${exp.title}`}
                                                        onClick={() => setEditingExpense(exp)}
                                                        className="icon-btn h-8 w-8 text-slate-600"
                                                    >
                                                        <Pencil size={14} />
                                                    </button>
                                                    <button
                                                        type="button"
                                                        aria-label={`Delete ${exp.title}`}
                                                        disabled={deleteExpense.isPending}
                                                        onClick={() => ask(`Delete expense "${exp.title}"?`, () => deleteExpense.mutate(exp.id))}
                                                        className="icon-btn h-8 w-8 text-rose-600"
                                                    >
                                                        <Trash2 size={14} />
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </QueryState>
            </section>

            {editingExpense && (
                <ExpenseFormModal
                    expense={editingExpense === 'new' ? null : editingExpense}
                    categories={categories}
                    onClose={() => setEditingExpense(null)}
                    onSaved={refreshAll}
                />
            )}
        </div>
    );
}
