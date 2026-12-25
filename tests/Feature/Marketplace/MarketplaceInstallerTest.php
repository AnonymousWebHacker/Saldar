<?php

use App\Domains\Accounts\Models\User;
use App\Platform\Modules\Marketplace\CanonicalJson;
use App\Platform\Modules\Marketplace\MarketplaceInstaller;
use App\Platform\Modules\Marketplace\MarketplaceUninstaller;
use App\Platform\Modules\Models\Module;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Sample\InstallProbe\Widget;
use Sample\UpgradeProbe\Changed;
use Sample\UpgradeProbe\Warmup;
use Tests\Support\ModuleBundleFixture;

afterEach(function () {
    File::deleteDirectory(base_path('Modules/SecureProbe'));
    File::deleteDirectory(base_path('Modules/.staging'));
    File::deleteDirectory(base_path('Modules/.backups'));
});

it('installs an exact signed marketplace archive', function () {
    [$archive, $manifest, $keypair] = marketplaceRelease();
    fakeMarketplaceRelease($archive, $manifest, $keypair);

    $result = app(MarketplaceInstaller::class)->install('secure-probe', '1.0.0', 'stable');

    expect($result['success'])->toBeTrue()
        ->and(base_path('Modules/SecureProbe/module.json'))->toBeFile()
        ->and(Module::query()->where('name', 'SecureProbe')->value('version'))->toBe('1.0.0');
});

it('lists the Saldar modules before installation even when the official catalog is offline', function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);
    Sanctum::actingAs(User::findOrFail(1), ['*']);
    config()->set([
        'invoiceshelf.base_url' => 'https://marketplace.test',
        'saldar_marketplace.registry_url' => null,
    ]);
    Http::fake(['https://marketplace.test/*' => Http::failedConnection()]);

    $response = $this->getJson('/api/v1/modules')->assertOk()->assertJsonCount(4, 'data');

    expect(array_column($response->json('data'), 'slug'))->toBe([
        'sunat-manager', 'payment-gateway-manager', 'sms-manager', 'invoice-designs',
    ]);
    foreach ($response->json('data') as $module) {
        expect($module['installed'])->toBeFalse()
            ->and($module['install_available'])->toBeFalse()
            ->and($module['latest_module_version'])->toBeNull();
    }
    foreach (['sunat-manager' => 3, 'payment-gateway-manager' => 2, 'sms-manager' => 2, 'invoice-designs' => 3] as $slug => $screenshots) {
        $details = $this->getJson("/api/v1/modules/{$slug}")->assertOk()
            ->assertJsonPath('data.install_available', false)
            ->assertJsonCount($screenshots, 'data.screenshots');
        expect($details->json('data.long_description'))->not->toBeEmpty()
            ->and($details->json('data.highlights'))->not->toBeEmpty()
            ->and($details->json('data.faq'))->not->toBeEmpty()
            ->and($details->json('data.screenshots.0.url'))->toStartWith('data:image/png;base64,');
    }
    $this->postJson('/api/v1/modules/install', ['slug' => 'sms-manager', 'version' => '0.2.1'])
        ->assertUnprocessable()->assertJsonPath('success', false);
    expect(Module::where('installed', true)->count())->toBe(0);
});

