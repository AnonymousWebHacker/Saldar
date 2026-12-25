<?php

namespace App\Platform\Modules\Marketplace;

use RuntimeException;

final class MarketplaceReleaseVerifier
{
    /** @return array{manifest: array<string, mixed>, artifact: array<string, mixed>} */
    public function verify(mixed $body, array $keys): array
    {
        if (! is_array($body) || array_diff(array_keys($body), ['success', 'manifest', 'signature', 'key_id', 'artifact', 'release_state', 'yanked_reason']) !== []
            || ($body['success'] ?? false) !== true || ! is_array($body['manifest'] ?? null)
            || ! is_array($body['artifact'] ?? null) || ! is_string($body['signature'] ?? null) || ! is_string($body['key_id'] ?? null)) {
            throw new RuntimeException('Marketplace returned an invalid release response.');
        }

        if (($body['release_state'] ?? null) !== 'published') {
            throw new RuntimeException('This release has been yanked and cannot be installed.');
        }

        $this->assertReleaseManifest($body['manifest'], $body['key_id']);
        $this->assertEnvelopeArtifact($body['artifact']);

        $signedArtifact = $body['manifest']['artifact'] ?? null;
        if (! is_array($signedArtifact)
            || ($signedArtifact['sha256'] ?? null) !== ($body['artifact']['sha256'] ?? null)
            || ($signedArtifact['bytes'] ?? null) !== ($body['artifact']['bytes'] ?? null)) {
            throw new RuntimeException('Release artifact integrity fields are not covered by the signed manifest.');
        }

        $this->verifySignature($body['manifest'], $body['signature'], $body['key_id'], $keys);

        return ['manifest' => $body['manifest'], 'artifact' => $body['artifact']];
    }

    private function verifySignature(array $manifest, string $signature, string $keyId, array $keys): void
    {
        $signatureBytes = base64_decode($signature, true);
        if (! function_exists('sodium_crypto_sign_verify_detached')
            || $signatureBytes === false || strlen($signatureBytes) !== SODIUM_CRYPTO_SIGN_BYTES) {
            throw new RuntimeException('The release signature cannot be verified.');
        }

        if (! isset($keys[$keyId]) || ! is_string($keys[$keyId])) {
            throw new RuntimeException('The release uses an unknown signing key.');
        }

        $payload = CanonicalJson::encode($manifest);
        $publicKey = base64_decode($keys[$keyId], true);
        if ($publicKey !== false && strlen($publicKey) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES
            && sodium_crypto_sign_verify_detached($signatureBytes, $payload, $publicKey)) {
            return;
        }

        throw new RuntimeException('The release signature is invalid or was signed by an unpinned key.');
    }

    private function assertReleaseManifest(array $manifest, string $keyId): void
    {
        $expected = ['schema_version', 'slug', 'module_name', 'version', 'channel', 'publication', 'compatibility', 'artifact', 'key_id', 'source_commit', 'released_at'];
        if (array_diff(array_keys($manifest), $expected) !== [] || array_diff($expected, array_keys($manifest)) !== []
            || ($manifest['schema_version'] ?? null) !== 1 || ($manifest['publication'] ?? null) !== 'published'
            || ! is_string($manifest['slug'] ?? null) || preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $manifest['slug']) !== 1
            || ! is_string($manifest['module_name'] ?? null) || preg_match('/^[A-Z][A-Za-z0-9]*$/', $manifest['module_name']) !== 1
            || ! is_string($manifest['version'] ?? null) || ! $this->isSemverVersion($manifest['version'])
            || ! is_string($manifest['channel'] ?? null) || ! in_array($manifest['channel'], ['stable', 'insider'], true)
            || ! is_string($manifest['key_id'] ?? null) || $manifest['key_id'] !== $keyId
            || ! is_string($manifest['source_commit'] ?? null) || preg_match('/^[0-9a-f]{40}$/', $manifest['source_commit']) !== 1
            || ! is_string($manifest['released_at'] ?? null) || strtotime($manifest['released_at']) === false) {
            throw new RuntimeException('Signed release manifest has an invalid schema.');
        }

