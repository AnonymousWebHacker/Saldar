<?php

namespace App\Domains\Reporting\Http\Middleware;

use App\Domains\Accounts\Models\Company;
use App\Domains\Reporting\Http\Requests\EmailFinancialReportRequest;
use App\Domains\Reporting\Mail\FinancialReportMail;
use App\Platform\Mail\Contracts\MailConfigurator;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\HttpFoundation\Response;

class EmailFinancialReport
{
    public function __construct(private readonly MailConfigurator $mailConfigurator) {}

    public function handle(Request $request, Closure $next, string $reportName): Response
    {
        $recipient = app(EmailFinancialReportRequest::class)->validated('to');
        $request->query->remove('preview');
        $request->offsetUnset('preview');

        // The report controller authorizes the requested company and renders
        // the same PDF as the download action before any mail is sent.
        $response = $next($request);

        if (! $response->isSuccessful()) {
            return $response;
        }

        abort_unless($response->headers->get('Content-Type') === 'application/pdf', 500);

        $company = Company::query()->where('unique_hash', $request->route('hash'))->firstOrFail();
        $this->mailConfigurator->applyCompanyConfig($company->id);
        Mail::to($recipient)->send(new FinancialReportMail($company->name, $reportName, $response->getContent()));

        return response()->json(['success' => true]);
    }
}