it('only offers and installs a signed Saldar release from a pinned download host', function (string $case, bool $available) {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);
    Sanctum::actingAs(User::findOrFail(1), ['*']);
    [$archive, $manifest, $keypair] = marketplaceRelease();
    $artifact = [...$manifest['artifact'], 'download_url' => 'https://8.8.8.8/secure-probe.zip', 'expires_at' => now()->addMinute()->toIso8601String()];
    $signature = base64_encode(sodium_crypto_sign_detached(CanonicalJson::encode($manifest), sodium_crypto_sign_secretkey($keypair)));
    $registry = tempnam(sys_get_temp_dir(), 'saldar-catalog-');
    config()->set([
        'saldar_marketplace.modules.secure-probe' => ['module_name' => 'SecureProbe', 'name' => 'Signed fixture'],
        'saldar_marketplace.releases_file' => $registry,
        'saldar_marketplace.public_keys' => ['test-key' => base64_encode(sodium_crypto_sign_publickey($keypair))],
        'saldar_marketplace.artifact_hosts' => ['8.8.8.8'],
        'app.version' => $case === 'incompatible' ? '2.0.0' : '3.1.0',
    ]);
    if ($case === 'untrusted-host') {
        $artifact['download_url'] = 'https://elsewhere.test/secure-probe.zip';
    }
    if ($case === 'modified-manifest') {
        $manifest['source_commit'] = str_repeat('b', 40);
    }
    $registryJson = json_encode(['secure-probe' => ['stable' => [
        'success' => true, 'manifest' => $manifest, 'signature' => $signature,
        'key_id' => 'test-key', 'release_state' => 'published', 'artifact' => $artifact,
    ]]], JSON_THROW_ON_ERROR);
    file_put_contents($registry, $registryJson);
    $fake = ['https://8.8.8.8/*' => Http::response($archive)];
    if (in_array($case, ['remote', 'unsafe-redirect'], true)) {
        config()->set([
            'saldar_marketplace.releases_file' => null,
            'saldar_marketplace.registry_url' => 'https://1.1.1.1/registry.json',
            'saldar_marketplace.registry_hosts' => ['1.1.1.1'],
            'saldar_marketplace.artifact_hosts' => ['8.8.8.8', '8.8.4.4', '127.0.0.1'],
        ]);
        $fake = [
            'https://1.1.1.1/*' => Http::response($registryJson),
            'https://8.8.8.8/*' => Http::response('', 302, [
                'Location' => $case === 'remote' ? 'https://8.8.4.4/asset.zip' : 'https://127.0.0.1/asset.zip',
            ]),
            'https://8.8.4.4/*' => Http::response($archive),
        ];
    }
    Http::fake($fake);
    Http::preventStrayRequests();

    try {
        $this->getJson('/api/v1/modules/secure-probe')->assertOk()
            ->assertJsonPath('data.install_available', $available || $case === 'unsafe-redirect');
        $result = $this->postJson('/api/v1/modules/install', ['slug' => 'secure-probe', 'version' => '1.0.0']);
        if ($available) {
            $result->assertOk()->assertJsonPath('success', true);
            expect(Module::query()->where('name', 'SecureProbe')->value('version'))->toBe('1.0.0');
            Http::assertSentCount($case === 'remote' ? 3 : 1);
        } else {
            $result->assertUnprocessable()->assertJsonPath('success', false);
            if ($case === 'unsafe-redirect') {
                Http::assertSentCount(2);
                Http::assertNotSent(fn ($request) => str_starts_with($request->url(), 'https://127.0.0.1/'));
            } else {
                Http::assertNothingSent();
            }
        }
    } finally {
        unlink($registry);
    }
})->with([
    'signed and compatible' => ['valid', true],
    'incompatible' => ['incompatible', false],
    'pinned host required' => ['untrusted-host', false],
    'signature required' => ['modified-manifest', false],
    'remote registry is cached and public redirects work' => ['remote', true],
    'private redirect rejected before requesting it' => ['unsafe-redirect', false],
]);

it('uninstalls a signed module and refreshes the runtime', function () {
    [$archive, $manifest, $keypair] = marketplaceRelease();
    fakeMarketplaceRelease($archive, $manifest, $keypair);

    expect(app(MarketplaceInstaller::class)->install('secure-probe', '1.0.0', 'stable')['success'])->toBeTrue();

    $result = app(MarketplaceUninstaller::class)->uninstall('SecureProbe', false);

    expect($result['success'])->toBeTrue()
        ->and(base_path('Modules/SecureProbe'))->not->toBeDirectory()
        ->and(Module::query()->where('name', 'SecureProbe')->value('installed'))->toBeFalse();
});

