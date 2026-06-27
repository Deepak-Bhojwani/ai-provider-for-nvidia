<?php

declare(strict_types=1);

namespace WordPress\NvidiaAiProvider\Models;

use WordPress\AiClient\Providers\Http\DTO\Request;
use WordPress\AiClient\Providers\Http\Enums\HttpMethodEnum;
use WordPress\AiClient\Providers\OpenAiCompatibleImplementation\AbstractOpenAiCompatibleImageGenerationModel;
use WordPress\NvidiaAiProvider\Provider\NvidiaProvider;

/**
 * Class for a NVIDIA NIM image generation model using the OpenAI-compatible Images API.
 *
 * NVIDIA NIM exposes an OpenAI-compatible `images/generations` endpoint, so this model only needs
 * to point the SDK's shared OpenAI-compatible image generation base class at the NVIDIA base URL.
 *
 * @since 1.0.0
 */
class NvidiaImageGenerationModel extends AbstractOpenAiCompatibleImageGenerationModel
{
    /**
     * {@inheritDoc}
     *
     * @since 1.0.0
     */
    protected function createRequest(
        HttpMethodEnum $method,
        string $path,
        array $headers = [],
        $data = null
    ): Request {
        return new Request(
            $method,
            NvidiaProvider::url($path),
            $headers,
            $data,
            $this->getRequestOptions()
        );
    }

    /**
     * {@inheritDoc}
     *
     * The NVIDIA NIM Images API returns a `created` timestamp instead of an `id`.
     *
     * @since 1.0.0
     */
    protected function getResultId(array $responseData): string
    {
        return isset($responseData['created']) && is_int($responseData['created'])
            ? 'img-' . $responseData['created']
            : '';
    }
}
