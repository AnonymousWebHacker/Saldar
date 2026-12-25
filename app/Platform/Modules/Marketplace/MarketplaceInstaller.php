<?php

namespace App\Platform\Modules\Marketplace;

use App\Platform\Modules\Events\ModuleEnabledEvent;
use App\Platform\Modules\Events\ModuleInstalledEvent;
use App\Platform\Modules\Models\Module as InstalledModule;
use App\Platform\Modules\Runtime\ModuleBundle;
use App\Platform\Modules\Runtime\ModuleCompatibility;
use App\Platform\Modules\Runtime\ModuleRuntimeAutoloader;
use App\Platform\Modules\Runtime\OpcacheReset;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use InvoiceShelf\Modules\Manifest\ModuleManifest;
use InvoiceShelf\Modules\Manifest\PackageValidator;
use Nwidart\Modules\Facades\Module;
use RuntimeException;
use Throwable;
use ZipArchive;

class MarketplaceInstaller
{
    public function __construct(
        private MarketplaceClient $client,
        private MarketplaceOperationLease $operations,
        private YapeGitHubRelease $github,
        private SaldarMarketplace $saldar,
        private MarketplaceReleaseVerifier $verifier,
        private SaldarMarketplaceTransport $saldarTransport,
    ) {}

    /**
     * @return array{success: bool, operation_id?: int, error?: string}
     */
    public function install(string $slug, string $version, string $channel): array
    {
        $operation = $this->operations->acquire($slug, $version, $channel);
        if ($operation === null) {
            return ['success' => false, 'error' => 'Another marketplace installation is in progress.'];
        }

        $workspace = null;

        try {
            $saldarModule = $this->saldar->contains($slug);
            $saldarRelease = $saldarModule ? $this->saldar->release($slug, $channel) : null;
            $githubUpdate = $slug === YapeGitHubRelease::SLUG && $saldarRelease === null;
            $manifest = null;
            if ($githubUpdate) {
                $moduleName = YapeGitHubRelease::MODULE;
            } else {
                $release = $saldarModule
                    ? ($saldarRelease ?? throw new RuntimeException('No verified Saldar release is available.'))
                    : $this->release($slug, $version, $channel);
                $artifact = $release['artifact'];
                $manifest = $release['manifest'];
                $moduleName = $this->moduleName($manifest);
                $this->assertManifestIdentity($manifest, $slug, $version, $moduleName);
                $this->assertCompatible($manifest, $channel);
            }

            $installed = InstalledModule::query()->where('name', $moduleName)->first();
            if ($githubUpdate && (! $installed?->installed || ! File::isDirectory(base_path("Modules/{$moduleName}")))) {
                throw new RuntimeException('GitHub updates require an existing module installation.');
            }
            if ($githubUpdate) {
                $artifact = $this->github->latest(fresh: true);
                if (($artifact['version'] ?? null) !== $version) {
                    throw new RuntimeException('This GitHub release is unavailable. Reload the module details.');
                }
            }
            if ($installed !== null && $installed->installed && version_compare($version, $installed->version, '<=')) {
                throw new RuntimeException('Downgrades and reinstalling the same release are not permitted.');
            }

            $workspace = $this->workspace((string) $operation->id);
            $zipPath = $workspace.'/artifact.zip';
            if ($githubUpdate) {
                $this->github->download($artifact, $zipPath);
            } elseif ($saldarModule) {
                $this->saldarTransport->download($artifact['download_url'], $zipPath, $artifact['bytes'], (array) config('saldar_marketplace.artifact_hosts'), 30);
            } else {
                $this->downloadArtifact($artifact, $zipPath);
            }
            $this->validateArtifact($zipPath, $artifact);

            $extracted = $workspace.'/extracted';
            $this->extractAndValidate($zipPath, $extracted, $slug, $version, $moduleName, $manifest);
            $this->assertSafeMigrations($extracted.'/'.$moduleName);
            $this->assertBundleFits($extracted.'/'.$moduleName);

            $previous = $installed?->only(['version', 'installed', 'enabled', 'state', 'last_error', 'last_failed_at']);
            $backup = $this->swap($extracted.'/'.$moduleName, $moduleName, (string) $operation->id);

            try {
                ModuleRuntimeAutoloader::refresh($moduleName);
                ModuleRuntimeAutoloader::register($moduleName);
                $migrationPath = base_path("Modules/{$moduleName}/database/migrations");
                if (File::isDirectory($migrationPath)) {
                    $exitCode = Artisan::call('migrate', [
                        '--path' => $migrationPath,
                        '--realpath' => true,
                        '--force' => true,
                    ]);
                    if ($exitCode !== 0) {
                        throw new RuntimeException('Module migrations failed: '.trim(Artisan::output()));
                    }
                }

                $record = InstalledModule::query()->updateOrCreate(
                    ['name' => $moduleName],
                    [
                        'slug' => $slug,
                        'version' => $version,
                        'installed' => true,
                        'enabled' => $githubUpdate ? $installed->enabled : true,
                        'state' => 'installed',
                        'last_error' => null,
                        'last_failed_at' => null,
                    ],
                );

                // The registry row is written first on purpose: the activator
                // reads it, so by the time the repository is registered the
                // module counts as enabled and its providers are registered and
                // booted. A ModuleEnabledEvent listener therefore sees whatever
                // the module declared to the SDK registry.
                if (! $githubUpdate) {
                    Module::register();
                    Module::find($moduleName)?->enable();
                }
                Artisan::call('optimize:clear');
                Artisan::call('queue:restart');
                OpcacheReset::afterCodeChange();
                ModuleInstalledEvent::dispatch($record);
                if (! $githubUpdate) {
                    ModuleEnabledEvent::dispatch($record);
                }
                $this->operations->finish($operation, 'completed');
                $this->clean($workspace, $backup);

                return ['success' => true, 'operation_id' => $operation->id];
            } catch (Throwable $exception) {
                $this->restore($moduleName, $backup);
                ModuleRuntimeAutoloader::refresh($moduleName);
                OpcacheReset::afterCodeChange();
                $this->restoreDatabaseState($moduleName, $previous, $slug, $exception);
                throw $exception;
            }
        } catch (Throwable $exception) {
            report($exception);
            if (is_string($workspace) && File::isDirectory($workspace)) {
                File::deleteDirectory($workspace);
            }
            $this->operations->finish($operation, 'failed', $exception->getMessage());

            return ['success' => false, 'operation_id' => $operation->id, 'error' => $exception->getMessage()];
        }
    }

