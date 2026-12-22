<?php

namespace App\Domains\Sales\Application;

use App\Domains\Accounts\Models\CompanySetting;
use App\Domains\Sales\Models\Invoice;
use App\Support\Urls\CustomerUrl;
use Illuminate\Database\Eloquent\Builder;

final class InvoicePublicLinks
{
    public const TOKEN_PATTERN = 's_[a-f0-9]{32}';

    public function forInvoice(Invoice $invoice, bool $prepareDraft = false): ?string
    {
        $query = $this->issuedInvoices($prepareDraft)
            ->whereKey($invoice->id)
            ->where('company_id', $invoice->company_id)
            ->where('customer_id', $invoice->customer_id);

        $cutoff = $this->expirationCutoff((int) $invoice->company_id);

        (clone $query)->where(function (Builder $eligible) use ($cutoff): void {
            $eligible->whereNull('public_token');
            if ($cutoff !== null) {
                $eligible->orWhere('public_token_issued_on', '<', $cutoff);
            }
        })->toBase()->update([
            'public_token' => 's_'.bin2hex(random_bytes(16)),
            'public_token_issued_on' => today()->toDateString(),
        ]);

        $token = $query->value('public_token');

        return $token ? CustomerUrl::route('invoice.short-link', ['token' => $token]) : null;
    }

    public function resolve(string $token): Invoice
    {
        abort_unless(preg_match('/^'.self::TOKEN_PATTERN.'$/D', $token), 404);

        $invoice = $this->issuedInvoices()->where('public_token', $token)->firstOrFail();
        $cutoff = $this->expirationCutoff((int) $invoice->company_id);
        abort_if($cutoff !== null && $invoice->public_token_issued_on < $cutoff, 403, 'Link Expired.');

        return $invoice;
    }

    private function expirationCutoff(int $companyId): ?string
    {
        $settings = CompanySetting::getSettings(['automatically_expire_public_links', 'link_expiry_days'], $companyId);

        return $settings->get('automatically_expire_public_links') === 'YES'
            ? today()->subDays(max(0, (int) $settings->get('link_expiry_days')))->toDateString()
            : null;
    }

    private function issuedInvoices(bool $includeDraft = false): Builder
    {
        return Invoice::query()
            ->where('type', Invoice::TYPE_INVOICE)
            ->whereIn('status', [
                Invoice::STATUS_SENT, Invoice::STATUS_VIEWED, Invoice::STATUS_COMPLETED,
                ...($includeDraft ? [Invoice::STATUS_DRAFT] : []),
            ]);
    }
}
