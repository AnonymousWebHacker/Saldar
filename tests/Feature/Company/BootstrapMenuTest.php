<?php

use App\Domains\Accounts\Models\Company;
use App\Domains\Accounts\Models\CompanySetting;
use App\Domains\Accounts\Models\User;
use App\Domains\Purchases\Models\SupplierCredit;
use App\Domains\Purchases\Models\SupplierRefund;
use App\Providers\AppServiceProvider;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Silber\Bouncer\BouncerFacade;

use function Pest\Laravel\getJson;

beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);

    // Navigation is only registered at boot once the schema exists, which the
    // in-memory test database does not until after boot.
    if (! Menu::get('main_menu')) {
        app()->getProvider(AppServiceProvider::class)->addMenus();
    }
});

test('owner-only navigation survives the first bootstrap after login', function () {
    // The SPA only learns which workspace it is in from this response, so the
    // call it makes right after login carries no company header. A platform
    // administrator is exempt from the company middleware's header rewrite,
    // which used to leave the owner gate on navigation entries unmet.
    $user = User::findOrFail(1);
    $company = $user->companies()->firstOrFail();

    expect($user->isSuperAdmin())->toBeTrue();
    expect($company->owner_id)->toBe($user->id);

    Sanctum::actingAs($user, ['*']);

    $withoutHeader = getJson('/api/v1/bootstrap')->assertOk();
    $withHeader = $this->withHeaders(['company' => $company->id])
        ->getJson('/api/v1/bootstrap')
        ->assertOk();

    expect($withoutHeader->json('current_company.id'))->toBe($company->id);
    expect(collect($withoutHeader->json('main_menu'))->pluck('name')->all())
        ->toContain('Members');
    expect($withoutHeader->json('main_menu'))->toEqual($withHeader->json('main_menu'));
    expect($withoutHeader->json('setting_menu'))->toEqual($withHeader->json('setting_menu'));
});

test('sales and purchases each expose four primary destinations', function () {
    Sanctum::actingAs(User::findOrFail(1), ['*']);
    $menu = collect(getJson('/api/v1/bootstrap')->assertOk()->json('main_menu'));

    expect($menu->where('group', 'documents')->sortBy('priority')->pluck('name')->values()->all())
        ->toBe(['Customers', 'Estimates', 'Invoices', 'Payments']);
    expect($menu->where('group', 'purchases')->sortBy('priority')->pluck('name')->values()->all())
        ->toBe(['Supplier', 'Bill', 'Expenses', 'SupplierPayment']);
});

test('a platform administrator can open company views without owner grants', function () {
    $company = User::findOrFail(1)->companies()->firstOrFail();
    $user = User::factory()->create(['role' => 'super admin']);
    $user->companies()->attach($company->id);
    Sanctum::actingAs($user, ['*']);
    $this->withHeaders(['company' => $company->id]);

    $bootstrap = $this->getJson('/api/v1/bootstrap')->assertOk();

    expect(collect($bootstrap->json('main_menu'))->pluck('name')->all())
        ->toContain('Estimates', 'Supplier', 'Bill', 'Expenses', 'SupplierPayment');
    expect(collect($bootstrap->json('current_user_abilities'))->pluck('name')->all())
        ->toContain('view-estimate', 'view-expense');

    $this->getJson('/api/v1/estimates')->assertOk();
    $this->getJson('/api/v1/expenses')->assertOk();
});

test('secondary purchase permissions keep their parent navigation accessible', function (string $ability, string $model, array $expected) {
    $company = User::findOrFail(1)->companies()->firstOrFail();
    $user = User::factory()->create(['role' => 'customer']);
    $user->companies()->attach($company->id);
    BouncerFacade::scope()->to($company->id);
    BouncerFacade::allow($user)->to($ability, $model);
    BouncerFacade::refresh();
    Sanctum::actingAs($user);

    $menu = collect($this->withHeaders(['company' => $company->id])->getJson('/api/v1/bootstrap')->assertOk()->json('main_menu'));
    expect($menu->where('group', 'purchases')->pluck('name')->sort()->values()->all())->toBe($expected);
})->with([
    ['view-supplier-credit', SupplierCredit::class, ['Bill']],
    ['view-supplier-refund', SupplierRefund::class, ['SupplierPayment']],
]);

test('opt-in shell bootstrap sends less data without changing company permissions or branding', function () {
    $user = User::findOrFail(1);
    $company = $user->companies()->firstOrFail();
    Sanctum::actingAs($user, ['*']);
    $this->withHeaders(['company' => $company->id]);

    foreach (['', 'admin_mode=1'] as $variant) {
        $full = $this->getJson('/api/v1/bootstrap?'.$variant)->assertOk();
        $shell = $this->getJson('/api/v1/bootstrap?view=shell&'.$variant)->assertOk();

        $legacy = $full->json();
        $compact = $shell->json();
        expect($legacy['config'])->toHaveKey('main_menu');
        expect($legacy['current_user']['companies'])->not->toBeEmpty();
        expect(array_keys($compact['config']))->toBe(['languages', 'fiscal_years']);
        expect($compact['current_user'])->not->toHaveKey('companies');

        if ($variant === '') {
            expect($compact['current_company'])->toBeNull();
            expect($compact['current_company_id'])->toBe($company->id);
            $compact['current_company'] = collect($compact['companies'])->firstWhere('id', $company->id);
            unset($compact['current_company_id']);
        }

        $legacy['config'] = array_intersect_key($legacy['config'], $compact['config']);
        unset($legacy['current_user']['companies']);
        foreach ($legacy['companies'] as &$entry) {
            unset($entry['logo_path']);
        }
        unset($entry, $legacy['current_company']['logo_path']);
        expect($compact)->toEqual($legacy);
        expect(strlen($shell->getContent()))->toBeLessThan(strlen($full->getContent()));
    }
});