    /** @return array{manifest: array<string, mixed>, artifact: array<string, mixed>} */
    private function release(string $slug, string $version, string $channel): array
    {
        $response = $this->client->release($slug, $version, $channel);
        if (! $response->successful()) {
            throw new RuntimeException('Marketplace release request failed.');
        }

        return $this->verifier->verify($response->json(), (array) config('invoiceshelf.marketplace.public_keys'));
    }

    private function assertCompatible(array $manifest, string $channel): void
    {
        if (($manifest['channel'] ?? null) !== $channel) {
            throw new RuntimeException('Release channel does not match the requested channel.');
        }

        $problems = ModuleCompatibility::problems($manifest['compatibility'] ?? []);
        if ($problems !== []) {
            throw new RuntimeException($problems[0]);
        }
    }

    private function downloadArtifact(array $artifact, string $path): void
    {
        $url = $artifact['download_url'] ?? null;
        if (! is_string($url)) {
            throw new RuntimeException('Marketplace returned an unsafe artifact URL.');
        }
        if (! is_int($artifact['bytes'] ?? null) || $artifact['bytes'] > config('invoiceshelf.marketplace.max_zip_compressed_bytes')) {
            throw new RuntimeException('Module artifact exceeds the configured download limit.');
        }

        $response = $this->client->artifact($url, $path);
        if (! $response->successful()) {
            throw new RuntimeException('Module artifact download failed.');
        }
    }

    private function validateArtifact(string $path, array $artifact): void
    {
        $expectedHash = $artifact['sha256'] ?? null;
        $expectedBytes = $artifact['bytes'] ?? null;
        if (! is_string($expectedHash) || preg_match('/^[a-f0-9]{64}$/', $expectedHash) !== 1
            || ! is_int($expectedBytes) || $expectedBytes < 1
            || hash_file('sha256', $path) !== $expectedHash || filesize($path) !== $expectedBytes) {
            throw new RuntimeException('Module artifact integrity validation failed.');
        }
    }

