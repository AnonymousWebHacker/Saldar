<?php

use App\Domains\Accounts\Models\User;
use App\Domains\Contacts\Models\Customer;
use App\Domains\Receivables\Models\Payment;
use App\Domains\Receivables\Models\PaymentAllocation;
use App\Domains\Sales\Models\Invoice;
use Illuminate\Support\Facades\Artisan;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\getJson;

beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);

    $user = User::findOrFail(1);
    $this->company = $user->companies()->firstOrFail();
    $this->withHeaders(['company' => $this->company->id]);
    Sanctum::actingAs($user, ['*']);
});

test('invoice detail returns allocation rows with their payments', function () {
    $customer = Customer::factory()->create(['company_id' => $this->company->id]);
    $invoice = Invoice::factory()->create([
        'company_id' => $this->company->id,
        'customer_id' => $customer->id,
    ]);
    $payment = Payment::factory()->create([
        'company_id' => $this->company->id,
        'customer_id' => $customer->id,
    ]);
    $allocation = PaymentAllocation::factory()->create([
        'payment_id' => $payment->id,
        'invoice_id' => $invoice->id,
        'amount' => 500,
        'base_amount' => 500,
    ]);

    getJson("api/v1/invoices/{$invoice->id}")
        ->assertOk()
        ->assertJsonPath('data.payment_allocations.0.id', $allocation->id)
        ->assertJsonPath('data.payment_allocations.0.payment_id', $payment->id)
        ->assertJsonPath('data.payment_allocations.0.amount', 500)
        ->assertJsonPath('data.payment_allocations.0.payment.id', $payment->id)
        ->assertJsonPath('data.payment_allocations.0.payment.payment_number', $payment->payment_number);
});

test('gateway payment exposes the provider method and processor independently', function () {
    $customer = Customer::factory()->create(['company_id' => $this->company->id]);
    $invoice = Invoice::factory()->create([
        'company_id' => $this->company->id,
        'customer_id' => $customer->id,
    ]);
    $payment = Payment::factory()->create([
        'company_id' => $this->company->id,
        'customer_id' => $customer->id,
        'payment_method_id' => null,
        'payment_source' => 'gateway',
        'payment_processor' => 'mercado_pago',
        'payment_method_code' => 'visa',
        'payment_method_type' => 'debit_card',
        'payment_method_label' => 'Visa debit',
        'provider_transaction_id' => 'PAYMENT-TEST-101',
    ]);

    PaymentAllocation::factory()->create([
        'payment_id' => $payment->id,
        'invoice_id' => $invoice->id,
        'amount' => 500,
        'base_amount' => 500,
    ]);

    getJson("api/v1/invoices/{$invoice->id}")
        ->assertOk()
        ->assertJsonPath('data.payment_allocations.0.payment.payment_method_label', 'Visa debit')
        ->assertJsonPath('data.payment_allocations.0.payment.payment_processor_label', 'Mercado Pago');

    getJson("api/v1/payments/{$payment->id}")
        ->assertOk()
        ->assertJsonPath('data.payment_source', 'gateway')
        ->assertJsonPath('data.payment_method_type', 'debit_card')
        ->assertJsonPath('data.provider_transaction_id', 'PAYMENT-TEST-101');
});
