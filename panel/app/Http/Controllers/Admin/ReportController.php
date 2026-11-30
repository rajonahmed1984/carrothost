<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Expense;
use App\Services\IncomeExpenseReport;
use App\Support\Currency;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ReportController extends Controller
{
    public function incomeExpense(Request $request, IncomeExpenseReport $report)
    {
        $data = $request->validate([
            'from' => 'nullable|date_format:Y-m',
            'to' => 'nullable|date_format:Y-m|after_or_equal:from',
            'year' => 'nullable|digits:4',
            'range' => 'nullable|in:all,year,12m,6m',
        ]);

        $now = CarbonImmutable::now()->startOfMonth();

        if (! empty($data['year'])) {
            $year = (int) $data['year'];
            $from = CarbonImmutable::create($year, 1, 1);
            $yearEnd = CarbonImmutable::create($year, 12, 1);
            $to = $yearEnd->gt($now) && $year === $now->year ? $now : $yearEnd;
        } elseif (($data['range'] ?? null) === 'all') {
            $from = $report->earliestMonth();
            $to = $now;
        } elseif (! empty($data['from']) && ! empty($data['to'])) {
            $from = CarbonImmutable::createFromFormat('Y-m-d', "{$data['from']}-01");
            $to = CarbonImmutable::createFromFormat('Y-m-d', "{$data['to']}-01");
        } else {
            $from = $now->subMonths(11);
            $to = $now;
        }

        if ($from->diffInMonths($to) > 120) {
            throw ValidationException::withMessages(['from' => 'Choose at most ten years.']);
        }

        return $report->report($from, $to);
    }

    public function expenses(Request $request)
    {
        $data = $request->validate([
            'from' => 'nullable|date_format:Y-m',
            'to' => 'nullable|date_format:Y-m',
            'year' => 'nullable|digits:4',
            'category' => ['nullable', Rule::in(array_keys(Expense::CATEGORIES))],
            'q' => 'nullable|string|max:100',
        ]);

        $query = Expense::with('recorder:id,name')
            ->when($data['year'] ?? null, fn ($q, $y) => $q->whereYear('incurred_on', (int) $y))
            ->when($data['from'] ?? null, fn ($q, $from) => $q->where('incurred_on', '>=', "{$from}-01"))
            ->when($data['to'] ?? null, fn ($q, $to) => $q->where('incurred_on', '<', CarbonImmutable::createFromFormat('Y-m-d', "{$to}-01")->addMonth()->toDateString()))
            ->when($data['category'] ?? null, fn ($q, $cat) => $q->where('category', $cat))
            ->when($data['q'] ?? null, fn ($q, $s) => $q->where(fn ($w) => $w->where('title', 'like', "%{$s}%")->orWhere('note', 'like', "%{$s}%")))
            ->orderByDesc('incurred_on')
            ->orderByDesc('id');

        $rows = $query->get()->map(fn (Expense $e) => [
            ...$e->toArray(),
            'amount_bdt' => number_format(Currency::toBase($e->amount, $e->currency), 2, '.', ''),
            'category_label' => Expense::CATEGORIES[$e->category] ?? $e->category,
        ]);

        return [
            'categories' => Expense::CATEGORIES,
            'expenses' => $rows,
        ];
    }

    public function storeExpense(Request $request)
    {
        $expense = Expense::create([
            ...$this->validatedExpense($request),
            'recorded_by' => auth('web')->id(),
        ]);

        ActivityLog::record('expense.created', $expense, [
            'title' => $expense->title,
            'amount' => $expense->amount,
            'currency' => $expense->currency,
            'incurred_on' => $expense->incurred_on->format('Y-m-d'),
        ]);

        return response()->json($expense, 201);
    }

    public function updateExpense(Request $request, Expense $expense)
    {
        $expense->update($this->validatedExpense($request));

        ActivityLog::record('expense.updated', $expense, [
            'title' => $expense->title,
            'amount' => $expense->amount,
            'currency' => $expense->currency,
            'incurred_on' => $expense->incurred_on->format('Y-m-d'),
        ]);

        return $expense;
    }

    public function destroyExpense(Expense $expense)
    {
        ActivityLog::record('expense.deleted', context: [
            'title' => $expense->title,
            'amount' => $expense->amount,
            'incurred_on' => $expense->incurred_on->format('Y-m-d'),
        ]);
        $expense->delete();

        return response()->noContent();
    }

    private function validatedExpense(Request $request): array
    {
        $data = $request->validate([
            'title' => 'required|string|max:120',
            'category' => ['required', Rule::in(array_keys(Expense::CATEGORIES))],
            'amount' => 'required|numeric|min:0.01|max:99999999',
            'currency' => ['required', Rule::in(Currency::SUPPORTED)],
            'incurred_on' => 'required|date_format:Y-m-d',
            'note' => 'nullable|string|max:255',
        ]);

        $data['amount'] = number_format((float) $data['amount'], 2, '.', '');

        return $data;
    }
}
