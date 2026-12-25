<?php

namespace App\Platform\Modules\Http\Controllers\Admin;

use App\Platform\Http\Controller;
use App\Platform\Modules\Events\ModuleDisabledEvent;
use App\Platform\Modules\Events\ModuleEnabledEvent;
use App\Platform\Modules\Http\Resources\ModuleResource;
use App\Platform\Modules\Marketplace\MarketplaceClient;
use App\Platform\Modules\Marketplace\SaldarMarketplace;
use App\Platform\Modules\Marketplace\YapeGitHubRelease;
use App\Platform\Modules\Models\Module as ModelsModule;
use App\Platform\Modules\Runtime\DatabaseActivator;
use App\Platform\Modules\Runtime\ModuleBundle;
use App\Platform\Modules\Runtime\ModuleCompatibility;
use App\Platform\Operations\Managed\ManagedMode;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Nwidart\Modules\Facades\Module;

class ModulesController extends Controller
{
    public function index(MarketplaceClient $client, SaldarMarketplace $saldar)
    {
        $this->authorize('manage modules');

        $local = $this->localCatalog();
        $catalog = $saldar->catalog()->map(fn (array $entry, string $slug) => $this->withLocalDetails($entry, $local->get($slug)));
        $local = $catalog->union($local);
        try {
            $response = $client->catalog();
            $body = $response->json();
            $modules = $response->successful() && is_array($body) ? ($body['modules'] ?? $body['data'] ?? null) : null;
        } catch (ConnectionException) {
            $modules = null;
        }

        if (! is_array($modules) && $local->isEmpty()) {
            return response()->json(['error' => 'marketplace_unavailable'], 503);
        }

        $remote = collect($modules)->keyBy('slug')->except($catalog->keys()->all());

        return ModuleResource::collection($catalog->union($remote)->union($local)->values());
    }

    public function show(string $module, MarketplaceClient $client, YapeGitHubRelease $github, SaldarMarketplace $saldar)
    {
        $this->authorize('manage modules');

        $local = $this->localCatalog(includeDetails: true)->get($module);
        $entry = $saldar->describe($module, includeDetails: true);
        if ($module === YapeGitHubRelease::SLUG && $local !== null && $entry === null) {
            $release = ManagedMode::enabled() ? null : $github->latest();
            if ($release !== null && version_compare($release['version'], $local['latest_module_version'], '>')) {
                $local['latest_module_version'] = $release['version'];
            }

            return (new ModuleResource($local))->additional(['meta' => ['modules' => []]]);
        }

        if ($entry !== null) {
            $details = $this->withLocalDetails($entry, $local);
            if ($module === YapeGitHubRelease::SLUG && $local !== null && $entry['latest_module_version'] === null) {
                $release = $github->latest();
                if ($release !== null && version_compare($release['version'], $local['latest_module_version'], '>')) {
                    $details['latest_module_version'] = $release['version'];
                    $details['install_available'] = true;
                }
            }

            return (new ModuleResource($details))->additional(['meta' => ['modules' => []]]);
        }

        try {
            $response = $client->module($module);
            $body = $response->json();
        } catch (ConnectionException) {
            $response = null;
            $body = null;
        }

        if ($response?->successful() && is_array($body) && is_array($body['module'] ?? null)) {
            $details = $body['module'];
            if (! empty($local['links'])) {
                $details['links'] = [...($details['links'] ?? []), ...$local['links']];
            }

            return (new ModuleResource($details))
                ->additional(['meta' => [
                    'modules' => ModuleResource::collection(
                        collect($body['meta']['modules'] ?? [])
                    ),
                ]]);
        }

        if ($local !== null) {
            return (new ModuleResource($local))->additional(['meta' => ['modules' => []]]);
        }

        return $response?->status() === 404
            ? response()->json(['error' => 'not_found'], 404)
            : response()->json(['error' => 'marketplace_unavailable'], 503);
    }

    private function withLocalDetails(array $entry, ?array $local): array
    {
        if ($local === null) {
            return $entry;
        }

        $entry['latest_module_version'] ??= $local['latest_module_version'];

        return array_replace($local, $entry);
    }