it('reinstalls the same version after a code-only uninstall record', function () {
    Module::query()->create([
        'name' => 'SecureProbe',
        'slug' => 'secure-probe',
        'version' => '1.0.0',
        'installed' => false,
        'enabled' => false,
        'state' => 'uninstalled',
    ]);
    [$archive, $manifest, $keypair] = marketplaceRelease();
    fakeMarketplaceRelease($archive, $manifest, $keypair);

    $result = app(MarketplaceInstaller::class)->install('secure-probe', '1.0.0', 'stable');

    expect($result['success'])->toBeTrue()
        ->and(Module::query()->where('name', 'SecureProbe')->value('installed'))->toBeTrue()
        ->and(Module::query()->where('name', 'SecureProbe')->value('version'))->toBe('1.0.0');
});

it('rejects reinstalling the same version while it remains installed', function () {
    Module::query()->create([
        'name' => 'SecureProbe',
        'slug' => 'secure-probe',
        'version' => '1.0.0',
        'installed' => true,
        'enabled' => false,
        'state' => 'installed',
    ]);
    [$archive, $manifest, $keypair] = marketplaceRelease();
    fakeMarketplaceRelease($archive, $manifest, $keypair);

    $result = app(MarketplaceInstaller::class)->install('secure-probe', '1.0.0', 'stable');

    expect($result['success'])->toBeFalse()
        ->and($result['error'])->toContain('reinstalling the same release');
});

it('rejects a release signed by an unknown key before downloading an artifact', function () {
    [$archive, $manifest, $keypair] = marketplaceRelease();
    fakeMarketplaceRelease($archive, $manifest, $keypair);
    config()->set('invoiceshelf.marketplace.public_keys', ['other-key' => base64_encode(sodium_crypto_sign_publickey($keypair))]);

    $result = app(MarketplaceInstaller::class)->install('secure-probe', '1.0.0', 'stable');

    expect($result['success'])->toBeFalse()->and($result['error'])->toContain('unknown signing key');
    Http::assertNotSent(fn ($request) => str_starts_with($request->url(), 'https://8.8.8.8/'));
});

it('rejects envelope integrity metadata that differs from the signed manifest', function () {
    [$archive, $manifest, $keypair] = marketplaceRelease();
    fakeMarketplaceRelease($archive, $manifest, $keypair, ['bytes' => strlen($archive) + 1]);

    $result = app(MarketplaceInstaller::class)->install('secure-probe', '1.0.0', 'stable');

    expect($result['success'])->toBeFalse()->and($result['error'])->toContain('integrity fields');
});

it('rejects missing required PHP extensions before downloading an artifact', function () {
    [$archive, $manifest, $keypair] = marketplaceRelease(['compatibility' => [
        'invoiceshelf' => '^3.0.0', 'module_api' => '^1.0.0', 'php' => '^8.4.0', 'extensions' => ['ext-no-such-extension'],
    ]]);
    fakeMarketplaceRelease($archive, $manifest, $keypair);

    $result = app(MarketplaceInstaller::class)->install('secure-probe', '1.0.0', 'stable');

    expect($result['success'])->toBeFalse()->and($result['error'])->toContain('extension');
    Http::assertNotSent(fn ($request) => str_starts_with($request->url(), 'https://8.8.8.8/'));
});

it('rejects path traversal archives even with valid signed integrity metadata', function () {
    [$archive, $manifest, $keypair] = marketplaceRelease([], ['SecureProbe/../escape.php' => 'unsafe']);
    fakeMarketplaceRelease($archive, $manifest, $keypair);

    $result = app(MarketplaceInstaller::class)->install('secure-probe', '1.0.0', 'stable');

    expect($result['success'])->toBeFalse()->and($result['error'])->toContain('unsafe path')
        ->and(base_path('Modules/SecureProbe'))->not->toBeDirectory();
});

