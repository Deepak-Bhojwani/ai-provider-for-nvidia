<?php

declare(strict_types=1);

namespace WordPress\NvidiaAiProvider\Tests;

use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use WordPress\AiClient\Providers\Http\DTO\Response;
use WordPress\AiClient\Providers\Http\Exception\ResponseException;
use WordPress\AiClient\Providers\Models\DTO\ModelMetadata;
use WordPress\NvidiaAiProvider\Metadata\NvidiaModelMetadataDirectory;

/**
 * @covers \WordPress\NvidiaAiProvider\Metadata\NvidiaModelMetadataDirectory
 */
final class NvidiaModelMetadataDirectoryTest extends TestCase
{
    /**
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
     * @param list<ModelMetadata> $models
     * @return list<string>
     */
    private function ids(array $models): array
    {
        return array_map(static fn (ModelMetadata $m): string => $m->getId(), $models);
    }

    private static function invokePrivateBool(string $method, string $modelId): bool
    {
        $ref = new ReflectionMethod(NvidiaModelMetadataDirectory::class, $method);
        $ref->setAccessible(true);
        /** @var bool $result */
        $result = $ref->invoke(null, $modelId);
        return $result;
    }

    public function testFiltersOutNonChatModels(): void
    {
        $ids = $this->ids($this->parseIds([
            'meta/llama-3.1-8b-instruct',
            'nvidia/nv-embedqa-e5-v5',
            'nvidia/rerank-qa-mistral-4b',
            'black-forest-labs/flux.1-dev',
            'nvidia/parakeet-ctc-1.1b-asr',
            'stabilityai/stable-diffusion-xl',
        ]));

        $this->assertContains('meta/llama-3.1-8b-instruct', $ids);
        $this->assertNotContains('nvidia/nv-embedqa-e5-v5', $ids);
        $this->assertNotContains('nvidia/rerank-qa-mistral-4b', $ids);
        $this->assertNotContains('black-forest-labs/flux.1-dev', $ids);
        $this->assertNotContains('nvidia/parakeet-ctc-1.1b-asr', $ids);
        $this->assertNotContains('stabilityai/stable-diffusion-xl', $ids);
    }

    public function testKeepsChatModels(): void
    {
        $models = $this->parseIds([
            'meta/llama-3.1-405b-instruct',
            'mistralai/mixtral-8x7b-instruct-v0.1',
            'deepseek-ai/deepseek-r1',
        ]);

        $this->assertCount(3, $models);
        foreach ($models as $model) {
            $caps = $model->getSupportedCapabilities();
            $this->assertNotEmpty($caps);
        }
    }

    public function testVisionDetection(): void
    {
        $this->assertTrue(self::invokePrivateBool('isVisionModel', 'nvidia/nemotron-nano-12b-v2-vl'));
        $this->assertTrue(self::invokePrivateBool('isVisionModel', 'meta/llama-3.2-90b-vision-instruct'));
        $this->assertTrue(self::invokePrivateBool('isVisionModel', 'microsoft/phi-3.5-vision-instruct'));
        $this->assertFalse(self::invokePrivateBool('isVisionModel', 'meta/llama-3.1-8b-instruct'));
    }

    public function testTextGenerationDetection(): void
    {
        $this->assertTrue(self::invokePrivateBool('isTextGenerationModel', 'meta/llama-3.1-8b-instruct'));
        $this->assertTrue(self::invokePrivateBool('isTextGenerationModel', 'nvidia/nemotron-3-super-120b-a12b'));
        $this->assertFalse(self::invokePrivateBool('isTextGenerationModel', 'nvidia/nv-embedqa-e5-v5'));
        $this->assertFalse(self::invokePrivateBool('isTextGenerationModel', 'nvidia/rerank-qa-mistral-4b'));
        $this->assertFalse(self::invokePrivateBool('isTextGenerationModel', 'black-forest-labs/flux.1-dev'));
    }

    public function testVendorSortingOrder(): void
    {
        $ids = $this->ids($this->parseIds([
            'qwen/qwen2.5-7b-instruct',
            'meta/llama-3.1-8b-instruct',
            'mistralai/mistral-7b-instruct-v0.3',
            'nvidia/nemotron-3-super-120b-a12b',
            'somevendor/some-model-instruct',
        ]));

        // nvidia/ first, then meta/, then mistralai/, then qwen/, then others.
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
}
