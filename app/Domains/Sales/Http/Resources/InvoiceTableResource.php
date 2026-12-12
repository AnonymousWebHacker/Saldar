<?php

namespace App\Domains\Sales\Http\Resources;

use App\Domains\Money\Http\Resources\CurrencyResource;

/**
 * Fields used by the invoice table, row actions and module record context.
 */
class InvoiceTableResource extends InvoiceResource
{
    public function toArray($request): array
    {
        $invoice = $this->resource;
        $customer = $invoice->customer;

        return [
            'id' => $invoice->id,
            'invoice_number' => $invoice->invoice_number,
            'type' => $invoice->type,
            'status' => $invoice->status,
            'paid_status' => $invoice->paid_status,
            'overdue' => $invoice->overdue,
            'total' => $invoice->total,
            'due_amount' => $invoice->due_amount,
            'customer_id' => $invoice->customer_id,
            'related_invoice_id' => $invoice->related_invoice_id,
            'unique_hash' => $invoice->unique_hash,
            'formatted_invoice_date' => $invoice->formattedInvoiceDate,
            'allow_edit' => $invoice->allow_edit,
            'credited_status' => $this->creditedStatus(),
            'currency' => $invoice->currency ? new CurrencyResource($invoice->currency) : null,
            'customer' => $customer ? [
                'id' => $customer->id,
                'name' => $customer->name,
                'currency' => $customer->currency ? new CurrencyResource($customer->currency) : null,
            ] : null,
        ];
    }
}