    private function localCatalog(bool $includeDetails = false): Collection
    {
        return ModelsModule::where('installed', true)->get()->mapWithKeys(function (ModelsModule $installed) use ($includeDetails): array {
            $module = Module::find($installed->name);
            $slug = $module?->get('slug');
            if (! is_string($slug) || ! preg_match('/\A[a-z0-9-]+\z/', $slug)) {
                return [];
            }

            $path = $module->getPath();
            $catalogPath = $path.'/module-catalog.json';
            $metadata = is_file($catalogPath) ? json_decode(file_get_contents($catalogPath), true) : [];
            $cover = $this->localCatalogImage($path, 'cover.png');
            $screenshots = [];

            if ($includeDetails) {
                foreach (array_slice((array) ($metadata['screenshots'] ?? []), 0, 6) as $image) {
                    if (is_string($image) && ($url = $this->localCatalogImage($path, $image)) !== null) {
                        $screenshots[] = ['url' => $url];
                    }
                }
            }

            $page = $metadata['page'] ?? null;
            $links = $installed->enabled && is_string($page) && preg_match('/\A[a-z0-9-]+\z/', $page)
                ? [[
                    'link' => "/admin/administration/modules/{$slug}/{$page}",
                    'label' => $metadata['page_label'] ?? 'Open module',
                    'icon' => 'ArrowTopRightOnSquareIcon',
                ]]
                : [];

            return [$slug => [
                'id' => $slug,
                'slug' => $slug,
                'module_name' => $installed->name,
                'name' => $metadata['title'] ?? $installed->name,
                'short_description' => $module->get('description'),
                'long_description' => $metadata['long_description'] ?? $module->get('description'),
                'highlights' => $metadata['highlights'] ?? [],
                'faq' => $metadata['faq'] ?? [],
                'screenshots' => $screenshots,
                'author_name' => $metadata['author'] ?? null,
                'cover' => $cover,
                'compatibility' => $module->get('compatibility'),
                'latest_module_version' => $installed->version,
                'is_dev' => true,
                'links' => $links,
            ]];
        });
    }

    private function localCatalogImage(string $modulePath, string $file): ?string
    {
        if (! preg_match('/\A[a-z0-9-]+\.png\z/', $file)) {
            return null;
        }

        $path = $modulePath.'/resources/images/'.$file;
        if (! is_file($path) || filesize($path) > 250000) {
            return null;
        }

        $contents = file_get_contents($path);

        return $contents === false ? null : 'data:image/png;base64,'.base64_encode($contents);
    }

    public function enable(string $module): JsonResponse
    {
        $this->authorize('manage modules');

        $module = ModelsModule::query()
            ->where('name', $module)
            ->where('installed', true)
            ->firstOrFail();
        $installedModule = Module::find($module->name);

        if ($installedModule === null) {
            $this->markRuntimeMissing($module);

            return response()->json([
                'success' => false,
                'error' => 'module_runtime_missing',
            ], 409);
        }

        // modules:reconcile disables a module that stopped fitting this host;
        // switching it back on must not skip the same checks.
        $problems = [
            ...ModuleCompatibility::problems($installedModule->get('compatibility')),
            ...ModuleBundle::problemsFor($installedModule->getPath()),
        ];
        if ($problems !== []) {
            return response()->json([
                'success' => false,
                'error' => 'module_incompatible',
                'message' => implode(' ', $problems),
            ], 409);
        }

        $installedModule->enable();
        $module->refresh();

        event(new ModuleEnabledEvent($module));

        return new JsonResponse(['success' => true]);
    }

    public function disable(string $module, DatabaseActivator $activator): JsonResponse
    {
        $this->authorize('manage modules');

        $module = ModelsModule::query()
            ->where('name', $module)
            ->where('installed', true)
            ->firstOrFail();

        $activator->setActiveByName($module->name, false);

        if (Module::find($module->name) === null) {
            $this->markRuntimeMissing($module);
        } else {
            $module->refresh();
        }

        ModuleDisabledEvent::dispatch($module);

        return response()->json(['success' => true]);
    }

    private function markRuntimeMissing(ModelsModule $module): void
    {
        $module->update([
            'installed' => false,
            'enabled' => false,
            'state' => 'failed',
            'last_error' => 'module_runtime_missing',
            'last_failed_at' => now(),
        ]);
    }
}
