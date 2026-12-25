<?php

use App\Domains\Accounts\Models\User;
use App\Platform\Operations\Installation\Authentication\InstallWizardAuth;
use App\Platform\Operations\Models\Setting;
use Illuminate\Support\Facades\Artisan;
use Laravel\Sanctum\PersonalAccessToken;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

/*
 * The setup wizard signs in with a token whose only ability is the
 * installer's. Nothing on the API checks that ability, so such a token must
 * only ever be accepted on the wizard's own requests of an unfinished
 * install, and must not outlive it.
 */

beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);

    $this->admin = User::query()->where('role', 'super admin')->firstOrFail();
    $this->company = $this->admin->companies()->firstOrFail();
    $this->wizardToken = $this->admin->createToken(InstallWizardAuth::TOKEN_NAME, [InstallWizardAuth::TOKEN_ABILITY])->plainTextToken;
});

function asBearer(string $token, bool $wizard, int $companyId): array
{
    return array_filter([
        'Authorization' => "Bearer {$token}",
        'company' => (string) $companyId,
        InstallWizardAuth::HEADER => $wizard ? InstallWizardAuth::HEADER_VALUE : null,
    ]);
}

test('a wizard token opens the wizard\'s own requests', function () {
    getJson('/api/v1/me', asBearer($this->wizardToken, true, $this->company->id))->assertOk();
});

test('a wizard token is refused everywhere else', function () {
    getJson('/api/v1/me', asBearer($this->wizardToken, false, $this->company->id))->assertUnauthorized();
    getJson('/api/v1/super-admin/companies', asBearer($this->wizardToken, false, $this->company->id))->assertUnauthorized();
});

test('an ordinary sign-in token is not affected', function () {
    $token = $this->admin->createToken('laptop')->plainTextToken;

    getJson('/api/v1/me', asBearer($token, false, $this->company->id))->assertOk();
});

test('finishing the wizard revokes its tokens', function () {
    postJson('/api/v1/installation/wizard-step', ['profile_complete' => 'COMPLETED'], asBearer($this->wizardToken, true, $this->company->id))
        ->assertOk()
        ->assertJson(['profile_complete' => 'COMPLETED']);

    expect(Setting::getSetting('profile_complete'))->toBe('COMPLETED')
        ->and(PersonalAccessToken::query()->where('name', InstallWizardAuth::TOKEN_NAME)->exists())->toBeFalse();

    getJson('/api/v1/me', asBearer($this->wizardToken, true, $this->company->id))->assertUnauthorized();
});

test('a wizard token expires on its own', function () {
    $token = postJson('/api/v1/installation/login')->assertOk()->json('token');

    getJson('/api/v1/me', asBearer($token, true, $this->company->id))->assertOk();

    $this->travel(config('installer.wizard_token_ttl') + 1)->minutes();
    app('auth')->forgetGuards();

    getJson('/api/v1/me', asBearer($token, true, $this->company->id))->assertUnauthorized();
});

test('a configured administrator can skip the seed company and complete setup', function () {
    $this->admin->update(['name' => 'Test administrator', 'email' => 'test-admin@example.test', 'password' => 'test-admin-long-password']);

    postJson('/installation/session-login', ['skip_company' => true, 'language' => 'es'], asBearer($this->wizardToken, true, $this->company->id))
        ->assertOk()->assertJson(['success' => true]);

    expect(\App\Domains\Accounts\Models\Company::count())->toBe(0)
        ->and($this->admin->fresh()->companies()->count())->toBe(0)
        ->and($this->admin->fresh()->isSuperAdmin())->toBeTrue()
        ->and($this->admin->fresh()->getAllSettings()->get('language'))->toBe('es')
        ->and(Setting::getSetting('profile_complete'))->toBe('COMPLETED')
        ->and(PersonalAccessToken::query()->where('name', InstallWizardAuth::TOKEN_NAME)->exists())->toBeFalse();

    $this->assertAuthenticatedAs($this->admin->fresh(), 'web');
    getJson('/api/v1/super-admin/companies')->assertOk()->assertJsonCount(0, 'data');
    getJson('/api/v1/bootstrap?admin_mode=1')->assertOk()
        ->assertJsonPath('admin_mode', true)
        ->assertJsonCount(0, 'companies');
    postJson('/api/v1/super-admin/companies', [
        'name' => 'Created after installation',
        'owner_id' => $this->admin->id,
        'currency' => (int) \App\Domains\Money\Models\Currency::where('code', 'USD')->value('id'),
        'address' => ['country_id' => (int) \DB::table('countries')->where('code', 'US')->value('id')],
    ])->assertCreated();
    expect(\App\Domains\Accounts\Models\Company::count())->toBe(1);
});

test('skip company cannot remove an already configured tenant', function () {
    $this->admin->update(['name' => 'Test administrator', 'email' => 'test-admin@example.test', 'password' => 'test-admin-long-password']);
    $this->company->update(['name' => 'A real company']);

    postJson('/installation/session-login', ['skip_company' => true], asBearer($this->wizardToken, true, $this->company->id))
        ->assertUnprocessable();

    expect($this->company->fresh()->name)->toBe('A real company')
        ->and(Setting::getSetting('profile_complete'))->not->toBe('COMPLETED');
});

test('a normal bearer token cannot skip installation company', function () {
    $this->admin->update(['name' => 'Test administrator', 'email' => 'test-admin@example.test', 'password' => 'test-admin-long-password']);
    $token = $this->admin->createToken('laptop')->plainTextToken;

    postJson('/installation/session-login', ['skip_company' => true], asBearer($token, true, $this->company->id))
        ->assertForbidden();

    expect($this->company->fresh())->not->toBeNull();
});

test('the seeded administrator must choose credentials before skipping the company', function () {
    postJson('/installation/session-login', ['skip_company' => true], asBearer($this->wizardToken, true, $this->company->id))
        ->assertUnprocessable();

    expect($this->company->fresh())->not->toBeNull()
        ->and(Setting::getSetting('profile_complete'))->not->toBe('COMPLETED');
});

test('normal session login preserves the seed company for the ordinary wizard flow', function () {
    postJson('/installation/session-login', [], asBearer($this->wizardToken, true, $this->company->id))
        ->assertOk()->assertJson(['success' => true]);

    expect($this->company->fresh())->not->toBeNull()
        ->and(Setting::getSetting('profile_complete'))->not->toBe('COMPLETED');
});