    private function assertManifestIdentity(array $manifest, string $slug, string $version, string $moduleName): void
    {
        if (($manifest['slug'] ?? null) !== $slug || ($manifest['module_name'] ?? null) !== $moduleName || ($manifest['version'] ?? null) !== $version) {
            throw new RuntimeException('Release manifest does not match the requested module release.');
        }
    }

    private function satisfiesConstraint(string $version, string $constraint): bool
    {
        return ModuleCompatibility::satisfies($version, $constraint);
    }

    private function extractAndValidate(string $zipPath, string $destination, string $slug, string $version, string $moduleName, ?array $manifest): void
    {
        $zip = new ZipArchive;
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('Module artifact is not a valid ZIP archive.');
        }

        try {
            $limits = config('invoiceshelf.marketplace');
            if ($zip->numFiles > $limits['max_zip_entries']) {
                throw new RuntimeException('Module archive contains too many files.');
            }

            $entries = [];
            $root = null;
            $compressed = 0;
            $uncompressed = 0;
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $stat = $zip->statIndex($index);
                $name = is_array($stat) ? ($stat['name'] ?? null) : null;
                if (! is_string($name) || ! $this->safeZipPath($name)) {
                    throw new RuntimeException('Module archive contains an unsafe path.');
                }
                $normal = rtrim($name, '/');
                if ($normal !== '' && isset($entries[$normal])) {
                    throw new RuntimeException('Module archive contains duplicate paths.');
                }
                $entries[$normal] = $name;
                $parts = explode('/', $normal);
                $root ??= $parts[0] ?? null;
                if (($parts[0] ?? null) !== $root || $this->zipEntryIsSymlink($zip, $index)) {
                    throw new RuntimeException('Module archive has an invalid root or symbolic link.');
                }
                $compressed += (int) ($stat['comp_size'] ?? 0);
                $uncompressed += (int) ($stat['size'] ?? 0);
            }

            if ($root !== $moduleName || $compressed > $limits['max_zip_compressed_bytes'] || $uncompressed > $limits['max_zip_uncompressed_bytes']
                || ($compressed > 0 && $uncompressed / $compressed > $limits['max_zip_compression_ratio'])) {
                throw new RuntimeException('Module archive exceeds limits or has an unexpected root directory.');
            }

