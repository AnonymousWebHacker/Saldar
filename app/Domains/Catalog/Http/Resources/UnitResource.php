<?php

namespace App\Domains\Catalog\Http\Resources;

use App\Domains\Accounts\Http\Resources\CompanyResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The payload for a measurement unit: its identity plus the company it
 * belongs to.
 */
class UnitResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  Request  $request
     */
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'unit_code' => $this->unit_code,
            'company_id' => $this->company_id,
            'company' => $this->when(
                ! ($request->isMethod('GET') && $request->query('view') === 'options') && $this->company !== null,
                fn () => new CompanyResource($this->company)
            ),
        ];
    }
}
