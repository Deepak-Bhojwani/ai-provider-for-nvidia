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
     * Parses a list of model IDs through the directory and returns the resulting ModelMetadata list.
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
     * Classifies a single model ID into 'image', 'vision', 'text', or 'excluded'.
     */
    private function classify(string $id): string
    {
        $models = $this->parseIds([$id]);
        if (count($models) === 0) {
            return 'excluded';
        }
        $model = $models[0];
        $caps = $model->getSupportedCapabilities();
        foreach ($caps as $cap) {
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
     * Real NVIDIA NIM models that must be removed (non-chat: embeddings, rerank, safety, reward, parse, etc.).
     *
     * @return array<string, array{string}>
     */
    public static function nonChatModelProvider(): array
    {
        $ids = [
            // Embeddings / retrieval.
            'baai/bge-m3',
            'nvidia/embed-qa-4',
            'nvidia/llama-3.2-nemoretriever-1b-vlm-embed-v1',
            'nvidia/llama-3.2-nv-embedqa-1b-v1',
            'nvidia/llama-nemotron-embed-1b-v2',
            'nvidia/llama-nemotron-embed-vl-1b-v2',
            'nvidia/nv-embed-v1',
            'nvidia/nv-embedcode-7b-v1',
            'nvidia/nv-embedqa-e5-v5',
            'nvidia/nv-embedqa-mistral-7b-v2',
            'snowflake/arctic-embed-l',
            'nvidia/nvclip',
            // Safety / guard / reward / parse / detection.
            'meta/llama-guard-4-12b',
            'nvidia/ai-synthetic-video-detector',
            'nvidia/gliner-pii',
            'nvidia/llama-3.1-nemoguard-8b-content-safety',
            'nvidia/llama-3.1-nemoguard-8b-topic-control',
            'nvidia/llama-3.1-nemotron-safety-guard-8b-v3',
            'nvidia/nemoretriever-parse',
            'nvidia/nemotron-3-content-safety',
            'nvidia/nemotron-3.5-content-safety',
            'nvidia/nemotron-4-340b-reward',
            'nvidia/nemotron-content-safety-reasoning-4b',
            'nvidia/nemotron-parse',
        ];
        $out = [];
        foreach ($ids as $id) {
            $out[$id] = [$id];
        }
        return $out;
    }

    /**
     * Real NVIDIA NIM vision-capable chat models (accept image input).
     *
     * @return array<string, array{string}>
     */
    public static function visionModelProvider(): array
    {
        $ids = [
            'adept/fuyu-8b',
            'google/deplot',
            'meta/llama-3.2-11b-vision-instruct',
            'meta/llama-3.2-90b-vision-instruct',
            'microsoft/kosmos-2',
            'microsoft/phi-3-vision-128k-instruct',
            'microsoft/phi-4-multimodal-instruct',
            'nvidia/cosmos-reason2-8b',
            'nvidia/llama-3.1-nemotron-nano-vl-8b-v1',
            'nvidia/nemotron-nano-12b-v2-vl',
            'nvidia/neva-22b',
            'nvidia/vila',
        ];
        $out = [];
        foreach ($ids as $id) {
            $out[$id] = [$id];
        }
        return $out;
    }

    /**
     * Representative real NVIDIA NIM text generation (chat) models.
     *
     * @return array<string, array{string}>
     */
    public static function textModelProvider(): array
    {
        $ids = [
            'meta/llama-3.1-8b-instruct',
            'meta/llama-3.3-70b-instruct',
            'meta/llama-4-maverick-17b-128e-instruct',
            'mistralai/mixtral-8x7b-instruct-v0.1',
            'mistralai/mistral-nemotron',
            'deepseek-ai/deepseek-coder-6.7b-instruct',
            'qwen/qwen3-next-80b-a3b-instruct',
            'google/gemma-3-12b-it',
            'ibm/granite-3.0-8b-instruct',
            'openai/gpt-oss-120b',
            'nvidia/llama-3.1-nemotron-ultra-253b-v1',
            'nvidia/nemotron-3-super-120b-a12b',
            // Tricky: must NOT be excluded or mis-detected.
            'nvidia/riva-translate-4b-instruct',
            'nvidia/nemotron-3-nano-omni-30b-a3b-reasoning',
            'nvidia/llama3-chatqa-1.5-70b',
            'writer/palmyra-med-70b',
            'bigcode/starcoder2-15b',
        ];
        $out = [];
        foreach ($ids as $id) {
            $out[$id] = [$id];
        }
        return $out;
    }

    /**
     * @dataProvider nonChatModelProvider
     */
    public function testNonChatModelsAreRemoved(string $id): void
    {
        $this->assertSame('excluded', $this->classify($id), "{$id} should be removed");
    }

    /**
     * @dataProvider visionModelProvider
     */
    public function testVisionModelsAreClassifiedAsVision(string $id): void
    {
        $this->assertSame('vision', $this->classify($id), "{$id} should be a vision chat model");
    }

    /**
     * @dataProvider textModelProvider
     */
    public function testTextModelsAreClassifiedAsText(string $id): void
    {
        $this->assertSame('text', $this->classify($id), "{$id} should be a text generation model");
    }

    public function testImageGenerationModelIsClassifiedAsImage(): void
    {
        $this->assertSame('image', $this->classify('google/diffusiongemma-26b-a4b-it'));
        $this->assertSame('image', $this->classify('black-forest-labs/flux.1-dev'));
        $this->assertSame('image', $this->classify('stabilityai/stable-diffusion-xl'));
    }

    public function testImageModelHasImageGenerationCapability(): void
    {
        $models = $this->parseIds(['google/diffusiongemma-26b-a4b-it']);
        $this->assertCount(1, $models);
        $caps = $models[0]->getSupportedCapabilities();
        $isImage = false;
        foreach ($caps as $cap) {
            if ($cap->isImageGeneration()) {
                $isImage = true;
            }
        }
        $this->assertTrue($isImage);
    }

    public function testChatModelsHaveTextGenerationCapability(): void
    {
        $models = $this->parseIds(['meta/llama-3.1-8b-instruct']);
        $this->assertCount(1, $models);
        $caps = $models[0]->getSupportedCapabilities();
        $isText = false;
        foreach ($caps as $cap) {
            if ($cap->isTextGeneration()) {
                $isText = true;
            }
        }
        $this->assertTrue($isText);
    }

    public function testVendorSortingOrder(): void
    {
        $ids = array_map(
            static fn (ModelMetadata $m): string => $m->getId(),
            $this->parseIds([
                'qwen/qwen2.5-7b-instruct',
                'meta/llama-3.1-8b-instruct',
                'mistralai/mistral-7b-instruct-v0.3',
                'nvidia/nemotron-3-super-120b-a12b',
                'somevendor/some-model-instruct',
            ])
        );

        $this->assertSame('nvidia/nemotron-3-super-120b-a12b', $ids[0]);
        $this->assertSame('meta/llama-3.1-8b-instruct', $ids[1]);
        $this->assertSame('mistralai/mistral-7b-instruct-v0.3', $ids[2]);
        $this->assertSame('qwen/qwen2.5-7b-instruct', $ids[3]);
        $this->assertSame('somevendor/some-model-instruct', $ids[4]);
    }

    public function testMissingDataThrows(): void
    {
        $directory = new NvidiaModelMetadataDirectory();
        $method = new ReflectionMethod(NvidiaModelMetadataDirectory::class, 'parseResponseToModelMetadataList');
        $method->setAccessible(true);

        $this->expectException(ResponseException::class);
        $method->invoke($directory, new Response(200, [], (string) json_encode(['object' => 'list'])));
    }

    public function testFullCatalogClassificationIsStable(): void
    {
        // A realistic mixed batch returns only chat + image models, with non-chat removed.
        $all = array_merge(
            array_map(static fn (array $a): string => $a[0], array_values(self::textModelProvider())),
            array_map(static fn (array $a): string => $a[0], array_values(self::visionModelProvider())),
            array_map(static fn (array $a): string => $a[0], array_values(self::nonChatModelProvider())),
            ['google/diffusiongemma-26b-a4b-it']
        );
        $models = $this->parseIds($all);

        $expectedKept = count(self::textModelProvider()) + count(self::visionModelProvider()) + 1;
        $this->assertCount($expectedKept, $models, 'Only chat and image models should be kept.');

        // Every kept model must carry a real capability.
        foreach ($models as $model) {
            $this->assertNotEmpty($model->getSupportedCapabilities());
        }

        // Sanity: CapabilityEnum is usable (guards against SDK API drift).
        $this->assertTrue(CapabilityEnum::textGeneration()->isTextGeneration());
    }
}
