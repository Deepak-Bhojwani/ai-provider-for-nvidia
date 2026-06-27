<?php

declare(strict_types=1);

namespace WordPress\NvidiaAiProvider\Tests;

use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use WordPress\AiClient\Providers\Http\DTO\Response;
use WordPress\AiClient\Providers\Http\Exception\ResponseException;
use WordPress\AiClient\Providers\Models\DTO\ModelMetadata;
use WordPress\AiClient\Providers\Models\Enums\CapabilityEnum;
use WordPress\NvidiaAiProvider\Metadata\NvidiaModelMetadataDirectory;

/**
 * @covers \WordPress\NvidiaAiProvider\Metadata\NvidiaModelMetadataDirectory
 */
final class NvidiaModelMetadataDirectoryTest extends TestCase
{
    /**
     * Parses a list of catalog model IDs through the directory and returns the resulting list.
     *
     * @param list<string> $ids
     * @return list<ModelMetadata>
     */
    private function parseIds(array $ids): array
    {
        $directory = new NvidiaModelMetadataDirectory();
        $data = array_map(static fn (string $id): array => ['id' => $id], $ids);
        $body = (string) json_encode(['data' => $data]);

        $method = new ReflectionMethod(NvidiaModelMetadataDirectory::class, 'parseResponseToModelMetadataList');
        $method->setAccessible(true);
        /** @var list<ModelMetadata> $models */
        $models = $method->invoke($directory, new Response(200, [], $body));
        return $models;
    }

    /**
     * Classifies a single catalog model ID into 'image', 'vision', 'text', or 'excluded'.
     *
     * Image generation models are surfaced unconditionally (they are not in the catalog), so the
     * specific model must be looked up by ID rather than relying on the count.
     */
    private function classify(string $id): string
    {
        $model = null;
        foreach ($this->parseIds([$id]) as $candidate) {
            if ($candidate->getId() === $id) {
                $model = $candidate;
                break;
            }
        }
        if ($model === null) {
            return 'excluded';
        }
        foreach ($model->getSupportedCapabilities() as $cap) {
            if ($cap->isImageGeneration()) {
                return 'image';
            }
        }
        // Distinguish vision from text by whether image input is an accepted modality.
        foreach ($model->getSupportedOptions() as $option) {
            // The vision option set advertises a text+image input modality combination.
            $encoded = json_encode($option);
            if (is_string($encoded) && strpos($encoded, 'image') !== false) {
                return 'vision';
            }
        }
        return 'text';
    }

    /**
     * Verified-available text (chat) models from the allowlist.
     *
     * @return array<string, array{string}>
     */
    public static function textModelProvider(): array
    {
        $ids = [
            'meta/llama-3.3-70b-instruct',
            'meta/llama-3.1-8b-instruct',
            'meta/llama-4-maverick-17b-128e-instruct',
            'nvidia/nemotron-3-super-120b-a12b',
            'nvidia/nemotron-mini-4b-instruct',
            'nvidia/riva-translate-4b-instruct-v1.1',
            'mistralai/mixtral-8x7b-instruct-v0.1',
            'mistralai/mistral-nemotron',
            'qwen/qwen3-next-80b-a3b-instruct',
            'openai/gpt-oss-120b',
            'google/gemma-2-2b-it',
            'moonshotai/kimi-k2.6',
        ];
        $out = [];
        foreach ($ids as $id) {
            $out[$id] = [$id];
        }
        return $out;
    }

    /**
     * Verified-available vision-capable chat models (accept image input) from the allowlist.
     *
     * @return array<string, array{string}>
     */
    public static function visionModelProvider(): array
    {
        $ids = [
            'meta/llama-3.2-11b-vision-instruct',
            'meta/llama-3.2-90b-vision-instruct',
            'microsoft/phi-4-multimodal-instruct',
            'nvidia/llama-3.1-nemotron-nano-vl-8b-v1',
            'nvidia/nemotron-nano-12b-v2-vl',
        ];
        $out = [];
        foreach ($ids as $id) {
            $out[$id] = [$id];
        }
        return $out;
    }

    /**
     * Verified-available image generation (FLUX) models from the allowlist.
     *
     * @return array<string, array{string}>
     */
    public static function imageModelProvider(): array
    {
        $ids = [
            'black-forest-labs/flux.1-dev',
            'black-forest-labs/flux.1-schnell',
            'black-forest-labs/flux.2-klein-4b',
        ];
        $out = [];
        foreach ($ids as $id) {
            $out[$id] = [$id];
        }
        return $out;
    }

    /**
     * Catalog models that are NOT on the allowlist and therefore must be excluded.
     *
     * Includes non-generative microservices (embeddings/guard/etc.) as well as chat models that
     * NVIDIA lists in the catalog but does not reliably provision for inference (they 404).
     *
     * @return array<string, array{string}>
     */
    public static function excludedModelProvider(): array
    {
        $ids = [
            // Non-generative microservices.
            'baai/bge-m3',
            'nvidia/embed-qa-4',
            'meta/llama-guard-4-12b',
            'nvidia/nemotron-4-340b-reward',
            // Chat models present in the catalog but not provisioned for inference (404).
            'nvidia/llama-3.1-nemotron-51b-instruct',
            'nvidia/llama-3.1-nemotron-70b-instruct',
            'mistralai/mistral-7b-instruct-v0.3',
            'ibm/granite-3.0-8b-instruct',
            // Diffusion-based model that is not on our verified allowlist.
            'google/diffusiongemma-26b-a4b-it',
            // Completely unknown vendor/model.
            'somevendor/some-unknown-model',
        ];
        $out = [];
        foreach ($ids as $id) {
            $out[$id] = [$id];
        }
        return $out;
    }