        if (($manifest['channel'] === 'stable' && str_contains($manifest['version'], '-'))
            || ($manifest['channel'] === 'insider' && ! str_contains($manifest['version'], '-'))) {
            throw new RuntimeException('Signed release manifest has an invalid channel/version combination.');
        }

        $compatibility = $manifest['compatibility'] ?? null;
        if (! is_array($compatibility) || array_diff(array_keys($compatibility), ['invoiceshelf', 'module_api', 'php', 'extensions']) !== []
            || array_diff(['invoiceshelf', 'module_api', 'php', 'extensions'], array_keys($compatibility)) !== []
            || ! is_array($compatibility['extensions']) || ! array_is_list($compatibility['extensions'])) {
            throw new RuntimeException('Signed release compatibility metadata has an invalid schema.');
        }
        foreach (['invoiceshelf', 'module_api', 'php'] as $field) {
            if (! is_string($compatibility[$field]) || ! $this->isSemverConstraint($compatibility[$field])) {
                throw new RuntimeException('Signed release compatibility constraint is invalid.');
            }
        }
        foreach ($compatibility['extensions'] as $extension) {
            if (! is_string($extension) || preg_match('/^ext-[a-z0-9][a-z0-9_-]*$/', $extension) !== 1) {
                throw new RuntimeException('Signed release extension requirement is invalid.');
            }
            if (count(array_keys($compatibility['extensions'], $extension, true)) > 1) {
                throw new RuntimeException('Signed release extension requirements must not be duplicated.');
            }
        }
        $this->assertReleaseArtifact($manifest['artifact']);
    }

    private function assertReleaseArtifact(mixed $artifact): void
    {
        if (! is_array($artifact) || array_diff(array_keys($artifact), ['sha256', 'bytes']) !== []
            || array_diff(['sha256', 'bytes'], array_keys($artifact)) !== []
            || ! is_string($artifact['sha256'] ?? null) || preg_match('/^[a-f0-9]{64}$/', $artifact['sha256']) !== 1
            || ! is_int($artifact['bytes'] ?? null) || $artifact['bytes'] < 1) {
            throw new RuntimeException('Release artifact metadata has an invalid schema.');
        }
    }

    private function assertEnvelopeArtifact(array $artifact): void
    {
        if (array_diff(array_keys($artifact), ['sha256', 'bytes', 'download_url', 'expires_at']) !== []
            || array_diff(['sha256', 'bytes', 'download_url', 'expires_at'], array_keys($artifact)) !== []
            || ! is_string($artifact['download_url'] ?? null) || filter_var($artifact['download_url'], FILTER_VALIDATE_URL) === false
            || ! is_string($artifact['expires_at'] ?? null) || strtotime($artifact['expires_at']) === false
            || strtotime($artifact['expires_at']) <= now()->getTimestamp()) {
            throw new RuntimeException('Release download envelope has an invalid artifact.');
        }

        $this->assertReleaseArtifact([
            'sha256' => $artifact['sha256'] ?? null,
            'bytes' => $artifact['bytes'] ?? null,
        ]);
    }

    private function isSemverVersion(string $version): bool
    {
        return preg_match('/^(?:0|[1-9]\d*)\.(?:0|[1-9]\d*)\.(?:0|[1-9]\d*)(?:-[0-9A-Za-z-]+(?:\.[0-9A-Za-z-]+)*)?(?:\+[0-9A-Za-z-]+(?:\.[0-9A-Za-z-]+)*)?$/', $version) === 1;
    }

    public function isSemverConstraint(string $constraint): bool
    {
        if ($constraint === '' || str_contains($constraint, '||') || str_contains($constraint, '*')) {
            return false;
        }

        $version = '(?:0|[1-9]\d*)\.(?:0|[1-9]\d*)(?:\.(?:0|[1-9]\d*))?(?:-[0-9A-Za-z-]+(?:\.[0-9A-Za-z-]+)*)?(?:\+[0-9A-Za-z-]+(?:\.[0-9A-Za-z-]+)*)?';
        $part = '(?:\^|~|>=|<=|>|<|=)?v?'.$version;

        return preg_match('/^'.$part.'(?:\s+'.$part.')*$/', $constraint) === 1;
    }
}
