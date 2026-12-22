<?php

use App\Domains\Contacts\Models\Customer;
use App\Domains\Receivables\Application\PaymentService;
use App\Domains\Receivables\Models\Payment;
use App\Domains\Receivables\Models\PaymentAllocation;
use App\Domains\Sales\Models\Invoice;
use App\Support\SpaTranslations;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\View;

beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);
});

test('payment receipt lists every allocated invoice and remaining credit', function () {
    $customer = Customer::factory()->create();
    $first = Invoice::factory()->create([
        'company_id' => $customer->company_id,
        'customer_id' => $customer->id,
        'invoice_number' => 'INV-ALLOCATION-ONE',
    ]);
    $second = Invoice::factory()->create([
        'company_id' => $customer->company_id,
        'customer_id' => $customer->id,
        'invoice_number' => 'INV-ALLOCATION-TWO',
    ]);
    $payment = Payment::factory()->create([
        'company_id' => $customer->company_id,
        'customer_id' => $customer->id,
        'amount' => 1000,
        'base_amount' => 1000,
    ]);
    PaymentAllocation::factory()->create([
        'payment_id' => $payment->id,
        'invoice_id' => $first->id,
        'amount' => 300,
        'base_amount' => 300,
    ]);
    PaymentAllocation::factory()->create([
        'payment_id' => $payment->id,
        'invoice_id' => $second->id,
        'amount' => 400,
        'base_amount' => 400,
    ]);

    request()->query->set('preview', true);
    $html = app(PaymentService::class)->getPdfData($payment)->render();

    expect($html)
        ->toContain('INV-ALLOCATION-ONE')
        ->toContain('INV-ALLOCATION-TWO')
        ->toContain(SpaTranslations::get(app()->getLocale(), 'payments.unapplied_credit'));
});

test('the built-in Dompdf receipt embeds font subsets without changing the document default', function () {
    config([
        'dompdf.defines.enable_font_subsetting' => false,
        'pdf.driver' => 'dompdf',
        'pdf.payment_receipt_font_subsetting' => true,
    ]);
    $payment = Payment::factory()->create([
        'notes' => 'Pago de José Muñoz · Perú · S/ 128.50',
    ]);

    $receipt = app(PaymentService::class)->getPdfData($payment)->output();

    expect($receipt)->toStartWith('%PDF-')
        ->and(preg_match('/\/BaseFont\s*\/[A-Z]{6}\+/', $receipt))->toBe(1)
        ->and(config('dompdf.defines.enable_font_subsetting'))->toBeFalse();

    config(['pdf.payment_receipt_font_subsetting' => false]);
    $optedOut = app(PaymentService::class)->getPdfData($payment)->output();
    expect(preg_match('/\/BaseFont\s*\/[A-Z]{6}\+/', $optedOut))->toBe(0);

    config(['pdf.payment_receipt_font_subsetting' => true]);

    // Rendering the same markup as a custom override must retain its
    // configured defaults, not inherit an option from an earlier receipt.
    View::prependNamespace('pdf_templates', resource_path('views/app/pdf'));
    $override = app(PaymentService::class)->getPdfData($payment)->output();

    expect($override)->toStartWith('%PDF-')
        ->and(preg_match('/\/BaseFont\s*\/[A-Z]{6}\+/', $override))->toBe(0)
        ->and(strlen($override))->toBeGreaterThan(strlen($receipt) * 4);
});
