<?php

namespace App\Platform\Modules\Infrastructure;

use App\Domains\Sales\Application\InvoicePublicLinks;
use App\Domains\Sales\Application\InvoiceReminderService;
use App\Domains\Sales\Models\Invoice;
use App\Platform\Modules\Contracts\InvoiceReminderReader;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

final class EloquentInvoiceReminderReader implements InvoiceReminderReader
{
    public function __construct(
        private readonly InvoiceReminderService $reminders,
        private readonly InvoicePublicLinks $links,
    ) {}

    public function scan(int $companyId, string $dueFrom, string $dueThrough, int $afterId = 0, int $limit = 50): array
    {
        return $this->query($companyId)
            ->where('id', '>', max(0, $afterId))
            ->where('due_date', '>=', CarbonImmutable::createFromFormat('!Y-m-d', $dueFrom)->toDateString())
            ->where('due_date', '<', CarbonImmutable::createFromFormat('!Y-m-d', $dueThrough)->addDay()->toDateString())
            ->whereIn('status', [Invoice::STATUS_SENT, Invoice::STATUS_VIEWED])
            ->whereIn('paid_status', [Invoice::STATUS_UNPAID, Invoice::STATUS_PARTIALLY_PAID])
            ->where('due_amount', '>', 0)
            ->where('reminders_paused', false)
            ->whereHas('customer', fn (Builder $query) => $query->where('company_id', $companyId)->where('reminders_paused', false))
            ->orderBy('id')
            ->limit(max(1, min(100, $limit)))
            ->get()
            ->map(fn (Invoice $invoice) => $this->data($invoice))
            ->all();
    }

    public function read(int $companyId, int $invoiceId): ?array
    {
        $invoice = $this->query($companyId)->find($invoiceId);

        return $invoice ? $this->data($invoice) : null;
    }

    public function recipient(int $companyId, int $invoiceId, int $customerId, string $consentedPhone): ?array
    {
        $invoice = $this->query($companyId, withPhone: true)->find($invoiceId);
        if (! $invoice || ! $this->eligible($invoice) || (int) $invoice->customer_id !== $customerId
            || ! preg_match('/^\+[1-9][0-9]{7,14}$/D', $consentedPhone)) {
            return null;
        }

        $customer = $invoice->customer;
        $currentPhone = preg_replace('/[\s().-]/', '', (string) $customer->phone);
        if ($currentPhone !== $consentedPhone) {
            return null;
        }

        $url = $this->links->forInvoice($invoice);

        return $url ? ['name' => (string) $customer->name, 'phone' => $currentPhone, 'url' => $url] : null;
    }

    private function query(int $companyId, bool $withPhone = false): Builder
    {
        $customerColumns = 'id,company_id,name,reminders_paused'.($withPhone ? ',phone' : '');

        return Invoice::query()
            ->select('id', 'company_id', 'customer_id', 'currency_id', 'invoice_number', 'due_date',
                'due_amount', 'status', 'paid_status', 'reminders_paused', 'type')
            ->where('company_id', $companyId)
            ->where('type', Invoice::TYPE_INVOICE)
            ->with(['company:id,name', 'currency:id,code,precision', 'customer:'.$customerColumns]);
    }

    private function eligible(Invoice $invoice): bool
    {
        return $this->reminders->isRemindable($invoice)
            && ! $invoice->reminders_paused
            && $invoice->customer
            && (int) $invoice->customer->company_id === (int) $invoice->company_id
            && ! $invoice->customer->reminders_paused;
    }

    private function data(Invoice $invoice): array
    {
        return [
            'invoice_id' => (int) $invoice->id,
            'company_id' => (int) $invoice->company_id,
            'company_name' => (string) $invoice->company?->name,
            'customer_id' => $invoice->customer_id === null ? null : (int) $invoice->customer_id,
            'invoice_number' => (string) $invoice->invoice_number,
            'due_date' => $invoice->due_date === null ? null : substr((string) $invoice->due_date, 0, 10),
            'due_amount' => (int) $invoice->due_amount,
            'currency_code' => $invoice->currency?->code,
            'currency_precision' => $invoice->currency ? (int) $invoice->currency->precision : null,
            'status' => (string) $invoice->status,
            'paid_status' => (string) $invoice->paid_status,
            'eligible' => $this->eligible($invoice),
        ];
    }
}
