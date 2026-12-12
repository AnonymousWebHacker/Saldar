<?php

namespace App\Domains\Reporting\Http\Controllers\Company;

use App\Domains\Accounts\Models\Company;
use App\Domains\Accounts\Models\CompanySetting;
use App\Domains\Contacts\Models\Customer;
use App\Domains\Purchases\Models\Bill;
use App\Domains\Receivables\Models\Payment;
use App\Domains\Reporting\Http\Requests\DashboardRequest;
use App\Domains\Reporting\Queries\CashflowQuery;
use App\Domains\Reporting\Queries\PurchasesQuery;
use App\Domains\Reporting\Queries\ReceivablesAgingQuery;
use App\Domains\Sales\Models\Estimate;
use App\Domains\Sales\Models\Invoice;
use App\Domains\Sales\Models\InvoiceItem;
use App\Domains\Sales\Models\RecurringInvoice;
use App\Platform\Http\Controller;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Silber\Bouncer\BouncerFacade;

/**
 * The company overview: the money series over a period, the headline counters
 * and the two "latest activity" lists.
 *
 * The period is the company's fiscal year (see ReportingPeriod::fiscalYear),
 * the one before it with `previous_year`, or the `from_date`/`to_date` range
 * the request names.
 */
class DashboardController extends Controller
{
    /**
     * @return JsonResponse
     */
    public function __invoke(DashboardRequest $request, ReceivablesAgingQuery $receivables, CashflowQuery $cashflowQuery)
    {
        $companyId = $request->header('company');

        $this->authorize('view dashboard', Company::find($companyId));

        $canViewInvoices = BouncerFacade::can('view-invoice', Invoice::class);

        if ($request->validated('section') === 'due_invoices') {
            $page = $canViewInvoices ? $this->dueInvoices($request) : null;

            return response()->json([
                'recent_due_invoices' => $page?->items() ?? [],
                'recent_due_invoices_total' => $page?->total() ?? 0,
            ]);
        }

        if ($request->validated('section') === 'recent_payments') {
            $dateFormat = CompanySetting::getSetting('carbon_date_format', $companyId);
            $page = $this->recentPayments($request, $dateFormat);

            return response()->json([
                'recent_payments' => $page?->items() ?? [],
                'recent_payments_total' => $page?->total() ?? 0,
            ]);
        }

        // The money chart: the fiscal year by default, or the range asked for
        $settings = CompanySetting::getSettings(['fiscal_year', 'carbon_date_format'], $companyId);
        $period = $request->reportingPeriod($settings->get('fiscal_year'));
        $dateFormat = $settings->get('carbon_date_format');
        $cashflow = $cashflowQuery->series($period, hourlyTimezone: $request->validated('hourly_timezone'));

        $chartData = [
            'months' => $cashflow['labels'],
            'invoice_totals' => $cashflow['invoices'],
            'expense_totals' => $cashflow['expenses'],
            'receipt_totals' => $cashflow['receipts'],
            'net_income_totals' => $cashflow['net'],
        ];

        $customerCount = Customer::query()->whereCompany()->count();

        $canViewCustomers = BouncerFacade::can('view-customer', Customer::class);
        $range = [$period->from(), $period->to()];
        $issued = Invoice::query()
            ->whereCompany()
            ->where('type', Invoice::TYPE_INVOICE)
            ->where('status', '!=', Invoice::STATUS_DRAFT)
            ->whereNotNull('customer_id');
        $customerActivity = $canViewInvoices && $canViewCustomers ? [
            'invoiced' => $issued->clone()->whereBetween('invoice_date', $range)->distinct()->count('customer_id'),
            'first_invoiced' => $issued->clone()
                ->select('customer_id')
                ->groupBy('customer_id')
                ->havingRaw('min(invoice_date) between ? and ?', $range)
                ->toBase()
                ->getCountForPagination(),
        ] : null;

        $billedItems = $canViewInvoices ? InvoiceItem::query()
            ->whereCompany((int) $companyId)
            ->whereIn('invoice_id', Invoice::query()->whereCompany()->select('id')
                ->whereBetween('invoice_date', $range)
                ->where('status', '!=', Invoice::STATUS_DRAFT))
            ->itemAttributes()
            ->selectRaw('SUM(SUM(base_total)) OVER () as all_items_amount, COUNT(*) OVER () as item_group_count')
            ->orderByDesc('total_amount')
            ->orderBy('invoice_items.name')
            ->limit(5)
            ->toBase()
            ->get() : collect();
        $billedBreakdown = $billedItems
            ->map(fn ($item) => ['name' => $item->name, 'amount' => (int) $item->total_amount])
            ->values();
        $itemTotals = $billedItems->first();

        $upcomingRecurring = BouncerFacade::can('view-recurring-invoice', RecurringInvoice::class)
            ? RecurringInvoice::query()->where('company_id', $companyId)
                ->where('status', RecurringInvoice::ACTIVE)
                ->whereBetween('next_invoice_at', [now()->startOfDay(), now()->addDays(6)->endOfDay()])
                ->with(['customer:id,name', 'currency'])
                ->orderBy('next_invoice_at')
                ->limit(5)
                ->get()
                ->map(fn (RecurringInvoice $invoice) => [
                    'id' => $invoice->id,
                    'customer' => $invoice->customer?->name,
                    'date' => Carbon::parse($invoice->next_invoice_at)->translatedFormat($dateFormat),
                    'amount' => (int) $invoice->total,
                    'currency' => $invoice->currency,
                ])
            : null;

        // "How many invoices did we issue" counts issued documents, so the
        // reversals are left out. The money figures above deliberately keep
        // them: a credit note's negated total is exactly what nets a sale back
        // out. The outstanding sum below keeps them too, which is a quirk
        // rather than a decision — a credit note's due amount is always zero,
        // so it adds nothing, and the sum has always been taken over the lot.
        $invoiceTotals = Invoice::query()->whereCompany()
            ->selectRaw('COUNT(CASE WHEN type = ? THEN 1 END) as invoice_count', [Invoice::TYPE_INVOICE])
            ->selectRaw('COALESCE(SUM(base_due_amount), 0) as amount_due')
            ->toBase()->first();

        $estimateCount = Estimate::query()->whereCompany()->count();

        // Raw models rather than InvoiceResource: each loaded relation is
        // serialized with the full $appends set, so a column-limited
        // creditNotes load blew up inside the date accessors (the children
        // arrive without company_id) and loading them whole would run those
        // appends per credit note for nothing. Neither list needs the relation
        // anyway — credited_status is a resource-level field, and a fully
        // credited invoice has no due amount left, so it never reaches here.
        $recentDueInvoices = $canViewInvoices ? $this->dueInvoices($request) : null;

        $recentEstimates = BouncerFacade::can('view-estimate', Estimate::class)
            ? Estimate::with(['customer.media', 'customer.tableDateFormat', 'tableDateFormat'])
                ->whereCompany()
                ->take(5)
                ->latest()
                ->get()
                ->makeHidden('tableDateFormat')
            : [];

        foreach ($recentEstimates as $document) {
            $document->customer?->makeHidden(['media', 'tableDateFormat']);
        }

        $recentPayments = $this->recentPayments($request, $dateFormat);

        // The recent document lists are gated on the viewer's own document rights and come
        // back empty — never absent — when those are missing. The counters and
        // the money figures are not gated at all: holding the dashboard
        // ability is enough to see company revenue.
        return response()->json([
            'total_amount_due' => $invoiceTotals->amount_due,
            'receivables' => $receivables->summary($companyId, Carbon::now()),
            'total_customer_count' => $customerCount,
            'customer_activity' => $customerActivity,
            'billed_items' => $billedBreakdown,
            'other_billed_items' => ($itemTotals->item_group_count ?? 0) > $billedItems->count()
                ? (int) $itemTotals->all_items_amount - $billedBreakdown->sum('amount')
                : null,
            'upcoming_recurring' => $upcomingRecurring,
            'total_invoice_count' => (int) $invoiceTotals->invoice_count,
            'total_estimate_count' => $estimateCount,

            'recent_due_invoices' => $recentDueInvoices?->items() ?? [],
            'recent_due_invoices_total' => $recentDueInvoices?->total() ?? 0,
            'recent_payments' => $recentPayments?->items() ?? [],
            'recent_payments_total' => $recentPayments?->total() ?? 0,
            'recent_estimates' => $recentEstimates,

            'chart_data' => $chartData,

            'total_sales' => $cashflow['total_sales'],
            'total_receipts' => $cashflow['total_receipts'],
            'total_expenses' => $cashflow['total_expenses'],
            'payables' => BouncerFacade::can('view-bill', Bill::class)
                ? app(PurchasesQuery::class)->payables((int) $companyId)
                : null,
            'total_net_income' => $cashflow['total_net_income'],
            'period' => $cashflow['period'],
        ]);
    }

