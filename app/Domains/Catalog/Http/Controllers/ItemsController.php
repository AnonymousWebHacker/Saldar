<?php

namespace App\Domains\Catalog\Http\Controllers;

use App\Domains\Accounts\Models\CompanySetting;
use App\Domains\Catalog\Application\ItemService;
use App\Domains\Catalog\Http\Requests\DeleteItemsRequest;
use App\Domains\Catalog\Http\Requests\ItemsRequest;
use App\Domains\Catalog\Http\Resources\ItemResource;
use App\Domains\Catalog\Models\Item;
use App\Domains\Taxation\Models\TaxType;
use App\Platform\Http\Controller;
use Illuminate\Http\Request;

/**
 * Endpoints for the catalog of sellable items owned by the active company.
 *
 * Removal happens in batches through delete(). The resource routes advertise a
 * per-item delete as well, but nothing here answers it -- kept as is, since
 * the working path has always been the batch one.
 */
class ItemsController extends Controller
{
    /**
     * Rows per page when the caller does not ask for a size of its own.
     */
    private const DEFAULT_LIMIT = 10;

    public function __construct(
        private readonly ItemService $itemService,
    ) {}

    /**
     * One page of the company's catalog.
     *
     * The unit table is joined in so a row can carry the name of its unit
     * alongside the item's own columns. Clause order is deliberate: the
     * company narrowing goes on first, the query-string filters after it, and
     * `latest()` trails whatever explicit ordering those filters asked for. A
     * `limit` of "all" makes the paginate scope hand back the whole set.
     */
    public function index(Request $request)
    {
        $this->authorize('viewAny', Item::class);

        $filters = $request->all();
        $table = $request->query('view') === 'table';
        $options = $request->query('view') === 'options';
        $request->attributes->set('item_picker', $options);
        $request->attributes->set('tax_type_options', $options);

        if (! $options) {
            $request->attributes->set('item_table_date_format', CompanySetting::getSetting(
                'carbon_date_format', $request->header('company')
            ));
        }

        $items = Item::query()
            ->whereCompany()
            ->with(match (true) {
                $table => ['fields.customField'],
                $options => ['taxes.taxType', 'taxes.currency'],
                default => [...ItemResource::EDITOR_RELATIONS, 'company', 'currency'],
            })
            ->leftJoin('units', 'items.unit_id', '=', 'units.id')
            ->applyFilters($filters)
            ->select($table
                ? ['items.id', 'items.name', 'items.price', 'items.created_at as created_at', 'units.name as unit_name']
                : ['items.*', 'units.name as unit_name'])
            ->latest('items.created_at')
            ->paginateData($request->input('limit', self::DEFAULT_LIMIT));

        $filtered = filled($request->input('search')) || $request->input('unit_id')
            || $request->input('price') || $request->input('item_id');
        $total = $filtered
            ? Item::query()->whereCompany()->count()
            : ($request->input('limit') === 'all' ? $items->count() : $items->total());

        return ItemResource::collection($items)->additional([
            'meta' => [
                'item_total_count' => $total,
                ...($table || $options ? [] : $this->listingMeta()),
            ],
        ]);
    }

    /**
     * A single catalog entry.
     */
    public function show(Item $item)
    {
        $this->authorize('view', $item);

        return $this->respond($item);
    }

    /**
     * Put a new entry in the catalog, optionally with default taxes of its own.
     *
     * Company, creator and currency are decided from the request context, not
     * from the payload. The catalog API returns 200 for successful writes.
     */
    public function store(ItemsRequest $request)
    {
        $this->authorize('create', Item::class);

        $companyId = (int) $request->header('company');
        $creatorId = (int) $request->user()->getAuthIdentifier();

        $created = $this->itemService->create(
            $request->getItemPayload(),
            $request->input('taxes', []),
            $companyId,
            $creatorId,
            $request->input('customFields'),
        );

        return $this->respond($created)->response()->setStatusCode(200);
    }

    /**
     * Amend an existing entry.
     *
     * The submitted tax list replaces the stored one wholesale; sending an
     * empty list clears the taxes.
     */
    public function update(ItemsRequest $request, Item $item)
    {
        $this->authorize('update', $item);

        $companyId = (int) $request->header('company');

        $updated = $this->itemService->update(
            $item,
            $request->getItemPayload(),
            $request->input('taxes', []),
            $companyId,
            $request->input('customFields'),
        );

        return $this->respond($updated);
    }

    /**
     * Drop a batch of entries at once.
     *
     * Only items owned by the active company can be removed.
     */
    public function delete(DeleteItemsRequest $request)
    {
        $this->authorize('delete multiple items');

        $this->itemService->delete($request->validated('ids'), (int) $request->header('company'));

        return response()->json(['success' => true]);
    }

    private function respond(Item $item): ItemResource
    {
        $request = request();
        $relations = ItemResource::EDITOR_RELATIONS;

        if ($request->query('view') === 'editor') {
            $request->attributes->set('tax_type_options', true);
            $request->attributes->set('item_editor', true);
        } else {
            $relations = [...$relations, 'company', 'currency'];
        }

        return new ItemResource($item->loadMissing($relations));
    }

    /**
     * Extras shipped beside the listing rows: the tax types that may be
     * charged on a sale, newest first, for API clients that request the full view.
     *
     * @return array<string, mixed>
     */
    private function listingMeta(): array
    {
        return [
            'tax_types' => TaxType::query()
                ->whereCompany()
                ->where('transaction_type', TaxType::TRANSACTION_TYPE_SALES)
                ->latest()
                ->get(),
        ];
    }
}