it('restores installation state when a module migration fails', function () {
    [$archive, $manifest, $keypair] = marketplaceRelease([], [
        'SecureProbe/database/migrations/2026_08_05_000000_fail_probe.php' => <<<'PHP'
<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        throw new RuntimeException('probe migration failed');
    }

    public function down(): void {}
};
PHP,
    ]);
    fakeMarketplaceRelease($archive, $manifest, $keypair);

    $result = app(MarketplaceInstaller::class)->install('secure-probe', '1.0.0', 'stable');

    expect($result['success'])->toBeFalse()
        ->and(base_path('Modules/SecureProbe'))->not->toBeDirectory()
        ->and(Module::query()->where('name', 'SecureProbe')->value('state'))->toBe('failed');
});

it('rejects package composer metadata that does not match the official module contract', function () {
    [$archive, $manifest, $keypair] = marketplaceRelease([], [], ['license' => 'MIT']);
    fakeMarketplaceRelease($archive, $manifest, $keypair);

    $result = app(MarketplaceInstaller::class)->install('secure-probe', '1.0.0', 'stable');

    expect($result['success'])->toBeFalse()
        ->and($result['error'])->toContain('composer manifest');
});

/** @return array{string, array<string, mixed>, string} */
function marketplaceRelease(array $changes = [], array $extraEntries = [], array $composerChanges = []): array
{
    config()->set('app.version', '3.0.0');
    config()->set('invoiceshelf.marketplace.module_api_version', '1.0.0');
    $zipPath = tempnam(sys_get_temp_dir(), 'marketplace-test-');
    $zip = new ZipArchive;
    $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $module = [
        'name' => 'SecureProbe', 'alias' => 'secure_probe', 'description' => 'Secure test module', 'keywords' => [], 'priority' => 0,
        'providers' => ['Modules\\SecureProbe\\Providers\\SecureProbeServiceProvider'], 'aliases' => [], 'files' => [], 'requires' => [],
        'schema_version' => 1, 'slug' => 'secure-probe', 'version' => '1.0.0', 'license' => 'AGPL-3.0-only',
        'compatibility' => ['invoiceshelf' => '^3.0.0', 'module_api' => '^1.0.0', 'php' => '^8.4.0', 'extensions' => []],
        'module_dependencies' => [], 'migration_policy' => 'forward-only', 'dependency_policy' => 'host-provided-only', 'assets' => ['dist/app.js'],
    ];
    $zip->addFromString('SecureProbe/module.json', json_encode($module, JSON_THROW_ON_ERROR));
    $zip->addFromString('SecureProbe/composer.json', json_encode([
        'name' => 'invoiceshelf/module-secure-probe',
        'license' => 'AGPL-3.0-only',
        'require' => ['php' => '^8.4', 'invoiceshelf/modules' => '^3.0'],
        ...$composerChanges,
    ], JSON_THROW_ON_ERROR));
    $zip->addFromString('SecureProbe/dist/app.js', 'export {}');
    $zip->addFromString('SecureProbe/app/Providers/SecureProbeServiceProvider.php', <<<'PHP'
<?php

namespace Modules\SecureProbe\Providers;

use Illuminate\Support\ServiceProvider;

class SecureProbeServiceProvider extends ServiceProvider {}
PHP);
    foreach ($extraEntries as $name => $contents) {
        $zip->addFromString($name, $contents);
    }
    $zip->close();
    $archive = (string) file_get_contents($zipPath);
    unlink($zipPath);

    $keypair = sodium_crypto_sign_keypair();
    $manifest = [
        'schema_version' => 1, 'slug' => 'secure-probe', 'module_name' => 'SecureProbe', 'version' => '1.0.0',
        'channel' => 'stable', 'publication' => 'published', 'compatibility' => $module['compatibility'],
        'artifact' => ['sha256' => hash('sha256', $archive), 'bytes' => strlen($archive)], 'key_id' => 'test-key',
        'source_commit' => str_repeat('a', 40), 'released_at' => '2026-08-05T12:00:00Z',
    ];
    foreach ($changes as $key => $value) {
        $manifest[$key] = $value;
    }

    return [$archive, $manifest, $keypair];
}

