<?php

namespace App\Platform\Modules\Marketplace;

use App\Platform\Modules\Runtime\ModuleCompatibility;
use App\Platform\Operations\Managed\ManagedMode;
use Illuminate\Support\Collection;
use RuntimeException;

final class SaldarMarketplace
{
    public function __construct(private MarketplaceReleaseVerifier $verifier) {}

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

    public function describe(string $slug): ?array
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

    /** @return array{manifest: array<string, mixed>, artifact: array<string, mixed>}|null */
    public function release(string $slug, string $channel): ?array
    {
        $entry = $this->entries()[$slug] ?? null;
        $path = config('saldar_marketplace.releases_file');
        if ($entry === null || ! is_string($path) || ! is_file($path) || ! is_readable($path)) {
            return null;
        }

        $contents = file_get_contents($path, false, null, 0, 262145);
        if ($contents === false || strlen($contents) > 262144) {
            return null;
        }

        $envelope = json_decode($contents, true)[$slug][$channel] ?? null;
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
        $url = parse_url($artifact['download_url']);
        if ($manifest['slug'] !== $slug || $manifest['module_name'] !== $entry['module_name'] || $manifest['channel'] !== $channel
            || ($url['scheme'] ?? null) !== 'https' || isset($url['user']) || isset($url['pass'])
            || (($url['port'] ?? 443) !== 443)
            || ! in_array(strtolower($url['host'] ?? ''), (array) config('saldar_marketplace.artifact_hosts'), true)
            || $artifact['bytes'] > config('invoiceshelf.marketplace.max_zip_compressed_bytes')) {
            return null;
        }

        return $release;
    }
}
