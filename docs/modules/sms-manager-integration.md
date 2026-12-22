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

## Interfaces still pending

The reminder reader will require an explicit company on every lookup and a
bounded cursor for scans. The module must re-read the invoice immediately
before delivery. Drafts, credit notes, deleted or canceled documents, settled
balances and paused reminders are ineligible. A phone stored on the customer
record is contact data. The module must separately check SMS opt-in for the
company, customer and number. Never log the recipient or the public token.

The public link will resolve exactly one invoice on the configured customer
host. It must work after payment and keep checkout creation behind a separate
action that rechecks the current balance. The existing email-log token and SDK
document reader do not provide this stable per-invoice link.

Register the module's own scheduled command through Laravel and apply
company-scoped owner authorization on its settings and preview endpoints.
The transport for the pilot is SMS Gateway for Android. Tests must fake
transport delivery and use synthetic numbers.
