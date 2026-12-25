<?php

namespace App\Platform\Modules\Marketplace;

use App\Platform\Modules\Runtime\ModuleCompatibility;
use App\Platform\Operations\Managed\ManagedMode;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Throwable;

final class SaldarMarketplace
{
    public function __construct(
        private MarketplaceReleaseVerifier $verifier,
        private SaldarMarketplaceTransport $transport,
    ) {}

    private function entries(): array
    {
        return ManagedMode::enabled() ? [] : (array) config('saldar_marketplace.modules');
    }

    public function contains(string $slug): bool
    {
        return isset($this->entries()[$slug]);
    }

    public function catalog(): Collection
    {
        return collect($this->entries())->map(fn (array $entry, string $slug): array => $this->describe($slug));
    }

    public function describe(string $slug, bool $includeDetails = false): ?array
    {
        $entry = $this->entries()[$slug] ?? null;
        if ($entry === null) {
            return null;
        }

        $channel = (string) config('invoiceshelf.marketplace.channel', 'stable');
        $manifest = $this->release($slug, $channel)['manifest'] ?? null;
        $compatibility = $manifest['compatibility'] ?? null;
        $compatible = $manifest !== null && ModuleCompatibility::problems($compatibility) === [];
        $image = resource_path("static/img/module-catalog/{$slug}.png");

        return [
            ...$entry,
            ...($includeDetails ? $this->details($slug) : []),
            'id' => $slug,
            'slug' => $slug,
            'author_name' => 'Saldar',
            'cover' => is_file($image) ? 'data:image/png;base64,'.base64_encode(file_get_contents($image)) : null,
            'channel' => $channel,
            'latest_module_version' => $manifest['version'] ?? null,
            'compatibility' => $compatibility,
            'compatible' => $compatible,
            'install_available' => $compatible,
        ];
    }

    private function details(string $slug): array
    {
        $directory = resource_path("static/img/module-catalog/{$slug}");
        $metadataPath = $directory.'/module-catalog.json';
        if (! is_file($metadataPath)) {
            return [];
        }

        $metadata = json_decode(file_get_contents($metadataPath), true, flags: JSON_THROW_ON_ERROR);
        $screenshots = [];
        foreach ($metadata['screenshots'] as $name) {
            $image = $directory.'/'.$name;
            $screenshots[] = ['url' => 'data:image/png;base64,'.base64_encode(file_get_contents($image))];
        }

        return [
            'long_description' => $metadata['long_description'],
            'highlights' => $metadata['highlights'],
            'faq' => $metadata['faq'],
            'screenshots' => $screenshots,
            'license' => 'AGPL-3.0-only',
        ];
    }

    /** @return array{manifest: array<string, mixed>, artifact: array<string, mixed>}|null */
    public function release(string $slug, string $channel): ?array
    {
        $entry = $this->entries()[$slug] ?? null;
        if ($entry === null || ! config('saldar_marketplace.public_keys')) {
            return null;
        }

        $envelope = $this->registry()[$slug][$channel] ?? null;
        if (! is_array($envelope)) {
            return null;
        }

        try {
            $release = $this->verifier->verify($envelope, (array) config('saldar_marketplace.public_keys'));
        } catch (RuntimeException) {
            return null;
        }

        $manifest = $release['manifest'];
        $artifact = $release['artifact'];
        if ($manifest['slug'] !== $slug || $manifest['module_name'] !== $entry['module_name'] || $manifest['channel'] !== $channel
            || ! SaldarMarketplaceTransport::allows($artifact['download_url'], (array) config('saldar_marketplace.artifact_hosts'))
            || $artifact['bytes'] > config('invoiceshelf.marketplace.max_zip_compressed_bytes')) {
            return null;
        }

        return $release;
    }

    private function registry(): array
    {
        $path = config('saldar_marketplace.releases_file');
        if (is_string($path) && $path !== '') {
            return $this->readRegistry($path);
        }

        $url = config('saldar_marketplace.registry_url');
        $hosts = (array) config('saldar_marketplace.registry_hosts');
        if (! is_string($url) || ! SaldarMarketplaceTransport::allows($url, $hosts)) {
            return [];
        }

        return Cache::remember('saldar-module-registry:'.hash('sha256', serialize([$url, $hosts])), 300, function () use ($url, $hosts): array {
            $file = tmpfile();
            if ($file === false) {
                return [];
            }

            try {
                $path = stream_get_meta_data($file)['uri'];
                $this->transport->download($url, $path, 262144, $hosts, 5);

                return $this->readRegistry($path);
            } catch (Throwable) {
                return [];
            } finally {
                fclose($file);
            }
        });
    }

    private function readRegistry(string $path): array
    {
        if (! is_file($path) || ! is_readable($path)) {
            return [];
        }

        $contents = @file_get_contents($path, false, null, 0, 262145);
        if ($contents === false || strlen($contents) > 262144) {
            return [];
        }

        $registry = json_decode($contents, true);

        return is_array($registry) ? $registry : [];
    }
}