    /**
     * @dataProvider textModelProvider
     */
    public function testAllowlistedTextModelsAreExposedAsText(string $id): void
    {
        $this->assertSame('text', $this->classify($id), "{$id} should be a text generation model");
    }

    /**
     * @dataProvider visionModelProvider
     */
    public function testAllowlistedVisionModelsAreExposedAsVision(string $id): void
    {
        $this->assertSame('vision', $this->classify($id), "{$id} should be a vision chat model");
    }

    /**
     * @dataProvider imageModelProvider
     */
    public function testAllowlistedImageModelsAreExposedAsImage(string $id): void
    {
        $this->assertSame('image', $this->classify($id), "{$id} should be an image generation model");
    }

    /**
     * @dataProvider excludedModelProvider
     */
    public function testNonAllowlistedModelsAreExcluded(string $id): void
    {
        $this->assertSame('excluded', $this->classify($id), "{$id} should be excluded");
    }

    public function testImageModelsAreSurfacedWithoutCatalogPresence(): void
    {
        // Image (FLUX) models are not in the /v1/models catalog; they must still be exposed even when
        // the catalog contains only unrelated models.
        $ids = array_map(
            static fn (ModelMetadata $m): string => $m->getId(),
            $this->parseIds(['some/unrelated-model'])
        );
        $this->assertContains('black-forest-labs/flux.1-dev', $ids);
        $this->assertContains('black-forest-labs/flux.1-schnell', $ids);
        $this->assertContains('black-forest-labs/flux.2-klein-4b', $ids);
        // ...but chat models require catalog presence, so an absent chat model should not appear.
        $this->assertNotContains('meta/llama-3.1-8b-instruct', $ids);
    }

    public function testChatModelsHaveTextGenerationCapability(): void
    {
        $chat = null;
        foreach ($this->parseIds(['meta/llama-3.1-8b-instruct']) as $model) {
            if ($model->getId() === 'meta/llama-3.1-8b-instruct') {
                $chat = $model;
                break;
            }
        }
        $this->assertNotNull($chat);
        $isText = false;
        foreach ($chat->getSupportedCapabilities() as $cap) {
            if ($cap->isTextGeneration()) {
                $isText = true;
            }
        }
        $this->assertTrue($isText);
    }

    public function testChatModelsDoNotAdvertiseImageGeneration(): void
    {
        // Chat/vision models must only advertise text generation, never image generation.
        $chatIds = [
            'meta/llama-3.1-8b-instruct',
            'meta/llama-3.2-90b-vision-instruct',
            'nvidia/nemotron-3-super-120b-a12b',
        ];
        foreach ($this->parseIds($chatIds) as $model) {
            if (!in_array($model->getId(), $chatIds, true)) {
                continue; // Skip the always-present image models.
            }
            foreach ($model->getSupportedCapabilities() as $cap) {
                $this->assertFalse(
                    $cap->isImageGeneration(),
                    $model->getId() . ' must not advertise image generation'
                );
            }
        }
    }

    public function testImageModelsAdvertiseImageGenerationCapability(): void
    {
        foreach ($this->parseIds(['some/unrelated-model']) as $model) {
            if ($model->getId() !== 'black-forest-labs/flux.1-dev') {
                continue;
            }
            $isImage = false;
            foreach ($model->getSupportedCapabilities() as $cap) {
                if ($cap->isImageGeneration()) {
                    $isImage = true;
                }
            }
            $this->assertTrue($isImage, 'FLUX model must advertise image generation');
            return;
        }
        $this->fail('flux.1-dev was not surfaced');
    }

    public function testOrderFollowsAllowlistNotCatalog(): void
    {
        // Even when the catalog returns them in a different order, the curated order is preserved.
        $ids = array_map(
            static fn (ModelMetadata $m): string => $m->getId(),
            $this->parseIds([
                'qwen/qwen3-next-80b-a3b-instruct',
                'nvidia/nemotron-3-super-120b-a12b',
                'meta/llama-3.1-8b-instruct',
                'meta/llama-3.3-70b-instruct',
            ])
        );

        // meta/llama-3.3-70b-instruct is first in the allowlist, then meta/llama-3.1-8b-instruct.
        $this->assertSame('meta/llama-3.3-70b-instruct', $ids[0]);
        $this->assertSame('meta/llama-3.1-8b-instruct', $ids[1]);
        $this->assertSame('nvidia/nemotron-3-super-120b-a12b', $ids[2]);
        $this->assertSame('qwen/qwen3-next-80b-a3b-instruct', $ids[3]);
    }

    public function testOnlyCatalogPresentChatModelsAreReturned(): void
    {
        // Only the chat model present in the catalog appears; other allowlisted chat models do not.
        // (The FLUX image models are always appended and are filtered out here.)
        $ids = array_map(
            static fn (ModelMetadata $m): string => $m->getId(),
            $this->parseIds(['meta/llama-3.1-8b-instruct'])
        );
        $chatIds = array_values(array_filter(
            $ids,
            static fn (string $id): bool => strpos($id, 'black-forest-labs/') !== 0
        ));
        $this->assertSame(['meta/llama-3.1-8b-instruct'], $chatIds);
    }

    public function testMissingDataThrows(): void
    {
        $directory = new NvidiaModelMetadataDirectory();
        $method = new ReflectionMethod(NvidiaModelMetadataDirectory::class, 'parseResponseToModelMetadataList');
        $method->setAccessible(true);

        $this->expectException(ResponseException::class);
        $method->invoke($directory, new Response(200, [], (string) json_encode(['object' => 'list'])));
    }

    public function testCapabilityEnumIsUsable(): void
    {
        // Sanity guard against SDK API drift.
        $this->assertTrue(CapabilityEnum::textGeneration()->isTextGeneration());
    }
}
