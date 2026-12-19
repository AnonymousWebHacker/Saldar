<?php

namespace App\Domains\Receivables\Listeners;

use App\Domains\Accounts\Models\CompanySetting;
use App\Domains\Receivables\Application\Composition\PaymentMailDefaults;
use App\Domains\Receivables\Application\PaymentService;
use App\Domains\Receivables\Events\PaymentRecorded;
use App\Domains\Receivables\Models\Payment;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Throwable;

final class SendGatewayReceipt
{
    public function __construct(
        private readonly PaymentMailDefaults $defaults,
        private readonly PaymentService $payments,
    ) {}

    public function handle(PaymentRecorded $event): void
    {
        if (! $event->settledSingleInvoice
            || $event->actorId !== null
            || ! in_array((string) $event->companyId, config('payment_receipts.gateway_companies', []), true)) {
            return;
        }

        $locale = app()->getLocale();
        $mailConfig = config('mail');

        try {
            Cache::lock('gateway-receipt:'.$event->paymentId, 120)->get(function () use ($event): void {
                $payment = Payment::query()
                    ->where('company_id', $event->companyId)
                    ->where('payment_source', 'gateway')
                    ->whereNotNull('provider_transaction_id')
                    ->whereNotNull('payment_processor')
                    ->with('customer')
                    ->find($event->paymentId);

                if (! $payment || $payment->emailLogs()->exists()) {
                    return;
                }

                $language = CompanySetting::getSetting('language', $event->companyId) ?: 'en';
                $data = $this->defaults->for($payment, $language);

                if (! filter_var($data['to'], FILTER_VALIDATE_EMAIL)
                    || ! filter_var($data['from'], FILTER_VALIDATE_EMAIL)) {
                    return;
                }

                $data['subject'] = __('payment_receipt.subject', [], $language);
                $data['body'] = __('payment_receipt.body', [], $language);
                $this->payments->send($payment, $data);
            });
        } catch (Throwable $exception) {
            report($exception);
        } finally {
            if (config('mail') !== $mailConfig) {
                $mailer = config('mail.default');
                config(['mail' => $mailConfig]);
                Mail::purge($mailer);
            }

            app()->setLocale($locale);
        }
    }
}
