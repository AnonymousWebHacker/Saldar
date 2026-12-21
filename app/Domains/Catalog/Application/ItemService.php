<?php

namespace App\Domains\Catalog\Application;

use App\Domains\Accounts\Models\CompanySetting;
use App\Domains\Catalog\Contracts\ItemTaxManager;
use App\Domains\Catalog\Models\Item;
use App\Domains\Metadata\Contracts\CustomFieldValueWriter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ItemService
{
    public function __construct(
        private readonly ItemTaxManager $itemTaxManager,
        private readonly CustomFieldValueWriter $customFieldValueWriter,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     * @param  array<int, array<string, mixed>>  $taxes
     * @param  iterable<int, mixed>|null  $customFields
     */
    public function create(array $attributes, array $taxes, int $companyId, int $creatorId, ?iterable $customFields = null): Item
    {
        return DB::transaction(function () use ($attributes, $taxes, $companyId, $creatorId, $customFields): Item {
            $attributes['company_id'] = $companyId;
            $attributes['creator_id'] = $creatorId;
            $attributes['currency_id'] = CompanySetting::getSetting('currency', $companyId);

            $item = Item::create($attributes);

            $this->itemTaxManager->attach($item, $taxes, $companyId);

            if ($customFields) {
                $this->customFieldValueWriter->attach($item, $customFields);
            }

            return $item;
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  array<int, array<string, mixed>>  $taxes
     * @param  iterable<int, mixed>|null  $customFields
     */
    public function update(Item $item, array $attributes, array $taxes, int $companyId, ?iterable $customFields = null): Item
    {
        return DB::transaction(function () use ($item, $attributes, $taxes, $companyId, $customFields): Item {
            $item = Item::query()->whereKey($item->id)->where('company_id', $companyId)->lockForUpdate()->firstOrFail();
            $item->update($attributes);

            $this->itemTaxManager->replace($item, $taxes, $companyId);

            if ($customFields) {
                $this->customFieldValueWriter->update($item, $customFields);
            }

            return $item;
        });
    }

    public function delete(array $ids, int $companyId): void
    {
        DB::transaction(function () use ($ids, $companyId): void {
            $items = Item::query()->where('company_id', $companyId)
                ->whereKey($ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            // Another company's ID is skipped, as before. Check all relationships
            // in one read after locking the rows so new references cannot slip in.
            $blockingRelations = ['invoiceItems', 'estimateItems', 'taxes'];
            $checks = Item::query()->whereKey($ids)->select('id')->withExists($blockingRelations)
                ->get()->keyBy('id');

            $errors = [];
            foreach ($ids as $index => $id) {
                $check = $checks->get($id);
                if (! $check) {
                    $errors["ids.$index"][] = __('validation.exists', ['attribute' => "ids.$index"]);

                    continue;
                }

                if (! $items->has($id)) {
                    continue;
                }

                foreach ($blockingRelations as $relation) {
                    if ($check->getAttribute(Str::snake($relation).'_exists')) {
                        $errors["ids.$index"][] = "Relation {$relation} exists.";
                    }
                }
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            // Keep model events, including cleanup of custom field values.
            $items->each->delete();
        });
    }
}
