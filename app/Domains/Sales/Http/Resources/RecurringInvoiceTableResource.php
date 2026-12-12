<?php

namespace App\Domains\Sales\Http\Resources;

use App\Domains\Money\Http\Resources\CurrencyResource;
use Illuminate\Http\Resources\Json\JsonResource;

class RecurringInvoiceTableResource extends JsonResource
{
    public function toArray($request): array
    {
        $schedule = $this->resource;
        $customer = $schedule->customer;

        return [
            'id' => $schedule->id,
            'customer_id' => $schedule->customer_id,
            'starts_at' => $schedule->starts_at,
            'formatted_starts_at' => $schedule->formattedStartsAt,
            'status' => $schedule->status,
            'frequency' => $schedule->frequency,
            'total' => $schedule->total,
            'customer' => $customer ? [
                'id' => $customer->id,
                'name' => $customer->name,
                'contact_name' => $customer->contact_name,
                'currency' => $customer->currency ? new CurrencyResource($customer->currency) : null,
            ] : null,
        ];
    }
}
