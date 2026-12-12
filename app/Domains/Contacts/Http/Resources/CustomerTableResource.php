<?php

namespace App\Domains\Contacts\Http\Resources;

use App\Domains\Money\Http\Resources\CurrencyResource;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Fields used by the customer table and its row actions.
 */
class CustomerTableResource extends JsonResource
{
    public function toArray($request): array
    {
        $customer = $this->resource;
        $currency = $customer->currency;

        return [
            'id' => $customer->id,
            'name' => $customer->name,
            'contact_name' => $customer->contact_name,
            'phone' => $customer->phone,
            'account_balance' => $customer->account_balance,
            'due_amount' => $customer->due_amount,
            'formatted_created_at' => $customer->formattedCreatedAt,
            'currency' => $this->when($currency !== null, fn () => new CurrencyResource($currency)),
        ];
    }
}
