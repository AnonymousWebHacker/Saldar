# SMS Manager integration in Saldar

## Available in the host

Listen for `App\Domains\Sales\Events\InvoiceIssued`. It carries
`int $invoiceId` and `int $companyId`. The host emits it after commit for
ordinary invoices created as sent or transitioning from draft to sent through
the normal invoice writes. It represents issuance. Email delivery, SMS
consent and outstanding balance are independent.

Use the event to enqueue work, never to send from the host transaction. Use a
unique record keyed by company, invoice, channel and notification kind or
schedule occurrence. The scheduled scan must use the same key as the event
when both can discover the same notification.

## Host reminder reader

Resolve `App\Platform\Modules\Contracts\InvoiceReminderReader` from the
container. This is a Saldar host contract, outside the upstream SDK.

- `scan(int $companyId, string $dueFrom, string $dueThrough, int $afterId = 0, int $limit = 50): array`
  scans the inclusive local due-date window (ISO calendar dates), ordered by
  invoice ID. Resume with the last returned ID. The host caps a page at 100 rows.
- `read(int $companyId, int $invoiceId): ?array` returns the current state,
  including for paid invoices. The interface documents the shared result shape.
- `recipient(int $companyId, int $invoiceId, int $customerId, string $consentedPhone): ?array`
  rechecks eligibility and compares the current contact number to the exact
  authorized E.164 number. Returns `name`, `phone` and `url` only on a match.
  Read the active consent record from module storage each time. The host does
  not treat a phone stored on a customer as consent.

For a job or scheduler use the company recorded on the job or approved config.
For an HTTP endpoint use the authenticated active company with owner
authorization (or platform super admin when explicitly administering it).
These contracts are internal and do not authorize HTTP requests.

The short `/f/{token}` link redirects to the existing public invoice viewer on
the configured customer host. Its random token continues to work after payment
until the company’s public-link expiry policy applies. A new share can replace
an expired token. Changes of recipient or company revoke the previous token.
New invoice emails use this same token for the invoice viewer, and the stock
invoice PDFs point their QR to it when invoice QR printing is enabled.
The staff invoice action `Share via WhatsApp` opens the same link in a
prepared message. The operator selects the recipient and sends the message.
Previously sent email links retain their existing behavior. Loading the link
cannot start a payment. Starting checkout continues to use the existing
explicit action and invoice/gateway validation.

Register the module command with Laravel's scheduler. The pilot transport is
SMS Gateway for Android. Use fixtures, fake delivery and synthetic phone
numbers when testing.

## Connecting the SMS Manager adapter

Replace the module's `Modules\SmsManager\UnavailableHost` binding with an
adapter in SMS Manager. Map `Host::due` to `scan` with equal date bounds
and advance by the last invoice ID. In `Host::pending`, call `read`,
look up the module's active consent for that company and customer, then
call `recipient` with the consented phone. Return no DTO if any step
fails. Both the saved number and consent must resolve to the same E.164
number. A number recorded without a country prefix is not inferred.
