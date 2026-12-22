<?php

namespace App\Domains\Accounts\Http\Controllers\Admin;

use App\Domains\Accounts\Application\CompanyService;
use App\Domains\Accounts\Contracts\CompanyAddressWriter;
use App\Domains\Accounts\Http\Requests\AdminCompanyUpdateRequest;
use App\Domains\Accounts\Http\Requests\CompaniesRequest;
use App\Domains\Accounts\Http\Resources\CompanyResource;
use App\Domains\Accounts\Models\Company;
use App\Domains\Accounts\Models\CompanySetting;
use App\Domains\Accounts\Models\RolePreset;
use App\Domains\Accounts\Models\User;
use App\Platform\Http\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Silber\Bouncer\Database\Role;

class CompaniesController extends Controller
{
    public function __construct(
        private readonly CompanyService $companyService,
        private readonly CompanyAddressWriter $companyAddressWriter,
    ) {}

    public function index(Request $request)
    {
        $table = $request->query('view') === 'table';
        $companies = Company::query()
            ->with($table ? ['owner:id,name,email'] : ['owner', 'address'])
            ->when($request->has('search'), function ($query) use ($request) {
                $query->where('name', 'like', '%'.$request->search.'%');
            })
            ->when($request->has('orderByField') && $request->has('orderBy'), function ($query) use ($request) {
                $query->orderBy($request->orderByField, $request->orderBy);
            }, function ($query) {
                $query->orderBy('name', 'asc');
            })
            ->paginate($request->input('limit', 10));

        if ($table) {
            $request->attributes->set(CompanyResource::ADMIN_TABLE, true);
        }

        return CompanyResource::collection($companies);
    }

    public function show(Company $company)
    {
        $company->load(['owner', 'address']);

        return new CompanyResource($company);
    }

    public function create(AdminCompanyUpdateRequest $request): CompanyResource
    {
        $company = DB::transaction(function () use ($request): Company {
            $owner = User::query()->findOrFail($request->validated('owner_id'));
            $company = $this->companyService->createFor(
                $owner,
                $request->safe()->only(['name', 'vat_id', 'tax_id']),
                (int) $request->validated('currency'),
            );

            $this->companyAddressWriter->upsert($company, $request->validated('address'));
            $this->saveProfileSettings($request, $company);

            return $company;
        });

        return new CompanyResource($company->load(['owner', 'address']));
    }

    public function deleteCompany(Request $request, Company $company): JsonResponse
    {
        abort_unless($request->user()->isSuperAdmin(), 403);

        if ($company->name !== $request->input('name')) {
            throw ValidationException::withMessages(['name' => __('validation.company_name_not_same')]);
        }

        DB::transaction(fn () => $this->companyService->delete($company));

        return response()->json(['success' => true]);
    }

    private function saveProfileSettings(Request $request, Company $company): void
    {
        CompanySetting::setSettings($request->safe()->only(['appearance', 'catalog_type']), $company->id);
    }

    public function update(AdminCompanyUpdateRequest $request, Company $company)
    {
        $company->update([
            'name' => $request->name,
            'vat_id' => $request->vat_id,
            'tax_id' => $request->tax_id,
            'owner_id' => $request->owner_id,
        ]);

        if ($request->has('address')) {
            $this->companyAddressWriter->upsert($company, $request->validated('address'));
        }

        $this->saveProfileSettings($request, $company);
        $company->load(['owner', 'address']);

        return new CompanyResource($company);
    }

    public function store(CompaniesRequest $request)
    {
        $this->authorize('create company');

        $company = $this->companyService->createFor(
            $request->user(),
            $request->getCompanyPayload(),
            (int) $request->validated('currency'),
        );

        $this->saveProfileSettings($request, $company);

        if ($request->address) {
            $this->companyAddressWriter->upsert($company, $request->validated('address'));
        }

        return new CompanyResource($company);
    }

    public function destroy(Request $request)
    {
        $company = Company::query()->find($request->header('company'));

        $this->authorize('delete company', $company);

        if ($company->name !== $request->input('name')) {
            return respondJson(
                'company_name_must_match_with_given_name',
                'Company name must match with given name'
            );
        }

        $this->companyService->delete($company);

        return response()->json([
            'success' => true,
        ]);
    }

    public function userCompanies(Request $request)
    {
        return CompanyResource::collection($request->user()->companies);
    }

    /**
     * The roles a user can hold in a company, for the super administrator's
     * membership picker: Owner, then the presets, then the company's own.
     */
    public function roles(Company $company): JsonResponse
    {
        $roles = Role::query()->withoutGlobalScopes()
            ->where('scope', $company->id)
            ->get()
            ->map(fn (Role $role) => [
                'id' => $role->id,
                'name' => $role->name,
                'title' => $role->title ?? $role->name,
                'preset' => RolePreset::keyFromRoleName($role->name),
            ])
            ->sortBy(fn (array $role) => [
                $role['preset'] === RolePreset::OWNER ? 0 : ($role['preset'] !== null ? 1 : 2),
                mb_strtolower($role['title']),
            ])
            ->values();

        return response()->json(['data' => $roles]);
    }
}
