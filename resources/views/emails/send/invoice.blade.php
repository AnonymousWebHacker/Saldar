    @component('mail::layout')
    {{-- Header --}}
    @slot('header')
        @component('mail::header', ['url' => ''])
        @if($data['company']['logo'])
            <img class="header-logo" src="{{asset($data['company']['logo'])}}" alt="{{$data['company']['name']}}">
        @else
            {{$data['company']['name']}}
        @endif
        @endcomponent
    @endslot

    {{-- The layout passes its main slot through Markdown. Keep the rendered
         HTML components in the subcopy slot so their indentation stays HTML. --}}
    @slot('subcopy')
        <h1 style="font-size: 26px; line-height: 1.25; margin: 0 0 18px;">
            @lang('pdf_invoice_label') {{ $data['invoice']['invoice_number'] }}
        </h1>
        <table width="100%" cellpadding="0" cellspacing="0" role="presentation" style="background-color: #f6f3fa; border: 1px solid #ebe4f1; border-radius: 12px; margin-bottom: 24px;">
            <tr>
                <td style="padding: 18px 20px;">
                    <p style="margin: 0 0 6px;">@lang('pdf_bill_to') <strong>{{ $data['customer']['name'] ?? '' }}</strong></p>
                    <p style="margin: 0 0 6px;">@lang('pdf_invoice_due_date') <strong>{{ $data['invoice']['formattedDueDate'] ?: '—' }}</strong></p>
                    <p style="margin: 12px 0 0;">@lang('pdf_amount_due')<br>
                        <strong style="font-size: 24px; line-height: 1.3;">{{ html_entity_decode(strip_tags($data['invoice']['formattedDueAmount'])) }}</strong>
                    </p>
                </td>
            </tr>
        </table>

        <div>{!! $data['body'] !!}</div>
        @if($data['has_attachment'] ?? $data['attach']['data'])
            <p style="margin: 12px 0 0;">@lang('invoice_mail.attachment')</p>
        @endif

        @if(!empty($data['public_checkout']))
            @component('mail::button', ['url' => $data['url'], 'color' => 'primary'])
                @lang('invoice_mail.view_and_pay')
            @endcomponent
        @elseif(!empty($data['payment_link']))
            @if(!empty($data['payment_label']))
                <p style="margin: 8px 0 0;">@lang('invoice_mail.yape_simulation')</p>
            @endif
            @component('mail::button', [
                'url' => $data['payment_link'],
                'color' => 'primary',
                'icon' => !empty($data['payment_label']) && Route::has('pgm.yape.logo') ? route('pgm.yape.logo') : null,
            ])
                {{ $data['payment_label'] ?? __('invoice_mail.pay_online') }}
            @endcomponent
            @if(empty($data['payment_label']) || empty($data['has_attachment']))
                <p style="margin: 0; text-align: center;">
                    <a href="{{ $data['url'] }}">@lang('mail_view_invoice')</a>
                </p>
            @endif
        @else
            @component('mail::button', ['url' => $data['url'], 'color' => 'primary'])
                @lang('mail_view_invoice')
            @endcomponent
        @endif
    @endslot

    {{-- Footer --}}
    @slot('footer')
        @component('mail::footer')
            @include('emails.partials.powered-by')
        @endcomponent
    @endslot
@endcomponent
