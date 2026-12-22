<?php

namespace App\Domains\Accounts\Http\Requests;

use App\Domains\Contacts\Models\Country;
use App\Domains\Metadata\Http\Requests\Concerns\ValidatesCustomFields;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;
use Illuminate\Validation\Validator;

/**
 * The form behind editing the company the request header points at.
 *
 * The name has to stay unique across the whole installation, the company being
 * edited excepted — and it is excepted by the header value, not by a routed
 * model, because this endpoint has no route parameter to work from.
 */
class CompanyRequest extends FormRequest
{
    use ValidatesCustomFields;

    /** Columns lifted off the validated payload onto the company row. */
    private const COMPANY_FIELDS = [
        'name',
        'vat_id',
        'tax_id',
    ];

    /**
     * Ownership is settled by the gate in the controller, so every caller that
     * got this far is let through.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The address country is required and determines the local tax ID format.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'yape_qr' => ['bail', 'sometimes', 'nullable', 'string', 'max:60000', static function ($attribute, $value, $fail): void {
                if (! preg_match('~\Adata:image/(png|jpeg);base64,([A-Za-z0-9+/]+={0,2})\z~', $value, $parts)) {
                    $fail(__('validation.image', ['attribute' => $attribute]));

                    return;
                }

                $image = base64_decode($parts[2], true);
                $info = $image === false ? false : @getimagesizefromstring($image);
                if (! $info || $info['mime'] !== 'image/'.$parts[1] || max($info[0], $info[1]) > 2048) {
                    $fail(__('validation.image', ['attribute' => $attribute]));
                }
            }],
            'appearance' => ['sometimes', Rule::in(['saldar', 'classic'])],
            'catalog_type' => ['sometimes', Rule::in(['products', 'services'])],
            'name' => [
                'required',
                $this->unclaimedName(),
            ],
            'vat_id' => [
                'nullable',
            ],
            'tax_id' => ['bail', 'nullable', 'string', function ($attribute, $value, $fail): void {
                $countryId = filter_var($this->input('address.country_id'), FILTER_VALIDATE_INT);
                if ($countryId && ! preg_match('/\A[0-9]{11}\z/', $value)
                    && Country::query()->whereKey($countryId)->where('code', 'PE')->exists()) {
                    $fail(__('validation.digits', ['attribute' => 'RUC', 'digits' => 11]));
                }
            }],
            'address.country_id' => [
                'required',
            ],
            ...$this->customFieldRules(),
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $this->validateCustomFieldAnswers($validator);
    }

    /**
     * The name has to be free across the whole installation, with one company
     * excused: the one named by the request header.
     *
     * The exception is keyed on the header value rather than on a loaded model
     * — nothing here checks that the header names a company that exists, so a
     * header pointing at nothing simply excuses no row at all.
     */
    private function unclaimedName(): Unique
    {
        return Rule::unique('companies')->ignore($this->header('company'), 'id');
    }

    /**
     * The columns to write, with a slug rebuilt from the submitted name.
     *
     * Both tax identifiers are declared as nullable rules here, so unlike the
     * creation form they do survive into the validated payload and are written
     * through. The slug is derived from the raw input rather than the
     * validated set, which is the same string either way.
     */
    public function getCompanyPayload()
    {
        return array_merge(
            Arr::only($this->validated(), self::COMPANY_FIELDS),
            ['slug' => Str::slug($this->name)]
        );
    }
}
