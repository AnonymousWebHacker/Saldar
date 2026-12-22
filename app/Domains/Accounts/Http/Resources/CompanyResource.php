<?php

namespace App\Domains\Accounts\Http\Resources;

use App\Domains\Accounts\Models\CompanySetting;
use App\Domains\Accounts\Models\User;
use App\Domains\Contacts\Http\Resources\AddressResource;
use App\Domains\Metadata\Http\Resources\CustomFieldValueResource;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;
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
    public const ADMIN_TABLE = 'accounts.company-resource.admin-table';

    public const NAVIGATION_ONLY = 'accounts.company-resource.navigation-only';

    private const PROFILE_KEYS = ['appearance', 'catalog_type', 'module.payment-gateway-manager.yape_qr'];

    private const WORKSPACE_PROFILES = 'accounts.company-resource.workspace-profiles';

    private const WORKSPACE_ROLES = 'accounts.company-resource.workspace-roles';

    /**
     * Prime profiles for authorized memberships, returning the active company's
     * settings for the caller to filter before including them in the response.
     */
    public static function preloadWorkspaceList(Request $request, EloquentCollection $memberships, ?int $activeId = null): Collection
    {
        if ($memberships->isEmpty()) {
            return collect();
        }

        $memberships->loadMissing($request->attributes->get(self::NAVIGATION_ONLY)
            ? ['media']
            : ['address.country', 'address.user', 'fields.customField', 'media']);

        $profiles = CompanySetting::query()
            ->whereIn('company_id', $memberships->modelKeys())
            ->where(function (EloquentBuilder $query) use ($activeId): void {
                $query->whereIn('option', self::PROFILE_KEYS);
                if ($activeId !== null) {
                    $query->orWhere('company_id', $activeId);
                }
            })
            ->get(['company_id', 'option', 'value'])
            ->groupBy('company_id')
            ->map(fn ($settings) => $settings->pluck('value', 'option'));

        $viewer = $request->user();
        $roles = self::roleAssignments($viewer)
            ->whereIn('assigned_roles.scope', $memberships->modelKeys())
            ->orderBy('assigned_roles.role_id')
            ->get(['assigned_roles.scope', 'roles.title'])
            ->unique('scope')
            ->pluck('title', 'scope');
        $request->attributes->set(self::WORKSPACE_ROLES, $roles);

        $request->attributes->set(self::WORKSPACE_PROFILES, $memberships->mapWithKeys(
            fn ($company) => [$company->id => $profiles->get($company->id, collect())->only(self::PROFILE_KEYS)],
        ));

        return $activeId === null ? collect() : $profiles->get($activeId, collect());
    }

    /**
     * @param  Request  $request
     */
    public function toArray($request): array
    {
        $company = $this->resource;
        if ($request->attributes->get(self::ADMIN_TABLE)) {
            return [
                ...$company->only(['id', 'name', 'owner_id']),
                'owner' => $company->owner?->only(['id', 'name', 'email']),
            ];
        }

        $navigation = $request->attributes->get(self::NAVIGATION_ONLY);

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
                ! $navigation && (int) $request->header('company') === $company->id
                    && $request->user()?->canManageCompanyProfile($company->id),
                fn () => $profile->get('module.payment-gateway-manager.yape_qr') ?: null
            ),
            'vat_id' => $company->vat_id,
            'tax_id' => $company->tax_id,
            'logo' => $company->logo,
            ...($profiles === null ? ['logo_path' => $company->logo_path] : []),
            'unique_hash' => $company->unique_hash,
            'owner_id' => $company->owner_id,
            'slug' => $company->slug,
            'created_at' => $company->created_at,
            'updated_at' => $company->updated_at,
            'address' => $this->when(
                ! $navigation && $company->address !== null,
                fn () => new AddressResource($company->address)
            ),
            'owner' => $this->when(
                $company->relationLoaded('owner'),
                fn () => new UserResource($company->owner)
            ),
            'user_role' => $this->assignedRoleTitle($request),
            'fields' => $this->when(
                ! $navigation && $this->fields->isNotEmpty(),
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
    private function assignedRoleTitle(Request $request): ?string
    {
        if ($roles = $request->attributes->get(self::WORKSPACE_ROLES)) {
            return $roles->get($this->id);
        }

        $viewer = Auth::user();

        if ($viewer === null) {
            return null;
        }

        return self::roleAssignments($viewer)
            ->where('assigned_roles.scope', $this->id)
            ->orderBy('assigned_roles.role_id')
            ->value('roles.title');
    }

    private static function roleAssignments(User $viewer): Builder
    {
        return DB::query()
            ->from('assigned_roles')
            ->join('roles', 'assigned_roles.role_id', '=', 'roles.id')
            ->where([
                ['assigned_roles.entity_type', '=', $viewer->getMorphClass()],
                ['assigned_roles.entity_id', '=', $viewer->id],
            ]);
    }
}