            foreach ($entries as $normal => $name) {
                if ($name === '') {
                    continue;
                }
                $target = $destination.'/'.$normal;
                if (str_ends_with($name, '/')) {
                    File::makeDirectory($target, 0755, true, true);

                    continue;
                }
                File::ensureDirectoryExists(dirname($target));
                $stream = $zip->getStream($name);
                if ($stream === false) {
                    throw new RuntimeException('Module archive entry cannot be read.');
                }
                file_put_contents($target, stream_get_contents($stream));
                fclose($stream);
            }
        } finally {
            $zip->close();
        }

        $moduleJson = $destination.'/'.$moduleName.'/module.json';
        $metadata = json_decode((string) File::get($moduleJson), true);
        if (! is_array($metadata) || ! in_array($metadata['schema_version'] ?? null, [1, 2], true) || ($metadata['name'] ?? null) !== $moduleName || ! is_array($metadata['providers'] ?? null)) {
            throw new RuntimeException('Module archive contains invalid metadata.');
        }

        if (($metadata['slug'] ?? null) !== $slug || ($metadata['version'] ?? null) !== $version
            || ($manifest !== null && ($metadata['compatibility'] ?? null) !== ($manifest['compatibility'] ?? null))) {
            throw new RuntimeException('Module package metadata does not match the requested release.');
        }

        $this->assertModuleManifest($metadata, $moduleName, $slug);
        if ($manifest === null) {
            $problems = ModuleCompatibility::problems($metadata['compatibility']);
            if ($problems !== []) {
                throw new RuntimeException($problems[0]);
            }
        }
        if (($metadata['schema_version'] ?? null) === 2) {
            $this->assertSchemaV2WithSdk($destination.'/'.$moduleName);
        }

        foreach ($metadata['providers'] as $provider) {
            if (! is_string($provider) || ! str_starts_with($provider, "Modules\\{$moduleName}\\")
                || preg_match('/^Modules\\\\[A-Za-z][A-Za-z0-9]*(?:\\\\[A-Za-z][A-Za-z0-9]*)*$/', $provider) !== 1
                || ! File::isFile($destination.'/'.$moduleName.'/app/'.str_replace('\\', '/', substr($provider, strlen("Modules\\{$moduleName}\\"))).'.php')) {
                throw new RuntimeException('Module has an invalid service provider declaration.');
            }
        }

        $this->assertDependencyPolicy($destination.'/'.$moduleName, $metadata);
        $this->assertAssetPolicy($destination.'/'.$moduleName, $metadata);
    }

    private function assertDependencyPolicy(string $modulePath, array $metadata): void
    {
        $bundled = ($metadata['dependency_policy'] ?? null) === ModuleManifest::POLICY_BUNDLED && ($metadata['schema_version'] ?? null) === 2;
        if ((($metadata['dependency_policy'] ?? null) !== ModuleManifest::POLICY_HOST_PROVIDED && ! $bundled) || ! is_array($metadata['module_dependencies'] ?? null)) {
            throw new RuntimeException('Module dependency policy is invalid.');
        }
        foreach ($metadata['module_dependencies'] as $dependencySlug => $constraint) {
            $dependency = is_string($dependencySlug)
                ? InstalledModule::query()->where('slug', $dependencySlug)->where('enabled', true)->first()
                : null;
            if (! is_string($constraint) || $dependency === null || ! $this->satisfiesConstraint($dependency->version, $constraint)) {
                throw new RuntimeException('A required module dependency is not enabled.');
            }
        }

        $composer = $modulePath.'/composer.json';
        if (! File::exists($composer)) {
            throw new RuntimeException('Module archive does not contain composer.json.');
        }
        $data = json_decode((string) File::get($composer), true);
        if (! is_array($data) || array_is_list($data)
            || ($data['name'] ?? null) !== "invoiceshelf/module-{$metadata['slug']}"
            || ($data['license'] ?? null) !== 'AGPL-3.0-only'
            || ! is_array($data['require'] ?? null) || array_is_list($data['require'])) {
            throw new RuntimeException('Module composer manifest is invalid.');
        }
        foreach ($data['require'] as $package => $constraint) {
            // The SDK validator has already matched a bundled module's
            // third-party requirements against its bundle.json.
            if ($bundled && is_string($package) && is_string($constraint) && $constraint !== '' && PackageValidator::isThirdParty($package)) {
                continue;
            }
            if (! is_string($package) || ! is_string($constraint)
                || ($package !== 'php' && $package !== 'invoiceshelf/modules' && ! str_starts_with($package, 'ext-'))
                || (in_array($package, ['php', 'invoiceshelf/modules'], true) && ! $this->verifier->isSemverConstraint($constraint))
                || (str_starts_with($package, 'ext-') && $constraint !== '*' && ! $this->verifier->isSemverConstraint($constraint))) {
                throw new RuntimeException('Module packages may only depend on host-provided dependencies.');
            }
        }
    }

    private function assertModuleManifest(array $metadata, string $moduleName, string $slug): void
    {
        $expected = ['name', 'alias', 'description', 'keywords', 'priority', 'providers', 'aliases', 'files', 'requires', 'schema_version', 'slug', 'version', 'license', 'compatibility', 'module_dependencies', 'migration_policy', 'dependency_policy', 'assets'];
        if (($metadata['schema_version'] ?? null) === 2) {
            $expected[] = 'uninstall';
        }

        if (array_diff(array_keys($metadata), $expected) !== [] || array_diff($expected, array_keys($metadata)) !== []
            || ! is_string($metadata['alias'] ?? null) || preg_match('/^[a-z][a-z0-9_]*$/', $metadata['alias']) !== 1
            || ! is_string($metadata['description'] ?? null) || ! is_int($metadata['priority'] ?? null) || $metadata['priority'] < 0
            || ($metadata['license'] ?? null) !== 'AGPL-3.0-only'
            || ! is_array($metadata['keywords'] ?? null) || ! array_is_list($metadata['keywords'])
            || ! is_array($metadata['providers'] ?? null) || ! array_is_list($metadata['providers']) || $metadata['providers'] === []
            || ! is_array($metadata['aliases'] ?? null) || (! empty($metadata['aliases']) && array_is_list($metadata['aliases']))
            || ! is_array($metadata['requires'] ?? null) || (! empty($metadata['requires']) && array_is_list($metadata['requires']))
            || ! is_array($metadata['files'] ?? null) || ! array_is_list($metadata['files'])
            || ! is_array($metadata['assets'] ?? null) || ! array_is_list($metadata['assets'])
            || ! in_array($metadata['schema_version'] ?? null, [1, 2], true)
            || ($metadata['migration_policy'] ?? null) !== (($metadata['schema_version'] ?? null) === 2 ? 'reversible' : 'forward-only')
            || ! in_array($metadata['dependency_policy'] ?? null, [ModuleManifest::POLICY_HOST_PROVIDED, ModuleManifest::POLICY_BUNDLED], true)
            || (($metadata['dependency_policy'] ?? null) === ModuleManifest::POLICY_BUNDLED && ($metadata['schema_version'] ?? null) !== 2)) {
            throw new RuntimeException('Module package manifest has an invalid schema.');
        }

        if (($metadata['schema_version'] ?? null) === 2) {
            $uninstall = $metadata['uninstall'] ?? null;
            $cleanup = is_array($uninstall) ? ($uninstall['data_cleanup'] ?? null) : null;
            if (! is_array($uninstall) || array_keys($uninstall) !== ['data_cleanup'] || ! is_string($cleanup)
                || preg_match('/^Modules\\\\'.preg_quote($moduleName, '/').'\\\\[A-Za-z][A-Za-z0-9]*(?:\\\\[A-Za-z][A-Za-z0-9]*)*$/', $cleanup) !== 1) {
                throw new RuntimeException('Module uninstall metadata has an invalid schema.');
            }
        }

        foreach ($metadata['keywords'] as $keyword) {
            if (! is_string($keyword)) {
                throw new RuntimeException('Module package keywords must be strings.');
            }
        }
        if (count($metadata['providers']) !== count(array_unique($metadata['providers']))) {
            throw new RuntimeException('Module package providers must not be duplicated.');
        }
        foreach ($metadata['files'] as $file) {
            if (! is_string($file) || preg_match('#^[A-Za-z0-9][A-Za-z0-9._/-]*$#', $file) !== 1
                || str_contains($file, '..') || str_contains($file, '//')) {
                throw new RuntimeException('Module loader files must be local paths.');
            }
        }
        foreach ($metadata['module_dependencies'] as $dependencySlug => $constraint) {
            if (! is_string($dependencySlug) || $dependencySlug === $slug
                || preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $dependencySlug) !== 1
                || ! is_string($constraint) || ! $this->verifier->isSemverConstraint($constraint)) {
                throw new RuntimeException('Module dependency declaration is invalid.');
            }
        }
        if (count($metadata['assets']) !== count(array_unique($metadata['assets']))) {
            throw new RuntimeException('Module package assets must not be duplicated.');
        }
    }

    private function assertSafeMigrations(string $modulePath): void
    {
        $metadata = json_decode((string) File::get($modulePath.'/module.json'), true);
        if (($metadata['schema_version'] ?? null) === 2 && ($metadata['migration_policy'] ?? null) === 'reversible') {
            return;
        }

        if (($metadata['schema_version'] ?? null) !== 1 || ($metadata['migration_policy'] ?? null) !== 'forward-only') {
            throw new RuntimeException('Module migrations must declare the forward-only policy.');
        }
        foreach (File::glob($modulePath.'/database/migrations/*.php') as $migration) {
            $source = (string) File::get($migration);
            if (preg_match('/\b(drop|rename|truncate|delete|update)\w*\s*\(/i', $source) === 1) {
                throw new RuntimeException('Module migrations must be forward-only additive migrations.');
            }
        }
    }

    /** A bundled module whose packages, classes or functions clash with this host or another module is refused before it is swapped in. */
    private function assertBundleFits(string $modulePath): void
    {
        $problems = ModuleBundle::problemsFor($modulePath);
        if ($problems !== []) {
            throw new RuntimeException('Module bundle does not fit this InvoiceShelf: '.implode(' ', $problems));
        }
    }

    private function assertSchemaV2WithSdk(string $modulePath): void
    {
        $validator = 'InvoiceShelf\\Modules\\Manifest\\ManifestValidator';
        if (! class_exists($validator) || ! method_exists($validator, 'package')) {
            throw new RuntimeException('Schema-v2 modules require invoiceshelf/modules ^3.2.');
        }

        try {
            $validator::package($modulePath);
        } catch (Throwable $exception) {
            throw new RuntimeException('Module schema-v2 validation failed: '.$exception->getMessage(), previous: $exception);
        }
    }

    private function safeZipPath(string $name): bool
    {
        $path = str_ends_with($name, '/') ? substr($name, 0, -1) : $name;

        return $path !== '' && ! str_contains($name, "\0") && ! str_starts_with($name, '/') && ! preg_match('/^[A-Za-z]:/', $name)
            && ! str_contains($name, '\\') && ! array_intersect(['.', '..', ''], explode('/', $path)) && ! str_contains($name, '//');
    }

    private function zipEntryIsSymlink(ZipArchive $zip, int $index): bool
    {
        $result = $zip->getExternalAttributesIndex($index, $opsys, $attributes);

        return $result && (($attributes >> 16) & 0170000) === 0120000;
    }

    private function assertAssetPolicy(string $modulePath, array $metadata): void
    {
        foreach (($metadata['assets'] ?? []) as $asset) {
            if (! is_string($asset) || preg_match('#^dist/[A-Za-z0-9][A-Za-z0-9._/-]*\.(?:js|css)$#', $asset) !== 1
                || str_contains($asset, '..') || str_contains($asset, '//') || ! File::isFile($modulePath.'/'.$asset)) {
                throw new RuntimeException('Module assets must be local, path-contained files.');
            }
        }
    }

    private function moduleName(array $manifest): string
    {
        $name = $manifest['module_name'] ?? null;
        if (! is_string($name) || preg_match('/^[A-Z][A-Za-z0-9]*$/', $name) !== 1) {
            throw new RuntimeException('Release manifest has an invalid module name.');
        }

        return $name;
    }

    private function workspace(string $id): string
    {
        $path = base_path("Modules/.staging/{$id}");
        File::ensureDirectoryExists($path);

        return $path;
    }

    private function swap(string $source, string $name, string $operation): ?string
    {
        $target = base_path("Modules/{$name}");
        $backup = base_path("Modules/.backups/{$name}-{$operation}");
        File::ensureDirectoryExists(dirname($backup));
        if (File::exists($target) && ! rename($target, $backup)) {
            throw new RuntimeException('Could not back up the installed module.');
        }
        if (! rename($source, $target)) {
            if (File::exists($backup)) {
                rename($backup, $target);
            }
            throw new RuntimeException('Could not activate the staged module.');
        }

        return File::exists($backup) ? $backup : null;
    }

    private function restore(string $name, ?string $backup): void
    {
        $target = base_path("Modules/{$name}");
        if ($backup !== null && File::exists($backup)) {
            File::deleteDirectory($target);
            rename($backup, $target);

            return;
        }

        File::deleteDirectory($target);
    }

    private function restoreDatabaseState(string $name, ?array $previous, string $slug, Throwable $exception): void
    {
        if ($previous === null) {
            InstalledModule::query()->updateOrCreate(['name' => $name], [
                'slug' => $slug, 'version' => '0.0.0', 'installed' => false, 'enabled' => false, 'state' => 'failed',
                'last_error' => Str::limit($exception->getMessage(), 65000), 'last_failed_at' => now(),
            ]);

            return;
        }
        InstalledModule::query()->where('name', $name)->update([
            ...$previous,
            'state' => 'failed', 'last_error' => Str::limit($exception->getMessage(), 65000), 'last_failed_at' => now(),
        ]);
    }

    private function clean(string $workspace, ?string $backup): void
    {
        File::deleteDirectory($workspace);
        if ($backup !== null) {
            File::deleteDirectory($backup);
        }
        foreach (File::directories(base_path('Modules/.staging')) as $directory) {
            if (filemtime($directory) < now()->subDay()->getTimestamp()) {
                File::deleteDirectory($directory);
            }
        }
    }
}
