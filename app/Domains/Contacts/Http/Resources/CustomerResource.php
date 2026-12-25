<?php

namespace App\Domains\Contacts\Http\Resources;

use App\Domains\Accounts\Http\Resources\CompanyResource;
use App\Domains\Metadata\Http\Resources\CustomFieldValueResource;
use App\Domains\Money\Http\Resources\CurrencyResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A contact as the admin API publishes it.
 *
 * Alongside the stored columns it carries the account summary figures a caller
 * hydrated onto the model, a flag telling whether a portal password is on file
 * (never the hash itself), and the addresses, custom field values, company and
 * currency whenever those exist.
 */
class CustomerResource extends JsonResource
{
    public function __construct($resource, private readonly bool $preview = false, private readonly bool $includeFiscalIdentity = false)
    {
        parent::__construct($resource);
    }

    public const LIST_RELATIONS = [
        'billingAddress.country',
        'shippingAddress.country',
        'fields.customField',
        'company.address.country',
        'company.fields.customField',
        'company.media',
        'currency',
        'media',
    ];

    /**
     * @param  Request  $request
     */
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'contact_name' => $this->contact_name,
            'company_name' => $this->company_name,
            'website' => $this->website,
            'enable_portal' => $this->enable_portal,
            'reminders_paused' => (bool) $this->reminders_paused,
            'password_added' => (bool) $this->password,
            'currency_id' => $this->currency_id,
            'company_id' => $this->company_id,
            'facebook_id' => $this->facebook_id,
            'google_id' => $this->google_id,
            'github_id' => $this->github_id,
            'created_at' => $this->created_at,
            'formatted_created_at' => $this->when(! $this->preview, fn () => $this->formattedCreatedAt),
            'updated_at' => $this->updated_at,
            'avatar' => $this->avatar,
            'due_amount' => $this->due_amount,
            'base_due_amount' => $this->base_due_amount,
            'invoice_due_amount' => $this->invoice_due_amount,
            'base_invoice_due_amount' => $this->base_invoice_due_amount,
            'available_credit' => $this->available_credit,
            'base_available_credit' => $this->base_available_credit,
            'account_balance' => $this->account_balance,
            'base_account_balance' => $this->base_account_balance,
            'prefix' => $this->prefix,
            'tax_id' => $this->tax_id,
            'dni' => $this->when($this->includeFiscalIdentity, fn () => $this->dni),
            'ruc' => $this->when($this->includeFiscalIdentity, fn () => $this->ruc),
            'fiscal_document_type' => $this->when($this->includeFiscalIdentity, fn () => $this->fiscal_document_type),
            'billing' => $this->when(
                $this->billingAddress !== null,
                fn () => new AddressResource($this->billingAddress)
            ),
            'shipping' => $this->when(
                $this->shippingAddress !== null,
                fn () => new AddressResource($this->shippingAddress)
            ),
            'fields' => $this->when(
                $this->fields->isNotEmpty(),
                fn () => CustomFieldValueResource::collection($this->fields)
            ),
            'company' => $this->when(
                ! $this->preview && $this->company !== null,
                fn () => new CompanyResource($this->company)
            ),
            'currency' => $this->when(
                $this->currency !== null,
                fn () => new CurrencyResource($this->currency)
            ),
        ];
    }
}
