<?php

namespace App\Domains\Accounts\Http\Resources;

use App\Domains\Accounts\Models\CompanySetting;
use App\Domains\Contacts\Http\Resources\AddressResource;
use App\Domains\Metadata\Http\Resources\CustomFieldValueResource;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * A company as the admin API publishes it.
 *
 * Identity, branding and the public handle, plus the postal address when one is
 * on file and the owning account when the caller has already loaded it, and
 * the title of the role the signed-in account holds in this company. The
 * company's roles are not included: the roles endpoint lists them.
 */
class CompanyResource extends JsonResource
{
    private const PROFILE_KEYS = ['appearance', 'catalog_type', 'module.payment-gateway-manager.yape_qr'];

    private const WORKSPACE_PROFILES = 'accounts.company-resource.workspace-profiles';

    /**
     * Prime data only for the caller's already authorized memberships.
     */
    public static function preloadWorkspaceList(Request $request, Collection $memberships): void
    {
        if ($memberships->count() < 2) {
            return;
        }

        $memberships->loadMissing(['address.country', 'address.user', 'fields.customField', 'media']);

        $profiles = CompanySetting::query()
            ->whereIn('company_id', $memberships->modelKeys())
            ->whereIn('option', self::PROFILE_KEYS)
            ->get(['company_id', 'option', 'value'])
            ->groupBy('company_id')
            ->map(fn ($settings) => $settings->pluck('value', 'option'));

        $request->attributes->set(self::WORKSPACE_PROFILES, $memberships->mapWithKeys(
            fn ($company) => [$company->id => $profiles->get($company->id, collect())],
        ));
    }

    /**
     * @param  Request  $request
     */
    public function toArray($request): array
    {
        $company = $this->resource;

        $profiles = $request->attributes->get(self::WORKSPACE_PROFILES);
        $profile = $profiles?->get($company->id)
            ?? CompanySetting::getSettings(self::PROFILE_KEYS, $company->id);

        return [
            'id' => $company->id,
            'name' => $company->name,
            'appearance' => $profile->get('appearance') === 'classic' ? 'classic' : 'saldar',
            'catalog_type' => $profile->get('catalog_type') ?: 'products',
            'has_yape_qr' => filled($profile->get('module.payment-gateway-manager.yape_qr')),
            'yape_qr' => $this->when(
                (int) $request->header('company') === $company->id
                    && $request->user()?->canManageCompanyProfile($company->id),
                fn () => $profile->get('module.payment-gateway-manager.yape_qr') ?: null
            ),
            'vat_id' => $company->vat_id,
            'tax_id' => $company->tax_id,
            'logo' => $company->logo,
            'logo_path' => $company->logo_path,
            'unique_hash' => $company->unique_hash,
            'owner_id' => $company->owner_id,
            'slug' => $company->slug,
            'created_at' => $company->created_at,
            'updated_at' => $company->updated_at,
            'address' => $this->when(
                $company->address !== null,
                fn () => new AddressResource($company->address)
            ),
            'owner' => $this->when(
                $company->relationLoaded('owner'),
                fn () => new UserResource($company->owner)
            ),
            'user_role' => $this->assignedRoleTitle(),
            'fields' => $this->when(
                $this->fields->isNotEmpty(),
                fn () => CustomFieldValueResource::collection($this->fields)
            ),
        ];
    }

    /**
     * Title of the role the signed-in account holds inside this company.
     *
     * Read off the assignment table by company id, so it stays right for a
     * company other than the active one. Null when nobody is signed in, and
     * null when the account has no assignment here.
     */
    private function assignedRoleTitle(): ?string
    {
        $viewer = Auth::user();

        if ($viewer === null) {
            return null;
        }

        return DB::query()
            ->from('assigned_roles')
            ->join('roles', 'assigned_roles.role_id', '=', 'roles.id')
            ->where([
                ['assigned_roles.entity_type', '=', $viewer->getMorphClass()],
                ['assigned_roles.entity_id', '=', $viewer->id],
                ['assigned_roles.scope', '=', $this->id],
            ])
            ->value('roles.title');
    }
}
