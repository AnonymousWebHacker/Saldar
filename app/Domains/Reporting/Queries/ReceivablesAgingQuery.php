<?php

namespace App\Domains\Reporting\Queries;

use App\Domains\Sales\Models\Invoice;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * What a company's customers owe it, split by how late the money is.
 *
 * Only issued invoices count: a draft has not been sent to anyone, and a credit
 * note never carries a due amount of its own. The figures are the invoices'
 * remaining balances in the company's base currency, so a partly paid invoice
 * counts what is still owed and invoices in other currencies add up.
 */
class ReceivablesAgingQuery
{
    /**
     * How far ahead an invoice counts as falling due soon, in days.
     */
    public const DUE_SOON_DAYS = 30;

    /**
     * Overdue (the due date has passed), due soon (due today or within
     * DUE_SOON_DAYS), and due later (beyond that, or with no due date).
     *
     * @return array{outstanding: int, outstanding_count: int, overdue: int, overdue_count: int, due_soon: int, due_later: int}
     */
    public function summary(int|string $companyId, CarbonInterface $today): array
    {
        $todayDate = $today->toDateString();
        $soonDate = $today->copy()->addDays(self::DUE_SOON_DAYS)->toDateString();

        $totals = $this->receivables($companyId)
            ->selectRaw('COUNT(*) as outstanding_count, SUM(base_due_amount) as outstanding')
            ->selectRaw('SUM(CASE WHEN due_date < ? THEN base_due_amount ELSE 0 END) as overdue', [$todayDate])
            ->selectRaw('COUNT(CASE WHEN due_date < ? THEN 1 END) as overdue_count', [$todayDate])
            ->selectRaw('SUM(CASE WHEN due_date BETWEEN ? AND ? THEN base_due_amount ELSE 0 END) as due_soon', [$todayDate, $soonDate])
            ->toBase()->first();

        return [
            'outstanding' => (int) $totals->outstanding,
            'outstanding_count' => (int) $totals->outstanding_count,
            'overdue' => (int) $totals->overdue,
            'overdue_count' => (int) $totals->overdue_count,
            'due_soon' => (int) $totals->due_soon,
            'due_later' => (int) $totals->outstanding - (int) $totals->overdue - (int) $totals->due_soon,
        ];
    }

    /**
     * Issued invoices of one company that still have money owing.
     */
    private function receivables(int|string $companyId): Builder
    {
        return Invoice::query()
            ->whereCompanyId($companyId)
            ->where('type', Invoice::TYPE_INVOICE)
            ->where('status', '!=', Invoice::STATUS_DRAFT)
            ->where('base_due_amount', '>', 0);
    }
}
