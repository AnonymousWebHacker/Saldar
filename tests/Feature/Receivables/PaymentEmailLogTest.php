<?php

use App\Domains\Accounts\Models\CompanySetting;
use App\Domains\Receivables\Application\PaymentService;
use App\Domains\Receivables\Mail\SendPaymentMail;
use App\Domains\Receivables\Models\Payment;
use App\Platform\Mail\Models\EmailLog;
use App\Platform\Persistence\ModelIdentityMap;
use Illuminate\Support\Facades\Artisan;

use function Pest\Laravel\getJson;

beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);
});

test('payment mail records a stable public link through the mail platform', function () {
    $payment = Payment::factory()->create();
    $mail = new SendPaymentMail([
        'from' => 'billing@example.com',
        'to' => 'customer@example.com',
        'subject' => 'Payment receipt',
        'body' => 'Thanks for your payment.',
        'payment' => $payment->toArray(),
        'attach' => ['data' => null],
    ]);

    $mail->build();

    $log = EmailLog::query()->sole();

    expect($log->mailable_type)->toBe(ModelIdentityMap::aliasFor(Payment::class))
        ->and((int) $log->mailable_id)->toBe($payment->id)
        ->and($log->token)->not->toBeEmpty()
        ->and($mail->data['url'])->toBe(route('payment', ['email_log' => $log->token]));

    getJson('/customer/payments/'.$log->token)
        ->assertOk()
        ->assertJsonPath('data.id', $payment->id);
});

test('the Spanish customer receipt includes the verified method and processor', function () {
    $payment = Payment::factory()->create([
        'payment_source' => 'gateway',
        'payment_processor' => 'mercado_pago',
        'payment_method_code' => 'master',
        'payment_method_type' => 'credit_card',
    ]);
    CompanySetting::setSettings(['language' => 'es'], $payment->company_id);
    $data = app(PaymentService::class)->sendPaymentData($payment, [
        'from' => 'billing@example.test',
        'to' => 'customer@example.test',
        'subject' => 'Recibo de pago',
        'body' => 'Gracias por tu pago.',
    ]);

    expect($data['gateway'])->toMatchArray([
        'method' => 'Mastercard de crédito',
        'processor' => 'Mercado Pago',
    ]);
    $data['attach']['data'] = null;
    $html = (new SendPaymentMail($data))->render();

    expect($html)->toContain('Mastercard de crédito', 'Procesador del pago', 'Mercado Pago');
    $this->actingAs($payment->customer, 'customer')->get('/payments/pdf/'.$payment->unique_hash.'?preview')->assertOk()
        ->assertSee('Mastercard de crédito')
        ->assertSee('Procesador del pago');
});
