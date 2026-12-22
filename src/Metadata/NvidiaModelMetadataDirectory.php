<?php

declare(strict_types=1);

namespace WordPress\NvidiaAiProvider\Metadata;

use WordPress\AiClient\Files\Enums\FileTypeEnum;
use WordPress\AiClient\Files\Enums\MediaOrientationEnum;
use WordPress\AiClient\Messages\Enums\ModalityEnum;
use WordPress\AiClient\Providers\Http\DTO\Request;
use WordPress\AiClient\Providers\Http\DTO\Response;
use WordPress\AiClient\Providers\Http\Enums\HttpMethodEnum;
use WordPress\AiClient\Providers\Http\Exception\ResponseException;
use WordPress\AiClient\Providers\Models\DTO\ModelMetadata;
use WordPress\AiClient\Providers\Models\DTO\SupportedOption;
use WordPress\AiClient\Providers\Models\Enums\CapabilityEnum;
use WordPress\AiClient\Providers\Models\Enums\OptionEnum;
use WordPress\AiClient\Providers\OpenAiCompatibleImplementation\AbstractOpenAiCompatibleModelMetadataDirectory;
use WordPress\NvidiaAiProvider\Provider\NvidiaProvider;

/**
 * Class for the NVIDIA NIM model metadata directory.
 *
 * The NVIDIA NIM `/models` endpoint returns the full public model catalog (every model NVIDIA has
 * ever published), regardless of the API key. Only a subset of those models is actually provisioned
 * for inference on a given account; the rest return `404 "Function not found for account"` when
 * called. The endpoint also reports no capability information.
 *
 * To guarantee that every model surfaced to WordPress is actually callable, this directory exposes a
 * curated allowlist of models that have been verified against the NVIDIA NIM `chat/completions`
 * endpoint. The live catalog response is still requested (which doubles as the provider availability
 * / API-key check), and the allowlist is intersected with it, so a model that NVIDIA removes from the
 * catalog automatically disappears here too.
 *
 * Each allowlisted model is classified as a plain text (chat) model, a vision-capable chat model that
 * additionally accepts image input, or an image generation model.
 *
 * Image generation (the FLUX family) is served by NVIDIA's separate GenAI endpoint
 * (`ai.api.nvidia.com/v1/genai`) rather than the OpenAI-compatible `integrate.api.nvidia.com`
 * endpoint, and those models do not appear in the `/v1/models` catalog. They are therefore surfaced
 * unconditionally rather than intersected with the catalog.
 *
 * @since 1.0.0
 *
 * @phpstan-type ModelsResponseData array{
 *     data: list<array{id: string}>
 * }
 */
class NvidiaModelMetadataDirectory extends AbstractOpenAiCompatibleModelMetadataDirectory
{
    /**
     * Curated allowlist of NVIDIA NIM models that are verified callable for generation.
     *
     * Keys are model IDs, values are the model kind: `'text'` for chat models, `'vision'` for chat
     * models that additionally accept image input, or `'image'` for image generation models. The order
     * here is the order in which models are presented to users, with broadly useful, reliable models
     * first (the first entry is what the WordPress AI plugin auto-selects when no specific model is
     * requested).
     *
     * Models that NVIDIA exposes in the catalog but does not reliably provision for inference (they
     * return 404, or cold-start far beyond the WordPress HTTP timeout) are intentionally excluded.
     * Models NVIDIA has retired (HTTP 410) drop out of its catalog and are removed here too.
     *
     * Last verified against the live NVIDIA API on 2026-12-22.
     *
     * @since 1.0.0
     * @since 1.0.1 Refreshed after NVIDIA's 2026 model retirements and added the Nemotron 3.5 models.
     *
     * @var array<string, string>
     */
    private const AVAILABLE_MODELS = [
        // NVIDIA Nemotron — NVIDIA's own model family. The first entry is the default.
        'nvidia/nemotron-3-ultra-550b-a55b' => 'text',
        'nvidia/nemotron-3.5-super-vl-120b-a12b' => 'vision',
        'nvidia/nemotron-3.5-lightning-30b-a3b' => 'text',
        'nvidia/nemotron-3-nano-omni-30b-a3b-reasoning' => 'vision',
        // Other verified general-purpose models.
        'poolside/laguna-xs-2.1' => 'text',
        // Image generation (FLUX) — served by the NVIDIA GenAI endpoint, not in the /v1/models catalog.
        'black-forest-labs/flux-3-image-klein' => 'image',
        'black-forest-labs/flux.2-klein-4b' => 'image',
    ];

