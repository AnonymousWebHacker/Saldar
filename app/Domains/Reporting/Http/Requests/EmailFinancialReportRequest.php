<?php

namespace App\Domains\Reporting\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class EmailFinancialReportRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'to' => ['required', 'string', 'email:rfc', 'max:254'],
            'from_date' => ['required', 'date_format:Y-m-d'],
            'to_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:from_date'],
        ];
    }
}
