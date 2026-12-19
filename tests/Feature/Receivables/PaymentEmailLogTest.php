<?php

use App\Domains\Accounts\Models\CompanySetting;
use App\Domains\Receivables\Application\PaymentService;
use App\Domains\Receivables\Events\PaymentRecorded;
use App\Domains\Receivables\Mail\SendPaymentMail;
use App\Domains\Receivables\Models\Payment;
use App\Platform\Mail\Models\EmailLog;
use App\Platform\Persistence\ModelIdentityMap;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;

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

test('a completed gateway payment sends one automatic receipt to the capture transport', function () {
    config(['mail.default' => 'array', 'mail.from.address' => 'billing@example.test']);
    $payment = Payment::factory()->create([
        'payment_source' => 'gateway',
        'payment_processor' => 'mercado_pago',
        'payment_method_code' => 'account_money',
        'payment_method_type' => 'account_money',
        'provider_transaction_id' => 'sandbox-operation',
    ]);
    $payment->customer->update(['email' => 'customer@example.test']);
    CompanySetting::setSettings([
        'language' => 'es',
        'payment_email_attachment' => 'YES',
        'use_custom_mail_config' => 'NO',
    ], $payment->company_id);
    config(['payment_receipts.gateway_companies' => [(string) $payment->company_id]]);
    $transport = Mail::mailer('array')->getSymfonyTransport();

    PaymentRecorded::dispatch($payment->id, $payment->company_id, null);
    expect($transport->messages())->toHaveCount(0);

    PaymentRecorded::dispatch($payment->id, $payment->company_id, null, true);
    PaymentRecorded::dispatch($payment->id, $payment->company_id, null, true);

    $message = $transport->messages()->sole()->getOriginalMessage();
    expect($payment->emailLogs()->count())->toBe(1)
        ->and($message->getSubject())->toBe('Recibo de pago')
        ->and($message->getHtmlBody())->toContain('Saldo de Mercado Pago', 'Procesador del pago')
        ->and($message->getAttachments())->toHaveCount(1);
});
