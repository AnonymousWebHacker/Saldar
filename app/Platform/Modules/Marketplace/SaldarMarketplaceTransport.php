<?php

namespace App\Platform\Modules\Marketplace;

use App\Support\Net\PrivateNetworkGuard;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class SaldarMarketplaceTransport
{
    public static function allows(string $url, array $hosts): bool
    {
        $parts = parse_url($url);

        return ($parts['scheme'] ?? null) === 'https'
            && ! isset($parts['user']) && ! isset($parts['pass']) && ! isset($parts['fragment'])
            && ($parts['port'] ?? 443) === 443
            && ! preg_match('/[\x00-\x20\x7f\\\\]/', $url)
            && in_array(strtolower($parts['host'] ?? ''), $hosts, true);
    }

    public function download(string $url, string $destination, int $limit, array $hosts, int $timeout): void
    {
        if (! extension_loaded('curl')) {
            throw new RuntimeException('Saldar marketplace downloads require cURL.');
        }

        for ($hop = 0; $hop <= 3; $hop++) {
            if (! self::allows($url, $hosts)) {
                throw new RuntimeException('Saldar marketplace URL is not allowed.');
            }

            $host = strtolower(parse_url($url, PHP_URL_HOST));
            $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : PrivateNetworkGuard::resolveHost($host);
            if ($ips === []) {
                throw new RuntimeException('Saldar marketplace host could not be resolved.');
            }
            foreach ($ips as $ip) {
                if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) || PrivateNetworkGuard::ipIsBlocked($ip)) {
                    throw new RuntimeException('Saldar marketplace host resolved to a non-public address.');
                }
            }
            $pin = str_contains($ips[0], ':') ? '['.$ips[0].']' : $ips[0];

            $response = Http::withOptions([
                'verify' => true,
                'allow_redirects' => false,
                'proxy' => '',
                'decode_content' => false,
                'curl' => [CURLOPT_RESOLVE => ["{$host}:443:{$pin}"]],
                'progress' => static function ($total, $received) use ($limit): void {
                    if ($total > $limit || $received > $limit) {
                        throw new RuntimeException('Saldar marketplace download exceeded its byte limit.');
                    }
                },
            ])->connectTimeout(3)->timeout($timeout)->sink($destination)->get($url);

            if (in_array($response->status(), [301, 302, 303, 307, 308], true) && $response->header('Location') !== '') {
                $url = (string) UriResolver::resolve(new Uri($url), new Uri($response->header('Location')));

                continue;
            }
            clearstatcache(true, $destination);
            if ($response->ok() && filesize($destination) <= $limit) {
                return;
            }

            break;
        }

        throw new RuntimeException('Saldar marketplace download failed.');
    }
}
