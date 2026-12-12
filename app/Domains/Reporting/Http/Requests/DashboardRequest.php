<?php

namespace App\Domains\Reporting\Http\Requests;

use App\Support\ValidatesReportingPeriod;
use Illuminate\Foundation\Http\FormRequest;

class DashboardRequest extends FormRequest
{
    use ValidatesReportingPeriod;

    /**
     * The controller checks the dashboard ability against the company; this
     * class only shapes the period the money chart covers.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->reportingPeriodRules() + [
            'section' => ['sometimes', 'in:due_invoices,recent_payments'],
            'due_page' => ['sometimes', 'integer', 'min:1'],
            'payments_page' => ['sometimes', 'integer', 'min:1'],
            'hourly_timezone' => ['sometimes', 'required', 'timezone'],
        ];
    }
}
