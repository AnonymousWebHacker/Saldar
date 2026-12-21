<?php

namespace App\Domains\Reporting\Mail;

use App\Platform\Mail\Application\OutgoingSender;
use Illuminate\Mail\Mailable;

class FinancialReportMail extends Mailable
{
    public function __construct(
        private readonly string $companyName,
        private readonly string $reportName,
        private readonly string $pdf,
    ) {}

    public function build(): static
    {
        $title = __('report_mail.title', ['company' => $this->companyName]);
        $body = __('report_mail.attachment');

        return OutgoingSender::apply($this, (string) config('mail.from.address'), config('mail.from.name'))
            ->subject($title)
            ->html('<p>'.e($body).'</p>')
            ->attachData($this->pdf, $this->reportName.'.pdf', ['mime' => 'application/pdf']);
    }
}
