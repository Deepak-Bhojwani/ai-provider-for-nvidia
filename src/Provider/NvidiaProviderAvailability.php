<?php

declare(strict_types=1);

namespace WordPress\NvidiaAiProvider\Provider;

use Exception;
use WordPress\AiClient\Providers\Contracts\ModelMetadataDirectoryInterface;
use WordPress\AiClient\Providers\Contracts\ProviderAvailabilityInterface;
use WordPress\AiClient\Providers\Http\Contracts\WithHttpTransporterInterface;
use WordPress\AiClient\Providers\Http\Contracts\WithRequestAuthenticationInterface;
use WordPress\AiClient\Providers\Http\DTO\ApiKeyRequestAuthentication;
use WordPress\AiClient\Providers\Http\DTO\Request;
use WordPress\AiClient\Providers\Http\DTO\RequestOptions;
use WordPress\AiClient\Providers\Http\Enums\HttpMethodEnum;
use WordPress\AiClient\Providers\Http\Traits\WithHttpTransporterTrait;
use WordPress\AiClient\Providers\Http\Traits\WithRequestAuthenticationTrait;

/**
 * Checks whether the NVIDIA provider is usable, including whether the API key is valid.
 *
 * The SDK's default list-models check cannot detect a bad key for NVIDIA, because the
 * `integrate.api.nvidia.com/v1/models` catalog is public: it returns HTTP 200 for any key,
 * or none. This class keeps that catalog check and adds a key check against an
 * authenticated NVIDIA Cloud Functions endpoint. That endpoint returns 401/403 for a
 * missing or invalid key and 200 for a valid one, with a tiny response body.
 *
 * The key check fails open. Only an explicit 401/403 marks the key invalid. Any other
 * outcome (network error, 5xx, rate limit, unexpected status) keeps the previous
 * behaviour, so an NVIDIA outage never disconnects a working site.
 *
 * Results are cached in a transient keyed by a hash of the API key, because the AI Client
 * asks for availability on every generation request.
 *
 * @since 1.0.1
 */
class NvidiaProviderAvailability implements
    ProviderAvailabilityInterface,
    WithHttpTransporterInterface,
    WithRequestAuthenticationInterface
{
    use WithHttpTransporterTrait;
    use WithRequestAuthenticationTrait;

    /**
     * Authenticated endpoint used to validate the API key.
     *
     * Lists the account's private functions, which is empty (`{"functions":[]}`) for
     * a typical build.nvidia.com key, so the response is only a few bytes.
     *
     * @since 1.0.1
     *
     * @var string
     */
    public const KEY_CHECK_URL = 'https://api.nvcf.nvidia.com/v2/nvcf/functions?visibility=private';

    /**
     * Transient name prefix for cached key-check results.
     *
     * @since 1.0.1
     *
     * @var string
     */
    public const CACHE_PREFIX = 'dbaipfn_key_';

    /**
     * How long a confirmed-valid key is trusted before re-checking, in seconds (1 day).
     *
     * @since 1.0.1
     *
     * @var int
     */
    private const TTL_VALID = 86400;

    /**
     * How long a rejected key is remembered, in seconds (5 minutes).
     *
     * Kept short so that a key fixed on NVIDIA's side is picked up quickly.
     *
     * @since 1.0.1
     *
     * @var int
     */
    private const TTL_INVALID = 300;

    /**
     * Timeout for the key-check request, in seconds.
     *
     * @since 1.0.1
     *
     * @var float
     */
    private const TIMEOUT = 10.0;

    /**
     * The provider's model metadata directory.
     *
     * @since 1.0.1
     *
     * @var ModelMetadataDirectoryInterface
     */
    private ModelMetadataDirectoryInterface $modelMetadataDirectory;

    /**
     * Constructor.
     *
     * @since 1.0.1
     *
     * @param ModelMetadataDirectoryInterface $modelMetadataDirectory The provider's model metadata directory.
     */
    public function __construct(ModelMetadataDirectoryInterface $modelMetadataDirectory)
    {
        $this->modelMetadataDirectory = $modelMetadataDirectory;
    }

    /**
     * {@inheritDoc}
     *
     * @since 1.0.1
     */
    public function isConfigured(): bool
    {
        // Unchanged baseline: the model catalog must be reachable with the configured auth.
        try {
            $this->modelMetadataDirectory->listModelMetadata();
        } catch (Exception $e) {
            return false;
        }

        try {
            $authentication = $this->getRequestAuthentication();
        } catch (Exception $e) {
            return false;
        }

        if (!$authentication instanceof ApiKeyRequestAuthentication) {
            // Not an API key (custom authentication); nothing more to verify.
            return true;
        }

        $apiKey = trim($authentication->getApiKey());
        if ($apiKey === '') {
            return false;
        }

        $cacheKey = self::CACHE_PREFIX . substr(hash('sha256', $apiKey), 0, 32);
        $cached = self::getCached($cacheKey);
        if ($cached !== null) {
            return $cached;
        }

        $verdict = $this->checkKey($authentication);
        if ($verdict === null) {
            // Inconclusive: fail open and do not cache, so the next request checks again.
            return true;
        }

        self::setCached($cacheKey, $verdict, $verdict ? self::TTL_VALID : self::TTL_INVALID);

        return $verdict;
    }

    /**
     * Asks NVIDIA whether the key is accepted.
     *
     * @since 1.0.1
     *
     * @param ApiKeyRequestAuthentication $authentication The configured authentication.
     * @return bool|null True if accepted, false if rejected (401/403), null if inconclusive.
     */
    protected function checkKey(ApiKeyRequestAuthentication $authentication): ?bool
    {
        $options = new RequestOptions();
        $options->setTimeout(self::TIMEOUT);

        $request = new Request(
            HttpMethodEnum::GET(),
            self::KEY_CHECK_URL,
            ['Accept' => 'application/json'],
            null,
            $options
        );
        $request = $authentication->authenticateRequest($request);

        try {
            $status = $this->getHttpTransporter()->send($request)->getStatusCode();
        } catch (Exception $e) {
            return null;
        }

        if ($status === 401 || $status === 403) {
            return false;
        }
        if ($status >= 200 && $status < 300) {
            return true;
        }

        return null;
    }

    /**
     * Reads a cached verdict.
     *
     * @since 1.0.1
     *
     * @param string $key The transient name.
     * @return bool|null The cached verdict, or null when there is none (or outside WordPress).
     */
    private static function getCached(string $key): ?bool
    {
        if (!function_exists('get_transient')) {
            return null;
        }
        $value = get_transient($key);
        if ($value === 'valid') {
            return true;
        }
        if ($value === 'invalid') {
            return false;
        }
        return null;
    }

    /**
     * Stores a verdict.
     *
     * @since 1.0.1
     *
     * @param string $key     The transient name.
     * @param bool   $verdict The verdict.
     * @param int    $ttl     Lifetime in seconds.
     * @return void
     */
    private static function setCached(string $key, bool $verdict, int $ttl): void
    {
        if (function_exists('set_transient')) {
            set_transient($key, $verdict ? 'valid' : 'invalid', $ttl);
        }
    }
}
