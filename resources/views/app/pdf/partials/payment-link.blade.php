{{--
    Invoice access block shared by the three stock templates. The QR points to
    the public invoice viewer. When QR printing is off, keep any direct payment link.
--}}
@php($shareLink = $invoice_share_link ?? null)
@php($documentLink = $shareLink ?? $payment_link ?? null)
@if ($documentLink)
    <div style="padding-top: 24px; page-break-inside: avoid;">
        <table style="width: 100%; border-collapse: collapse;" role="presentation">
            <tr>
                <td style="vertical-align: top; padding: 0;">
                    <div class="notes-label">
                        @lang($shareLink ? 'saldar.invoice_share_title' : 'pdf_pay_online')
                    </div>
                    <div style="margin-bottom: 6px;">
                        @lang($shareLink
                            ? ($shareLink['can_pay'] ? 'saldar.scan_to_pay_invoice' : 'saldar.scan_to_view_invoice')
                            : ($documentLink['qr'] ? 'pdf_pay_online_description' : 'pdf_pay_online_link_description'))
                    </div>
                    <a href="{{ $documentLink['url'] }}" style="color: #5851DB; text-decoration: none; word-wrap: break-word;">{{ $documentLink['url'] }}</a>
                </td>
                @if ($documentLink['qr'])
                    <td style="width: 96px; vertical-align: top; padding: 0 0 0 16px;">
                        <img src="{{ $documentLink['qr'] }}" alt="" style="width: 96px; height: 96px;">
                    </td>
                @endif
            </tr>
        </table>
    </div>
@endif
