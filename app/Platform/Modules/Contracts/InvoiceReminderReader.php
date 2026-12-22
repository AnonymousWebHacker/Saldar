<?php

namespace App\Platform\Modules\Contracts;

/**
 * @phpstan-type InvoiceReminderData array{
 *   invoice_id: int, company_id: int, company_name: string, customer_id: int|null,
 *   invoice_number: string, due_date: string|null, due_amount: int,
 *   currency_code: string|null, currency_precision: int|null, status: string,
 *   paid_status: string, eligible: bool
 * }
 */
interface InvoiceReminderReader
{
    /** @return list<InvoiceReminderData> */
    public function scan(int $companyId, string $dueFrom, string $dueThrough, int $afterId = 0, int $limit = 50): array;

    /** @return InvoiceReminderData|null */
    public function read(int $companyId, int $invoiceId): ?array;

    /**
     * @return array{name: string, phone: string, url: string}|null
     *
     * The caller supplies the phone from its current, company-scoped consent record.
     */
    public function recipient(int $companyId, int $invoiceId, int $customerId, string $consentedPhone): ?array;
}
