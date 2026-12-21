<?php

namespace App\Domains\Sales\Http\Resources;

use App\Domains\Money\Http\Resources\CurrencyResource;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Columns, navigation and actions for the estimate lists. Detail requests
 * still receive the complete estimate, including lines and notes.
 */
class EstimateTableResource extends JsonResource
{
    public function toArray($request): array
    {
        $estimate = $this->resource;
        $customer = $estimate->customer;

        return [
            'id' => $estimate->id,
            'estimate_number' => $estimate->estimate_number,
            'estimate_date' => $estimate->estimate_date,
            'expiry_date' => $estimate->expiry_date,
            'status' => $estimate->status,
            'total' => $estimate->total,
            'unique_hash' => $estimate->unique_hash,
            'customer_id' => $estimate->customer_id,
            'currency_id' => $estimate->currency_id,
            'formatted_estimate_date' => $estimate->formattedEstimateDate,
            'formatted_expiry_date' => $estimate->formattedExpiryDate,
            'currency' => $estimate->currency ? new CurrencyResource($estimate->currency) : null,
            'customer' => $customer ? [
                'id' => $customer->id,
                'name' => $customer->name,
                'email' => $customer->email,
                'currency' => $customer->currency ? new CurrencyResource($customer->currency) : null,
            ] : null,
        ];
    }
}
