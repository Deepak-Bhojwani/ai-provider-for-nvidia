<?php

declare(strict_types=1);

namespace WordPress\NvidiaAiProvider\Tests;

use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use WordPress\AiClient\Common\Exception\RuntimeException;
use WordPress\AiClient\Providers\DTO\ProviderMetadata;
use WordPress\AiClient\Providers\Enums\ProviderTypeEnum;
use WordPress\AiClient\Providers\Models\DTO\ModelMetadata;
use WordPress\AiClient\Providers\Models\Enums\CapabilityEnum;
use WordPress\NvidiaAiProvider\Models\NvidiaImageGenerationModel;
use WordPress\NvidiaAiProvider\Models\NvidiaTextGenerationModel;
use WordPress\NvidiaAiProvider\Provider\NvidiaProvider;

/**
 * @covers \WordPress\NvidiaAiProvider\Provider\NvidiaProvider
 */
final class NvidiaProviderTest extends TestCase
{
    private function createModel(ModelMetadata $modelMetadata): object
    {
        $providerMetadata = new ProviderMetadata('nvidia', 'NVIDIA', ProviderTypeEnum::cloud());
        $method = new ReflectionMethod(NvidiaProvider::class, 'createModel');
        $method->setAccessible(true);
        return $method->invoke(null, $modelMetadata, $providerMetadata);
    }

    public function testTextCapabilityCreatesTextModel(): void
    {
        $meta = new ModelMetadata(
            'meta/llama-3.1-8b-instruct',
            'meta/llama-3.1-8b-instruct',
            [CapabilityEnum::textGeneration()],
            []
        );
        $this->assertInstanceOf(NvidiaTextGenerationModel::class, $this->createModel($meta));
    }

    public function testImageCapabilityCreatesImageModel(): void
    {
        $meta = new ModelMetadata(
            'black-forest-labs/flux-3-image-klein',
            'black-forest-labs/flux-3-image-klein',
            [CapabilityEnum::imageGeneration()],
            []
        );
        $this->assertInstanceOf(NvidiaImageGenerationModel::class, $this->createModel($meta));
    }

    public function testUnsupportedCapabilityThrows(): void
    {
        // A capability the provider does not implement (e.g. embeddings) must throw.
        $meta = new ModelMetadata(
            'some/embedding-model',
            'some/embedding-model',
            [CapabilityEnum::embeddingGeneration()],
            []
        );
        $this->expectException(RuntimeException::class);
        $this->createModel($meta);
    }
}
