<?php

namespace App\Domains\Sales\Mail;

use App\Domains\Accounts\Models\CompanySetting;
use App\Domains\Sales\Models\Invoice;
use App\Platform\Mail\Application\OutgoingSender;
use App\Platform\Mail\Models\EmailLog;
use App\Platform\Persistence\ModelIdentityMap;
use App\Support\PublicToken;
use App\Support\Urls\CustomerUrl;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Queue\SerializesModels;

/**
 * The invoice as its customer receives it.
 *
 * Assembling the message has a side effect. Every send is first written to
 * the email log. The log token remains the fallback for documents without
 * a short public invoice link.
 *
 * The PDF rides along only when the caller left a renderer in the payload;
 * whether it did is the company's attachment setting talking, decided
 * upstream rather than here.
 */
class SendInvoiceMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public $data = [];

    /**
     * @param  array  $data  sender and recipients, the already-interpolated
     *                       subject and body, the invoice payload, and the
     *                       optional PDF renderer under `attach.data`
     */
    public function __construct(
        $data
    ) {
        $this->data = $data;
        $this->locale(CompanySetting::getSetting('language', $data['company']->id) ?: 'en');
    }

    public function headers(): Headers
    {
        return new Headers(text: [
            'Content-Language' => str_replace('_', '-', $this->locale ?: 'en'),
        ]);
    }

    /**
     * @return $this
     */
    public function build()
    {
        $token = $this->logDelivery();
        $this->data['url'] = $this->data['public_invoice_url']
            ?? CustomerUrl::route('invoice', ['email_log' => $token]);

        $payload = $this->data;

        $message = OutgoingSender::apply($this, $payload['from'], config('mail.from.name'))
            ->subject($payload['subject'])
            ->markdown('emails.send.invoice', [
                // Handed over as a list, not as a keyed array. The numeric
                // keys that produces are inert: the view reads $data, which
                // Laravel already supplies from the public property above.
                'data',
                $this->data,
            ]);

        $pdf = $payload['attach']['data'];

        if ($pdf) {
            $message->attachData(
                $pdf->output(),
                $payload['invoice']['invoice_number'].'.pdf'
            );
        }

        return $message;
    }

    /**
     * Record the outgoing message and give back the token that identifies it
     * in a public link.
     */
    private function logDelivery(): string
    {
        $payload = $this->data;
        $alias = ModelIdentityMap::aliasFor(Invoice::class);

        $log = EmailLog::create([
            'from' => $payload['from'],
            'to' => $payload['to'],
            'cc' => $payload['cc'] ?? null,
            'bcc' => $payload['bcc'] ?? null,
            'subject' => $payload['subject'],
            'body' => $payload['body'],
            'mailable_type' => $alias,
            'mailable_id' => $payload['invoice']['id'],
        ]);

        $log->token = PublicToken::make();

        $log->save();

        return $log->token;
    }
}
