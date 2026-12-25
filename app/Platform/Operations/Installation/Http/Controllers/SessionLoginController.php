<?php

namespace App\Platform\Operations\Installation\Http\Controllers;

use App\Domains\Accounts\Application\CompanyService;
use App\Domains\Accounts\Models\Company;
use App\Platform\Http\Controller;
use App\Platform\Operations\Installation\Application\InstallationState;
use App\Platform\Operations\Installation\Authentication\InstallWizardAuth;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class SessionLoginController extends Controller
{
    public function __invoke(Request $request, CompanyService $companies): JsonResponse
    {
        $user = $request->user();

        if ($request->boolean('skip_company')) {
            // The seed company is only a scaffold for the ordinary company setup.
            // This branch must never delete a configured company or accept a normal login token.
            abort_unless(
                $user->isSuperAdmin()
                    && InstallWizardAuth::isRequest($request)
                    && $user->currentAccessToken()?->name === InstallWizardAuth::TOKEN_NAME
                    && $user->tokenCan(InstallWizardAuth::TOKEN_ABILITY),
                403,
            );

            abort_if(
                $user->email === 'admin@invoiceshelf.com' || Hash::check('invoiceshelf@123', $user->password),
                422,
                'Set up the administrator account before completing installation.',
            );

            DB::transaction(function () use ($request, $user, $companies): void {
                $all = Company::query()->lockForUpdate()->get();
                abort_if($all->count() > 1, 422, 'An existing company cannot be skipped.');

                if ($company = $all->first()) {
                    abort_unless(
                        $company->name === 'xyz'
                            && $company->slug === 'xyz'
                            && (int) $company->owner_id === (int) $user->id
                            && $company->users()->count() === 1
                            && $company->users()->where('users.id', $user->id)->exists()
                            && ! $company->address()->exists()
                            && blank($company->tax_id)
                            && blank($company->vat_id)
                            && ! $company->media()->exists()
                            && ! $company->hasTransactions()
                            && ! $company->customFields()->exists()
                            && ! $company->taxTypes()->exists(),
                        422,
                        'An existing company cannot be skipped.',
                    );
                    $companies->delete($company);
                }
                $language = $request->input('language', 'en');
                if (in_array($language, array_column(config('invoiceshelf.languages', []), 'code'), true)) {
                    $user->setSettings(['language' => $language]);
                }
                InstallationState::complete();
            });
        }

        if (Auth::guard('web')->check()) {
            Auth::guard('web')->logout();
        }

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        Auth::guard('web')->login($user);

        if ($request->hasSession()) {
            $request->session()->regenerate();
        }

        return response()->json([
            'success' => true,
        ]);
    }
}