function fakeMarketplaceRelease(string $archive, array $manifest, string $keypair, array $artifactChanges = []): void
{
    config()->set('invoiceshelf.base_url', 'https://marketplace.test');
    config()->set('invoiceshelf.marketplace.public_keys', ['test-key' => base64_encode(sodium_crypto_sign_publickey($keypair))]);
    $artifact = [...$manifest['artifact'], 'download_url' => 'https://8.8.8.8/secure-probe.zip', 'expires_at' => now()->addMinute()->toIso8601String(), ...$artifactChanges];
    $envelope = [
        'success' => true, 'manifest' => $manifest,
        'signature' => base64_encode(sodium_crypto_sign_detached(CanonicalJson::encode($manifest), sodium_crypto_sign_secretkey($keypair))),
        'key_id' => 'test-key', 'release_state' => 'published', 'yanked_reason' => null, 'artifact' => $artifact,
    ];
    Http::fake([
        'https://marketplace.test/api/marketplace/v1/modules/secure-probe/releases/1.0.0/download' => Http::response($envelope),
        'https://8.8.8.8/*' => Http::response($archive),
    ]);
}

it('installs a bundled archive and loads its bundled classes', function () {
    [$archive, $manifest, $keypair] = bundledMarketplaceRelease(['sample/install-probe' => ['classes' => ['Sample\\InstallProbe\\Widget']]]);
    fakeBundledRelease($archive, $manifest, $keypair);

    $result = app(MarketplaceInstaller::class)->install('secure-probe', '1.0.0', 'stable');

    expect($result['success'])->toBeTrue()
        ->and(base_path('Modules/SecureProbe/bundle/bundle.json'))->toBeFile()
        ->and(Widget::VERSION)->toBe('1.0.0');
});

it('refuses a bundled archive that does not fit the installed host packages and leaves nothing behind', function () {
    [$archive, $manifest, $keypair] = bundledMarketplaceRelease(
        ['sample/install-probe' => []],
        ['laravel/framework' => ['sample/install-probe' => '^9.0']],
    );
    fakeBundledRelease($archive, $manifest, $keypair);

    $result = app(MarketplaceInstaller::class)->install('secure-probe', '1.0.0', 'stable');

    expect($result['success'])->toBeFalse()
        ->and($result['error'])->toContain('Module bundle does not fit this InvoiceShelf')
        ->and($result['error'])->toContain('needs laravel/framework ^9.0')
        ->and(base_path('Modules/SecureProbe'))->not->toBeDirectory();
});

it('refuses a bundled archive on a host that predates the bundled module API', function () {
    [$archive, $manifest, $keypair] = bundledMarketplaceRelease(['sample/install-probe' => []]);
    config()->set('invoiceshelf.marketplace.module_api_version', '1.3.0');
    fakeBundledRelease($archive, $manifest, $keypair);

    $result = app(MarketplaceInstaller::class)->install('secure-probe', '1.0.0', 'stable');

    expect($result['success'])->toBeFalse()
        ->and(base_path('Modules/SecureProbe'))->not->toBeDirectory();
});

it('still refuses third-party requirements from a host-provided-only module', function () {
    [$archive, $manifest, $keypair] = marketplaceRelease([], [], ['require' => ['php' => '^8.4', 'invoiceshelf/modules' => '^3.0', 'stripe/stripe-php' => '^17.0']]);
    fakeMarketplaceRelease($archive, $manifest, $keypair);

    $result = app(MarketplaceInstaller::class)->install('secure-probe', '1.0.0', 'stable');

    expect($result['success'])->toBeFalse()
        ->and($result['error'])->toContain('host-provided dependencies');
});

