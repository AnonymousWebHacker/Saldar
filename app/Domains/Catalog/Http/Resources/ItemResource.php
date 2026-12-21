<?php

namespace App\Domains\Catalog\Http\Resources;

use App\Domains\Accounts\Http\Resources\CompanyResource;
use App\Domains\Metadata\Http\Resources\CustomFieldValueResource;
use App\Domains\Money\Http\Resources\CurrencyResource;
use App\Domains\Taxation\Http\Resources\TaxResource;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ItemResource extends JsonResource
{
    public const EDITOR_RELATIONS = ['unit', 'taxes.taxType', 'taxes.currency', 'fields.customField'];

    /**
     * Transform the resource into an array.
     *
     * @param  Request  $request
     */
    public function toArray($request): array
    {
        if ($request->attributes->get('item_picker')) {
            return [
                'id' => $this->id,
                'name' => $this->name,
                'description' => $this->description,
                'price' => $this->price,
                'unit' => $this->unit_name === null ? null : ['id' => $this->unit_id, 'name' => $this->unit_name],
                'taxes' => TaxResource::collection($this->taxes),
            ];
        }

        if ($request->query('view') === 'table' && $request->attributes->has('item_table_date_format')) {
            return [
                'id' => $this->id,
                'name' => $this->name,
                'price' => $this->price,
                'unit_name' => $this->unit_name,
                'created_at' => $this->created_at,
                'formatted_created_at' => Carbon::parse($this->created_at)
                    ->translatedFormat($request->attributes->get('item_table_date_format')),
                'fields' => CustomFieldValueResource::collection($this->whenLoaded('fields')),
            ];
        }

        $item = [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'price' => $this->price,
            'unit_id' => $this->unit_id,
            'company_id' => $this->company_id,
            'creator_id' => $this->creator_id,
            'currency_id' => $this->currency_id,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'tax_per_item' => $this->tax_per_item,
            // Loaded by the caller: the listing eager-loads it, so asking
            // the database per row would undo that.
            'fields' => CustomFieldValueResource::collection($this->whenLoaded('fields')),
            'unit' => $this->when(
                $this->unit !== null,
                fn () => new UnitResource($this->unit)
            ),
            'taxes' => $this->when(
                $this->taxes->isNotEmpty(),
                fn () => TaxResource::collection($this->taxes)
            ),
        ];

        if ($request->attributes->get('item_editor')) {
            return $item;
        }

        return [
            ...$item,
            'formatted_created_at' => $request->attributes->has('item_table_date_format')
                ? Carbon::parse($this->created_at)->translatedFormat($request->attributes->get('item_table_date_format'))
                : $this->formattedCreatedAt,
            'company' => $this->when($this->company !== null, fn () => $this->companyPayload($request)),
            'currency' => $this->when(
                $this->currency !== null,
                fn () => new CurrencyResource($this->currency)
            ),
        ];
    }

    private function companyPayload(Request $request): array
    {
        $key = self::class.'.company.'.$this->company_id;
        if (! $request->attributes->has($key)) {
            $request->attributes->set($key, (new CompanyResource($this->company))->resolve($request));
        }

        return $request->attributes->get($key);
    }
}
