<?php

use App\Domains\Accounts\Application\CompanyService;
use App\Domains\Accounts\Models\Company;
use App\Domains\Contacts\Models\Customer;
use App\Domains\Sales\Models\Invoice;
use App\Platform\Modules\Contracts\InvoiceReminderReader;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Event;

use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

test('a consented recipient receives a stable invoice link within its company', function () {
    $this->seed(DatabaseSeeder::class);
    $company = Company::factory()->create();
    app(CompanyService::class)->setupDefaults($company);
    $otherCompany = Company::factory()->create();
    $customer = Customer::factory()->create(['company_id' => $company->id, 'phone' => '+12025550134']);
    $invoice = Invoice::factory()->create([
        'company_id' => $company->id,
        'customer_id' => $customer->id,
        'status' => Invoice::STATUS_SENT,
        'paid_status' => Invoice::STATUS_UNPAID,
        'due_date' => '2026-12-22',
        'due_amount' => 15000,
    ]);
    $reader = app(InvoiceReminderReader::class);

    expect(array_column($reader->scan($company->id, '2026-12-22', '2026-12-22'), 'invoice_id'))
        ->toBe([$invoice->id]);
    expect($reader->scan($company->id, '2026-12-22', '2026-12-22', $invoice->id))->toBe([]);
    expect($reader->read($otherCompany->id, $invoice->id))->toBeNull();
    expect($reader->recipient($company->id, $invoice->id, $customer->id, '+12025550135'))->toBeNull();
    $recipient = $reader->recipient($company->id, $invoice->id, $customer->id, '+12025550134');
    expect($recipient)->not->toBeNull();
    expect($reader->recipient($company->id, $invoice->id, $customer->id, '+12025550134'))->toBe($recipient);

    $token = basename($recipient['url']);
    $shortPath = '/f/'.$token;
    $viewerPath = '/customer/invoices/view/'.$token;
    Event::fake(['invoiceshelf.invoice.start-customer-checkout']);
    get($shortPath)->assertRedirect($viewerPath);
    getJson('/customer/invoices/'.$token)->assertOk()->assertJsonPath('data.id', $invoice->id);
    Event::assertNotDispatched('invoiceshelf.invoice.start-customer-checkout');

    $invoice->update(['status' => Invoice::STATUS_COMPLETED, 'paid_status' => Invoice::STATUS_PAID, 'due_amount' => 0]);
    expect($reader->read($company->id, $invoice->id)['eligible'])->toBeFalse();
    expect($reader->recipient($company->id, $invoice->id, $customer->id, '+12025550134'))->toBeNull();
    get($shortPath)->assertRedirect($viewerPath);
    postJson('/customer/invoices/'.$token.'/checkout')->assertConflict();
    Event::assertNotDispatched('invoiceshelf.invoice.start-customer-checkout');

    $invoice->update(['customer_id' => Customer::factory()->create(['company_id' => $company->id])->id]);
    get($shortPath)->assertNotFound();
    getJson('/customer/invoices/'.$token)->assertNotFound();
});
