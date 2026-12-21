<?php

use App\Domains\Accounts\Models\Company;
use App\Domains\Accounts\Models\User;
use App\Domains\Catalog\Http\Controllers\ItemsController;
use App\Domains\Catalog\Http\Requests\ItemsRequest;
use App\Domains\Catalog\Models\Item;
use App\Domains\Taxation\Models\Tax;
use App\Domains\Taxation\Models\TaxType;
use Illuminate\Support\Facades\Artisan;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);

    $user = User::find(1);
    $this->withHeaders([
        'company' => $user->companies()->first()->id,
    ]);
    Sanctum::actingAs(
        $user,
        ['*']
    );
});

test('get items', function () {
    $response = getJson('api/v1/items?page=1');

    $response->assertOk();
});

test('the catalog table returns the unit name and leaves details to the item endpoint', function () {
    $item = Item::factory()->create(['name' => 'Pilates']);
    Item::factory()->create(['name' => 'Training']);

    getJson('api/v1/items?view=table&search=Pilates&orderByField=created_at')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $item->id)
        ->assertJsonPath('data.0.unit_name', $item->unit->name)
        ->assertJsonMissingPath('data.0.company')
        ->assertJsonPath('meta.item_total_count', 2);

    getJson("api/v1/items/{$item->id}")
        ->assertOk()
        ->assertJsonPath('data.unit.name', $item->unit->name)
        ->assertJsonPath('data.description', $item->description);
});

test('the invoice item picker keeps the unit and default tax', function () {
    $item = Item::factory()->create();
    $tax = Tax::factory()->create(['item_id' => $item->id]);

    getJson('api/v1/items?view=options')
        ->assertOk()
        ->assertJsonPath('data.0.id', $item->id)
        ->assertJsonPath('data.0.description', $item->description)
        ->assertJsonPath('data.0.unit.name', $item->unit->name)
        ->assertJsonPath('data.0.taxes.0.id', $tax->id)
        ->assertJsonMissingPath('data.0.company');
});

test('item metadata only exposes sales tax types', function () {
    $companyId = User::find(1)->companies()->first()->id;
    $salesTaxType = TaxType::factory()->create([
        'company_id' => $companyId,
        'transaction_type' => TaxType::TRANSACTION_TYPE_SALES,
    ]);
    $purchaseTaxType = TaxType::factory()->create([
        'company_id' => $companyId,
        'transaction_type' => TaxType::TRANSACTION_TYPE_PURCHASES,
    ]);

    $taxTypeIds = collect(
        getJson('api/v1/items?page=1')
            ->assertOk()
            ->json('meta.tax_types')
    )->pluck('id');

    expect($taxTypeIds)
        ->toContain($salesTaxType->id)
        ->not->toContain($purchaseTaxType->id);
});

test('create item', function () {
    $item = Item::factory()->raw([
        'taxes' => [
            Tax::factory()->raw(),
            Tax::factory()->raw(),
        ],
    ]);

    $response = postJson('api/v1/items', $item);

    $this->assertDatabaseHas('items', [
        'name' => $item['name'],
        'description' => $item['description'],
        'price' => $item['price'],
        'company_id' => $item['company_id'],
    ]);

    $this->assertDatabaseHas('taxes', [
        'item_id' => $response->getData()->data->id,
    ]);

    $response->assertOk();
});

test('store validates using a form request', function () {
    $this->assertActionUsesFormRequest(
        ItemsController::class,
        'store',
        ItemsRequest::class
    );
});

test('get item', function () {
    $item = Item::factory()->create();

    $response = getJson("api/v1/items/{$item->id}");

    $response->assertOk();

    $this->assertDatabaseHas('items', [
        'name' => $item['name'],
        'description' => $item['description'],
        'price' => $item['price'],
        'company_id' => $item['company_id'],
    ]);
});

test('update item', function () {
    $item = Item::factory()->create();

    $update_item = Item::factory()->raw([
        'taxes' => [
            Tax::factory()->raw(),
        ],
    ]);

    $response = putJson('api/v1/items/'.$item->id, $update_item);

    $response->assertOk();

    $this->assertDatabaseHas('items', [
        'name' => $update_item['name'],
        'description' => $update_item['description'],
        'price' => $update_item['price'],
        'company_id' => $update_item['company_id'],
    ]);

    $this->assertDatabaseHas('taxes', [
        'item_id' => $item->id,
    ]);
});

test('update validates using a form request', function () {
    $this->assertActionUsesFormRequest(
        ItemsController::class,
        'update',
        ItemsRequest::class
    );
});

test('delete multiple items', function () {
    $items = Item::factory()->count(5)->create();

    $data = [
        'ids' => $items->pluck('id'),
    ];

    postJson('/api/v1/items/delete', $data)->assertOk();

    foreach ($items as $item) {
        $this->assertModelMissing($item);
    }
});

test('search items', function () {
    $filters = [
        'page' => 1,
        'limit' => 15,
        'search' => 'doe',
        'price' => 6,
        'unit' => 'kg',
    ];

    $queryString = http_build_query($filters, '', '&');

    $response = getJson('api/v1/items?'.$queryString);

    $response->assertOk();
});

test('create item with fixed amount tax', function () {
    $item = Item::factory()->raw([
        'taxes' => [
            Tax::factory()->raw([
                'calculation_type' => 'fixed',
                'fixed_amount' => 5000,
            ]),
        ],
    ]);

    $response = postJson('api/v1/items', $item);

    $response->assertOk();

    $this->assertDatabaseHas('items', [
        'name' => $item['name'],
        'description' => $item['description'],
        'price' => $item['price'],
        'company_id' => $item['company_id'],
    ]);

    $this->assertDatabaseHas('taxes', [
        'item_id' => $response->getData()->data->id,
        'calculation_type' => 'fixed',
        'fixed_amount' => 5000,
    ]);
});

test('including a selected item does not bypass the active company', function () {
    $own = Item::factory()->create(['name' => 'Pilates']);
    $foreign = Item::factory()->create(['company_id' => Company::factory()->create()->id]);

    getJson("/api/v1/items?view=options&search=Pilates&item_id={$foreign->id}")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $own->id);
});

test('the editor keeps the default tax and unit without loading the company profile', function () {
    $item = Item::factory()->create();
    $tax = Tax::factory()->create(['item_id' => $item->id]);

    getJson("/api/v1/items/{$item->id}?view=editor")
        ->assertOk()
        ->assertJsonPath('data.unit.id', $item->unit_id)
        ->assertJsonPath('data.taxes.0.id', $tax->id)
        ->assertJsonMissingPath('data.company')
        ->assertJsonMissingPath('data.taxes.0.tax_type.company');
});

test('bulk removal rejects a missing id without deleting valid items', function () {
    $item = Item::factory()->create();

    postJson('/api/v1/items/delete', ['ids' => [$item->id, 2147483647]])
        ->assertUnprocessable()->assertJsonValidationErrors('ids.1');

    $this->assertModelExists($item);
});

test('creating and editing through the editor return only the form data', function () {
    $response = postJson('/api/v1/items?view=editor', ['name' => 'Pilates', 'price' => 1200])
        ->assertOk()->assertJsonMissingPath('data.company');
    $id = $response->json('data.id');

    putJson("/api/v1/items/{$id}?view=editor", ['name' => 'Pilates avanzado', 'price' => 1800])
        ->assertOk()
        ->assertJsonPath('data.price', 1800)
        ->assertJsonMissingPath('data.company');
});