    /**
     * {@inheritDoc}
     *
     * @since 1.0.0
     */
    protected function createRequest(HttpMethodEnum $method, string $path, array $headers = [], $data = null): Request
    {
        return new Request(
            $method,
            NvidiaProvider::url($path),
            $headers,
            $data
        );
    }

    /**
     * {@inheritDoc}
     *
     * @since 1.0.0
     */
    protected function parseResponseToModelMetadataList(Response $response): array
    {
        /** @var ModelsResponseData $responseData */
        $responseData = $response->getData();
        if (!isset($responseData['data']) || !$responseData['data']) {
            throw ResponseException::fromMissingData('NVIDIA', 'data');
        }

        /*
         * The NVIDIA NIM API does not return model capabilities, so they are hardcoded here.
         * Chat models support text generation and chat history; vision-capable models additionally
         * accept image input.
         */
        $chatCapabilities = [
            CapabilityEnum::textGeneration(),
            CapabilityEnum::chatHistory(),
        ];
        $textOptions = [
            new SupportedOption(OptionEnum::systemInstruction()),
            new SupportedOption(OptionEnum::maxTokens()),
            new SupportedOption(OptionEnum::temperature()),
            new SupportedOption(OptionEnum::topP()),
            new SupportedOption(OptionEnum::stopSequences()),
            new SupportedOption(OptionEnum::presencePenalty()),
            new SupportedOption(OptionEnum::frequencyPenalty()),
            new SupportedOption(OptionEnum::outputMimeType(), ['text/plain', 'application/json']),
            new SupportedOption(OptionEnum::outputSchema()),
            new SupportedOption(OptionEnum::functionDeclarations()),
            new SupportedOption(OptionEnum::customOptions()),
            new SupportedOption(OptionEnum::inputModalities(), [[ModalityEnum::text()]]),
            new SupportedOption(OptionEnum::outputModalities(), [[ModalityEnum::text()]]),
        ];
        $visionOptions = array_merge(
            array_slice($textOptions, 0, -2),
            [
                new SupportedOption(
                    OptionEnum::inputModalities(),
                    [
                        [ModalityEnum::text()],
                        [ModalityEnum::text(), ModalityEnum::image()],
                    ]
                ),
                new SupportedOption(OptionEnum::outputModalities(), [[ModalityEnum::text()]]),
            ]
        );

        // Image generation (FLUX) capabilities and options.
        $imageCapabilities = [
            CapabilityEnum::imageGeneration(),
        ];
        $imageOptions = [
            new SupportedOption(OptionEnum::candidateCount()),
            // The NVIDIA GenAI image endpoint returns inline JPEG image data.
            new SupportedOption(OptionEnum::outputMimeType(), ['image/jpeg']),
            new SupportedOption(OptionEnum::outputFileType(), [FileTypeEnum::inline()]),
            new SupportedOption(OptionEnum::outputMediaOrientation(), [
                MediaOrientationEnum::square(),
                MediaOrientationEnum::landscape(),
                MediaOrientationEnum::portrait(),
            ]),
            new SupportedOption(OptionEnum::outputMediaAspectRatio(), ['1:1', '3:2', '2:3']),
            new SupportedOption(OptionEnum::customOptions()),
            new SupportedOption(OptionEnum::inputModalities(), [[ModalityEnum::text()]]),
            new SupportedOption(OptionEnum::outputModalities(), [[ModalityEnum::image()]]),
        ];

        // Collect the set of model IDs that NVIDIA currently reports in its catalog.
        $catalogIds = [];
        foreach ((array) $responseData['data'] as $modelData) {
            if (isset($modelData['id']) && is_string($modelData['id'])) {
                $catalogIds[$modelData['id']] = true;
            }
        }

        /*
         * Surface allowlisted models in the curated order. Text and vision (chat) models are only
         * included if they are still present in the live catalog, which guarantees they are verified
         * callable and stays in sync with NVIDIA removing models. Image generation models live on a
         * separate endpoint and are not in this catalog, so they are surfaced unconditionally.
         */
        $models = [];
        foreach (self::AVAILABLE_MODELS as $modelId => $kind) {
            if ('image' === $kind) {
                $models[] = new ModelMetadata($modelId, $modelId, $imageCapabilities, $imageOptions);
                continue;
            }

            if (!isset($catalogIds[$modelId])) {
                continue;
            }

            $models[] = new ModelMetadata(
                $modelId,
                $modelId, // The NVIDIA NIM API does not return a display name.
                $chatCapabilities,
                'vision' === $kind ? $visionOptions : $textOptions
            );
        }

        return $models;
    }
}
