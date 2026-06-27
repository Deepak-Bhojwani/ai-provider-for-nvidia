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
 * Models are discovered dynamically from the NVIDIA NIM `/models` endpoint. Because the API does not
 * report capabilities, each model is classified by its ID:
 *
 * - Non-chat models (embeddings, reranking, retrieval, safety/guard, reward, parsing, detection,
 *   speech, and other non-generative microservices) are removed.
 * - Image generation models are exposed with the image generation capability.
 * - Vision-capable chat models additionally accept image input.
 * - All remaining models are treated as text generation (chat) models.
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
         * accept image input; image generation models output images.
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

        $imageCapabilities = [
            CapabilityEnum::imageGeneration(),
        ];
        $imageOptions = [
            new SupportedOption(OptionEnum::inputModalities(), [[ModalityEnum::text()]]),
            new SupportedOption(OptionEnum::outputModalities(), [[ModalityEnum::image()]]),
            new SupportedOption(OptionEnum::candidateCount()),
            new SupportedOption(OptionEnum::outputMimeType(), ['image/png', 'image/jpeg']),
            new SupportedOption(OptionEnum::outputFileType(), [FileTypeEnum::inline(), FileTypeEnum::remote()]),
            new SupportedOption(OptionEnum::outputMediaOrientation(), [
                MediaOrientationEnum::square(),
                MediaOrientationEnum::landscape(),
                MediaOrientationEnum::portrait(),
            ]),
            new SupportedOption(OptionEnum::outputMediaAspectRatio(), ['1:1', '3:2', '2:3']),
            new SupportedOption(OptionEnum::customOptions()),
        ];

        $modelsData = (array) $responseData['data'];

        $models = [];
        foreach ($modelsData as $modelData) {
            if (!isset($modelData['id']) || !is_string($modelData['id'])) {
                continue;
            }
            $modelId = $modelData['id'];

            // Remove models that are not chat/text or image generation (embeddings, rerankers,
            // safety guards, reward models, parsers, detectors, speech, etc.).
            if (self::isNonChatModel($modelId)) {
                continue;
            }

            if (self::isImageGenerationModel($modelId)) {
                $modelCaps = $imageCapabilities;
                $modelOptions = $imageOptions;
            } elseif (self::isVisionModel($modelId)) {
                $modelCaps = $chatCapabilities;
                $modelOptions = $visionOptions;
            } else {
                $modelCaps = $chatCapabilities;
                $modelOptions = $textOptions;
            }

            $models[] = new ModelMetadata(
                $modelId,
                $modelId, // The NVIDIA NIM API does not return a display name.
                $modelCaps,
                $modelOptions
            );
        }

        usort($models, [$this, 'modelSortCallback']);

        return $models;
    }

    /**
     * Checks whether a NVIDIA NIM model is NOT a text/chat or image generation model.
     *
     * The NVIDIA NIM catalog exposes many non-generative microservices (embeddings, reranking,
     * retrieval, safety/guard, reward, parsing, detection, OCR, speech, etc.) which the PHP AI
     * Client cannot use for text or image generation. Those are removed.
     *
     * @since 1.0.0
     *
     * @param string $modelId The model ID.
     * @return bool True if the model is not usable for chat or image generation.
     */
    private static function isNonChatModel(string $modelId): bool
    {
        return (bool) preg_match(
            '#('
            // Embeddings / reranking / retrieval.
            . 'embed|embedding|embedqa|bge|arctic|rerank|retriev|nemoretriever|'
            // Safety / guard / moderation / reward / classification.
            . 'guard|safety|topic-control|moderation|reward|gliner|'
            // Parsing / detection / OCR / vision-utility (non-chat).
            . 'parse|detector|ocr|ocdrnet|paddleocr|nvclip|nv-clip|dinov|segment|'
            // Speech / audio.
            . 'parakeet|canary|whisper|fastpitch|hifigan|'
            // Biology / scientific (non-chat microservices).
            . 'protein|molmim|esmfold|diffdock|fingerprint'
            . ')#i',
            $modelId
        );
    }

    /**
     * Checks whether a NVIDIA NIM model is an image generation model.
     *
     * @since 1.0.0
     *
     * @param string $modelId The model ID.
     * @return bool True if the model generates images from text.
     */
    private static function isImageGenerationModel(string $modelId): bool
    {
        return (bool) preg_match(
            '#(diffusion|stable-diffusion|sdxl|sd3|sd-3|flux|consistory|qwen-image|kandinsky|playground-v)#i',
            $modelId
        );
    }

    /**
     * Checks whether a NVIDIA NIM chat model supports image input (vision).
     *
     * @since 1.0.0
     *
     * @param string $modelId The model ID.
     * @return bool True if the model accepts image input.
     */
    private static function isVisionModel(string $modelId): bool
    {
        return (bool) preg_match(
            '#(vision|multimodal|llava|fuyu|deplot|kosmos|cosmos-reason|neva|vila|pixtral|vlm|-vl-|-vl$)#i',
            $modelId
        );
    }

    /**
     * Callback function for sorting models by ID, to be used with `usort()`.
     *
     * This method expresses preferences for certain models or model families within the provider by putting them
     * earlier in the sorted list. The objective is not to be opinionated about which models are better, but to ensure
     * that more commonly used, more recent, or flagship models are presented first to users.
     *
     * @since 1.0.0
     *
     * @param ModelMetadata $a First model.
     * @param ModelMetadata $b Second model.
     * @return int Comparison result.
     */
    protected function modelSortCallback(ModelMetadata $a, ModelMetadata $b): int
    {
        $aId = $a->getId();
        $bId = $b->getId();

        // Prefer certain vendor namespaces, in order.
        $aRank = self::vendorRank($aId);
        $bRank = self::vendorRank($bId);
        if ($aRank !== $bRank) {
            return $aRank <=> $bRank;
        }

        // Within the same vendor rank, prefer instruct-tuned models.
        $aInstruct = str_contains($aId, 'instruct');
        $bInstruct = str_contains($bId, 'instruct');
        if ($aInstruct && !$bInstruct) {
            return -1;
        }
        if ($bInstruct && !$aInstruct) {
            return 1;
        }

        // Fallback: Sort alphabetically.
        return strcmp($aId, $bId);
    }

    /**
     * Returns a sort rank for a model ID based on its vendor namespace.
     *
     * Lower numbers sort earlier. NVIDIA's own models are preferred first,
     * followed by other popular open model families.
     *
     * @since 1.0.0
     *
     * @param string $modelId The model ID.
     * @return int The vendor rank (lower sorts earlier).
     */
    private static function vendorRank(string $modelId): int
    {
        if (str_starts_with($modelId, 'nvidia/')) {
            return 0;
        }
        if (str_starts_with($modelId, 'meta/')) {
            return 1;
        }
        if (str_starts_with($modelId, 'mistralai/')) {
            return 2;
        }
        if (str_starts_with($modelId, 'deepseek-ai/')) {
            return 3;
        }
        if (str_starts_with($modelId, 'qwen/')) {
            return 4;
        }
        if (str_starts_with($modelId, 'google/')) {
            return 5;
        }
        if (str_starts_with($modelId, 'microsoft/')) {
            return 6;
        }
        return 7;
    }
}