it('loads the new bundle after an upgrade in the same process', function () {
    [$archive, $manifest, $keypair] = bundledMarketplaceRelease(['sample/first' => ['version' => '1.0.0', 'classes' => ['Sample\\UpgradeProbe\\Warmup', 'Sample\\UpgradeProbe\\Changed']]]);
    fakeBundledRelease($archive, $manifest, $keypair);
    expect(app(MarketplaceInstaller::class)->install('secure-probe', '1.0.0', 'stable')['success'])->toBeTrue();
    class_exists(Warmup::class); // caches the 1.0.0 classmap

    [$archive, $manifest, $keypair] = bundledMarketplaceRelease(['sample/second' => ['version' => '1.1.0', 'classes' => ['Sample\\UpgradeProbe\\Changed']]], version: '1.1.0');
    fakeBundledRelease($archive, $manifest, $keypair, '1.1.0');
    $result = app(MarketplaceInstaller::class)->install('secure-probe', '1.1.0', 'stable');

    expect($result['success'])->toBeTrue()
        ->and(Changed::VERSION)->toBe('1.1.0');
});

/**
 * A signed release of a schema-2 SecureProbe that bundles the given packages.
 *
 * @return array{string, array<string, mixed>, string}
 */
function bundledMarketplaceRelease(array $packages, array $hostPackages = [], string $version = '1.0.0'): array
{
    config()->set('app.version', '3.0.0');
    config()->set('invoiceshelf.marketplace.module_api_version', '1.4.0');
    $source = sys_get_temp_dir().'/bundled-release-'.bin2hex(random_bytes(6)).'/SecureProbe';
    ModuleBundleFixture::write($source, $packages, $hostPackages, module: ['version' => $version]);
    $module = json_decode((string) file_get_contents($source.'/module.json'), true);

    $zipPath = tempnam(sys_get_temp_dir(), 'bundled-release-');
    $zip = new ZipArchive;
    $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    foreach (ModuleBundleFixture::archiveEntries($source) as $name => $contents) {
        $zip->addFromString($name, $contents);
    }
    $zip->close();
    $archive = (string) file_get_contents($zipPath);
    unlink($zipPath);
    File::deleteDirectory(dirname($source));

    $manifest = [
        'schema_version' => 1, 'slug' => 'secure-probe', 'module_name' => 'SecureProbe', 'version' => $version,
        'channel' => 'stable', 'publication' => 'published', 'compatibility' => $module['compatibility'],
        'artifact' => ['sha256' => hash('sha256', $archive), 'bytes' => strlen($archive)], 'key_id' => 'test-key',
        'source_commit' => str_repeat('a', 40), 'released_at' => '2026-10-24T12:00:00Z',
    ];

    return [$archive, $manifest, sodium_crypto_sign_keypair()];
}

function fakeBundledRelease(string $archive, array $manifest, string $keypair, string $version = '1.0.0'): void
{
    config()->set('invoiceshelf.base_url', 'https://marketplace.test');
    config()->set('invoiceshelf.marketplace.public_keys', ['test-key' => base64_encode(sodium_crypto_sign_publickey($keypair))]);
    $envelope = [
        'success' => true, 'manifest' => $manifest,
        'signature' => base64_encode(sodium_crypto_sign_detached(CanonicalJson::encode($manifest), sodium_crypto_sign_secretkey($keypair))),
        'key_id' => 'test-key', 'release_state' => 'published', 'yanked_reason' => null,
        'artifact' => [...$manifest['artifact'], 'download_url' => "https://8.8.8.8/secure-probe-{$version}.zip", 'expires_at' => now()->addMinute()->toIso8601String()],
    ];
    Http::fake([
        "https://marketplace.test/api/marketplace/v1/modules/secure-probe/releases/{$version}/download" => Http::response($envelope),
        "https://8.8.8.8/secure-probe-{$version}.zip" => Http::response($archive),
    ]);
}
