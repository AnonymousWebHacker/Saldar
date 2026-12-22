<?php

namespace App\Domains\Sales\Http\Controllers\CustomerPortal;

use App\Domains\Sales\Application\InvoicePaymentLinks;
use App\Domains\Sales\Application\InvoicePublicLinks;
use App\Domains\Sales\Application\InvoiceService;
use App\Domains\Sales\Events\InvoiceViewed;
use App\Domains\Sales\Http\Resources\CustomerPortal\InvoiceResource;
use App\Domains\Sales\Models\Invoice;
use App\Platform\Http\Controller;
use App\Platform\Mail\Models\EmailLog;
use App\Support\Urls\CustomerUrl;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;

class InvoicePdfController extends Controller
{
    /**
     * Answer an emailed link: the rendered document when the caller asks for
     * the file, otherwise the portal shell that frames it. Either way the
     * visit counts as the customer having read the bill.
     */
    public function getPdf(string $emailLog, Request $request)
    {
        $invoice = $this->documentBehind($emailLog);

        $this->recordReading($invoice);

        if ($request->has('pdf')) {
            return $invoice->getGeneratedPDFOrStream('invoice');
        }

        $issuer = $invoice->company_id;

        return response()->view('app', [
            'customer_logo' => get_company_setting('customer_portal_logo', $issuer),
            'current_theme' => get_company_setting('customer_portal_theme', $issuer),
        ])->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    /**
     * Serve the same document as JSON for the viewer shell, in the trimmed
     * portal shape.
     */
    public function getInvoice(string $emailLog, InvoiceService $invoices)
    {
        $invoice = $this->documentBehind($emailLog);
        $data = InvoiceResource::make($invoice)->resolve();
        $data['customer_checkout_available'] = $data['payment_link_url'] === null
            && $invoices->customerCheckoutAvailable($invoice);

        return response()->json(['data' => $data])->header('Cache-Control', 'private, no-store');
    }

    public function checkout(string $emailLog, InvoiceService $invoices)
    {
        $invoice = $this->documentBehind($emailLog);
        abort_unless($invoices->customerCheckoutAvailable($invoice)
            && app(InvoicePaymentLinks::class)->forInvoice($invoice) === null, 409);

        $url = Event::until('invoiceshelf.invoice.start-customer-checkout', [$invoice]);
        abort_unless(is_string($url) && InvoicePaymentLinks::isWebUrl($url)
            && parse_url($url, PHP_URL_SCHEME) === 'https', 503);

        return response()->json(['checkout_url' => $url])->header('Cache-Control', 'private, no-store');
    }

    /**
     * Trade an email-log token for the document it was issued for.
     *
     * Holding the token is the whole credential, so the guard is narrow. The
     * log must point at a billing document (a token minted for some other
     * kind of mail must not disclose one, however the ids line up), and the
     * link must still be inside the company's expiry window.
     */
    public function shortLink(string $token)
    {
        app(InvoicePublicLinks::class)->resolve($token);

        return redirect()->away(CustomerUrl::route('invoice', ['email_log' => $token]))
            ->header('Cache-Control', 'private, no-store')
            ->header('Referrer-Policy', 'no-referrer');
    }

    private function documentBehind(string $emailLog): Invoice
    {
        if (str_starts_with($emailLog, 's_')) {
            return app(InvoicePublicLinks::class)->resolve($emailLog);
        }

        $emailLog = EmailLog::query()->where('token', $emailLog)->firstOrFail();
        $document = $emailLog->mailable;

        if (! $document instanceof Invoice) {
            abort(404);
        }

        if ($emailLog->isExpired()) {
            abort(403, 'Link Expired.');
        }

        return $document;
    }

    /**
     * Promote a document that is still awaiting a reader, and let the issuer
     * know.
     */
    private function recordReading(Invoice $invoice): void
    {
        $unread = [Invoice::STATUS_SENT, Invoice::STATUS_DRAFT];

        if (! in_array($invoice->status, $unread)) {
            return;
        }

        $invoice->update([
            'status' => Invoice::STATUS_VIEWED,
            'viewed' => true,
        ]);

        InvoiceViewed::dispatch((int) $invoice->id, (int) $invoice->company_id);
    }
}