    private function dueInvoices(DashboardRequest $request): LengthAwarePaginator
    {
        return Invoice::with(['customer.media', 'customer.tableDateFormat', 'currency', 'tableSettings'])
            ->whereCompany()->where('base_due_amount', '>', 0)
            ->latest()->orderByDesc('id')
            ->paginate(5, ['*'], 'due_page', $request->integer('due_page', 1))
            ->through(function (Invoice $invoice) {
                $invoice->customer?->makeHidden(['media', 'tableDateFormat']);

                return $invoice->makeHidden(['currency', 'tableSettings']);
            });
    }

    private function recentPayments(DashboardRequest $request, ?string $dateFormat): ?LengthAwarePaginator
    {
        return BouncerFacade::can('view-payment', Payment::class)
            ? Payment::query()->whereCompany()
                ->with(['customer:id,name', 'currency', 'paymentMethod:id,name'])
                ->orderByDesc('payment_date')->orderByDesc('id')
                ->paginate(5, ['*'], 'payments_page', $request->integer('payments_page', 1))
                ->through(fn (Payment $payment) => [
                    'id' => $payment->id,
                    'customer' => $payment->customer?->name,
                    'date' => Carbon::parse($payment->payment_date)->translatedFormat($dateFormat ?? 'Y-m-d'),
                    'amount' => (int) $payment->amount,
                    'method' => $payment->paymentMethod?->name,
                    'currency' => $payment->currency,
                ])
            : null;
    }
}
