<?php

use App\Domains\Purchases\Application\PurchaseDocumentService;
use App\Domains\Purchases\Application\SupplierSettlementService;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

beforeEach(fn () => purchaseFixtures($this));

it('keeps compact purchase tables equivalent to the original lists, with smaller payloads and fewer queries', function () {
    $documents = app(PurchaseDocumentService::class);
    $settlements = app(SupplierSettlementService::class);
    $payload = purchaseBillPayload($this);
    $payload['items'] = array_fill(0, 8, $payload['items'][0]);
    $bill = $documents->saveBill(null, $this->companyId, $this->user->id, $payload);
    $payment = $settlements->recordPayment($this->companyId, $this->user->id, [
        'supplier_id' => $this->supplier->id,
        'currency_id' => $this->currencyId,
        'exchange_rate' => 1,
        'amount' => 100000,
        'payment_date' => '2026-09-02',
        'allocations' => [['bill_id' => $bill->id, 'amount' => 70000]],
    ]);
    $refund = [
        'supplier_payment_id' => $payment->id,
        'amount' => 5000,
        'exchange_rate' => 1,
        'payment_date' => '2026-09-03',
    ];
    $settlements->recordRefund($this->companyId, $this->user->id, $refund);
    $voidRefund = $settlements->recordRefund($this->companyId, $this->user->id, $refund);
    $settlements->void($voidRefund, 'Incorrect entry');

    $this->getJson('/api/v1/bills')->assertOk(); // Warm framework/permissions.
    $measure = function (string $url): array {
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $response = $this->getJson($url)->assertOk();

            return [$response, count(DB::getQueryLog()), strlen($response->getContent())];
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    };

    foreach ([
        'bills' => ['id', 'number', 'due_date', 'status', 'total', 'due_amount', 'settlement_status', 'supplier', 'currency'],
        'supplier-payments' => ['id', 'number', 'payment_date', 'status', 'amount', 'available_amount', 'supplier', 'currency'],
        'suppliers' => ['id', 'name', 'enabled', 'email'],
    ] as $route => $keys) {
        $base = "/api/v1/{$route}?limit=1";
        [$full, $fullQueries, $fullBytes] = $measure($base);
        [$table, $tableQueries, $tableBytes] = $measure($base.'&view=table');
        $expected = Arr::only($full->json('data.0'), $keys);

        if (isset($expected['supplier'])) {
            $expected['supplier'] = Arr::only($expected['supplier'], ['id', 'name']);
        }

        expect($table->json('data.0'))->toEqual($expected)
            ->and($table->json('meta.total'))->toBe($full->json('meta.total'))
            ->and($tableQueries)->toBeLessThan($fullQueries)
            ->and($tableBytes)->toBeLessThan($fullBytes);
        if ($route === 'supplier-payments') {
            $table->assertJsonPath('data.0.available_amount', 25000);
        }
        if (getenv('PURCHASE_TABLE_METRICS')) {
            printf("%s: SQL %d -> %d, response bytes %d -> %d\n", $route, $fullQueries, $tableQueries, $fullBytes, $tableBytes);
        }
    }

    $this->getJson("/api/v1/bills/{$bill->id}?view=table")->assertOk()->assertJsonCount(8, 'data.items');
    $this->getJson("/api/v1/supplier-payments/{$payment->id}?view=table")->assertOk()->assertJsonCount(2, 'data.refunds');
    $this->getJson("/api/v1/suppliers/{$this->supplier->id}?view=table")->assertOk()->assertJsonStructure(['data' => ['balances', 'currency']]);
});