test('shell batches company profiles without exposing another company QR', function () {
    $user = User::findOrFail(1);
    $active = $user->companies()->firstOrFail();
    $others = Company::factory()->count(4)->create(['owner_id' => $user->id]);
    $user->companies()->attach($others->modelKeys());
    foreach ($others as $company) {
        CompanySetting::setSettings([
            'catalog_type' => 'services',
            'module.payment-gateway-manager.yape_qr' => 'private-other-company-image',
        ], $company->id);
    }

    Sanctum::actingAs($user, ['*']);
    $this->withHeaders(['company' => $active->id]);
    $measure = function (string $suffix): array {
        $db = DB::connection();
        $db->enableQueryLog();
        try {
            $db->flushQueryLog();
            $companies = $this->getJson('/api/v1/bootstrap'.$suffix)->assertOk()->json('companies');
            $profiles = collect($db->getQueryLog())->filter(
                fn (array $query): bool => str_contains($query['query'], 'company_settings')
                    && in_array('catalog_type', $query['bindings'], true)
            )->count();

            $roleTitles = collect($db->getQueryLog())->filter(
                fn (array $query): bool => str_contains($query['query'], 'select "roles"."title"')
                    || str_contains($query['query'], '"assigned_roles"."scope", "roles"."title"')
            )->count();

            $companyLookups = collect($db->getQueryLog())->filter(
                fn (array $query): bool => str_starts_with($query['query'], 'select * from "companies" where "companies"."id" =')
            )->count();

            $settingsQueries = collect($db->getQueryLog())
                ->filter(fn (array $query): bool => str_contains($query['query'], 'from "company_settings"')
                    && ! str_contains($query['query'], 'exists')
                    && (in_array('catalog_type', $query['bindings'], true)
                        || str_starts_with($query['query'], 'select * from "company_settings" where "company_id" =')))
                ->count();

            return [$companies, $profiles, $roleTitles, $companyLookups, $settingsQueries];
        } finally {
            $db->disableQueryLog();
            $db->flushQueryLog();
        }
    };

    [$legacy, $legacyProfiles, $legacyRoleTitles] = $measure('');
    [$shell, $shellProfiles, $shellRoleTitles, $shellCompanyLookups] = $measure('?view=shell');
    [, , , , $navigationSettingsQueries] = $measure('?view=navigation');
    expect($navigationSettingsQueries)->toBe(1);
    foreach ($legacy as &$entry) {
        unset($entry['logo_path']);
    }
    unset($entry);
    expect($shell)->toEqual($legacy);
    expect($shellProfiles)->toBe(1)->toBeLessThan($legacyProfiles);
    expect($shellCompanyLookups)->toBe(0);
    expect($shellRoleTitles)->toBe(1)->toBeLessThan($legacyRoleTitles);
    foreach ($others as $company) {
        $entry = collect($shell)->firstWhere('id', $company->id);
        expect($entry['has_yape_qr'])->toBeTrue();
        expect($entry)->not->toHaveKey('yape_qr');
    }
});

test('navigation bootstrap leaves profile details to their own endpoints', function () {
    $user = User::findOrFail(1);
    $company = $user->companies()->firstOrFail();
    $company->address()->updateOrCreate([], ['city' => 'Lima']);
    CompanySetting::setSettings(['module.payment-gateway-manager.yape_qr' => 'existing-qr'], $company->id);
    Sanctum::actingAs($user, ['*']);
    $this->withHeaders(['company' => $company->id]);

    $navigation = $this->getJson('/api/v1/bootstrap?view=navigation')->assertOk()
        ->assertJsonPath('current_company_id', $company->id)
        ->assertJsonPath('companies.0.has_yape_qr', true)
        ->assertJsonMissingPath('companies.0.yape_qr')
        ->assertJsonMissingPath('companies.0.address')
        ->assertJsonMissingPath('current_user.formatted_created_at')
        ->assertJsonMissingPath('pending_invitations');

    $shell = $this->getJson('/api/v1/bootstrap?view=shell')->assertOk()
        ->assertJsonPath('companies.0.address.city', 'Lima')
        ->assertJsonPath('companies.0.yape_qr', 'existing-qr');

    expect($navigation->json('main_menu'))->toEqual($shell->json('main_menu'));
    expect($navigation->json('current_user_abilities'))->toEqual($shell->json('current_user_abilities'));

    $this->getJson('/api/v1/current-company')->assertOk()
        ->assertJsonPath('data.address.city', 'Lima')
        ->assertJsonPath('data.yape_qr', 'existing-qr');
    $this->getJson('/api/v1/me')->assertOk()->assertJsonStructure(['data' => ['formatted_created_at']]);
});
