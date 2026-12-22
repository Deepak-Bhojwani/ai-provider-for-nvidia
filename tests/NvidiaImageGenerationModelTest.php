<?php

declare(strict_types=1);

namespace WordPress\NvidiaAiProvider\Tests;

use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use WordPress\AiClient\Common\Exception\RuntimeException;
use WordPress\AiClient\Messages\DTO\Message;
use WordPress\AiClient\Messages\DTO\MessagePart;
use WordPress\AiClient\Messages\Enums\MessageRoleEnum;
use WordPress\AiClient\Providers\DTO\ProviderMetadata;
use WordPress\AiClient\Providers\Enums\ProviderTypeEnum;
use WordPress\AiClient\Providers\Http\DTO\Response;
use WordPress\AiClient\Providers\Models\DTO\ModelConfig;
use WordPress\AiClient\Providers\Models\DTO\ModelMetadata;
use WordPress\AiClient\Providers\Models\Enums\CapabilityEnum;
use WordPress\AiClient\Results\DTO\Candidate;
use WordPress\NvidiaAiProvider\Models\NvidiaImageGenerationModel;

/**
 * @covers \WordPress\NvidiaAiProvider\Models\NvidiaImageGenerationModel
 */
final class NvidiaImageGenerationModelTest extends TestCase
{
    private function makeModel(string $id, ModelConfig $config): NvidiaImageGenerationModel
    {
        $metadata = new ModelMetadata($id, $id, [CapabilityEnum::imageGeneration()], []);
        $providerMetadata = new ProviderMetadata('nvidia', 'NVIDIA', ProviderTypeEnum::cloud());
        $model = new NvidiaImageGenerationModel($metadata, $providerMetadata);
        $model->setConfig($config);
        return $model;
    }

    /**
     * @return array<string, mixed>
     */
    private function prepareParams(string $id, ModelConfig $config): array
    {
        $model = $this->makeModel($id, $config);
        $method = new ReflectionMethod(NvidiaImageGenerationModel::class, 'prepareGenerateImageParams');
        $method->setAccessible(true);
        $prompt = [new Message(MessageRoleEnum::user(), [new MessagePart('a red apple')])];
        /** @var array<string, mixed> $params */
        $params = $method->invoke($model, $prompt);
        return $params;
    }

    public function testKleinProfileDefaults(): void
    {
        $params = $this->prepareParams('black-forest-labs/flux.2-klein-4b', new ModelConfig());
        $this->assertSame('a red apple', $params['prompt']);
        $this->assertSame(1.0, $params['cfg_scale']);
        $this->assertSame(4, $params['steps']);
        $this->assertSame(1024, $params['width']);
        $this->assertSame(1024, $params['height']);
    }

    public function testFlux3LeavesCfgAndStepsToTheModel(): void
    {
        $params = $this->prepareParams('black-forest-labs/flux-3-image-klein', new ModelConfig());
        $this->assertArrayNotHasKey('cfg_scale', $params);
        $this->assertArrayNotHasKey('steps', $params);
        $this->assertSame(1024, $params['width']);
        $this->assertSame(1024, $params['height']);
    }

    public function testAspectRatioMapsToDimensions(): void
    {
        $config = new ModelConfig();
        $config->setOutputMediaAspectRatio('3:2');
        $params = $this->prepareParams('black-forest-labs/flux-3-image-klein', $config);
        $this->assertSame(1248, $params['width']);
        $this->assertSame(832, $params['height']);

        $config2 = new ModelConfig();
        $config2->setOutputMediaAspectRatio('2:3');
        $params2 = $this->prepareParams('black-forest-labs/flux-3-image-klein', $config2);
        $this->assertSame(832, $params2['width']);
        $this->assertSame(1248, $params2['height']);
    }

    public function testCustomOptionsOverrideAndClampToModelMax(): void
    {
        $config = new ModelConfig();
        // Ask for more than FLUX 3 [klein] allows; cfg_scale max is 20, steps max is 50.
        $config->setCustomOptions(['cfg_scale' => 50, 'steps' => 500, 'seed' => 7, 'negative_prompt' => 'blurry']);
        $params = $this->prepareParams('black-forest-labs/flux-3-image-klein', $config);
        $this->assertSame(20.0, $params['cfg_scale']);
        $this->assertSame(50, $params['steps']);
        $this->assertSame(7, $params['seed']);
        $this->assertSame('blurry', $params['negative_prompt']);
    }

    public function testResponseParsesArtifactsIntoCandidates(): void
    {
        $model = $this->makeModel('black-forest-labs/flux-3-image-klein', new ModelConfig());
        $method = new ReflectionMethod(NvidiaImageGenerationModel::class, 'parseResponseToCandidates');
        $method->setAccessible(true);

        // A 1x1 JPEG, base64 starts with "/9j/".
        $jpegB64 = '/9j/4AAQSkZJRgABAQAAAQABAAD/2wBD';
        $body = (string) json_encode(['artifacts' => [['base64' => $jpegB64, 'finishReason' => 'SUCCESS']]]);
        /** @var list<Candidate> $candidates */
        $candidates = $method->invoke($model, new Response(200, [], $body));

        $this->assertCount(1, $candidates);
        $parts = $candidates[0]->getMessage()->getParts();
        $file = $parts[0]->getFile();
        $this->assertNotNull($file);
        $this->assertSame('image/jpeg', (string) $file->getMimeType());
    }

    public function testContentFilteredArtifactsAreSkipped(): void
    {
        $model = $this->makeModel('black-forest-labs/flux-3-image-klein', new ModelConfig());
        $method = new ReflectionMethod(NvidiaImageGenerationModel::class, 'parseResponseToCandidates');
        $method->setAccessible(true);

        $jpegB64 = '/9j/4AAQSkZJRgABAQAAAQABAAD/2wBD';
        $body = (string) json_encode(['artifacts' => [
            ['base64' => $jpegB64, 'finishReason' => 'CONTENT_FILTERED'],
            ['base64' => $jpegB64, 'finishReason' => 'SUCCESS'],
        ]]);
        /** @var list<Candidate> $candidates */
        $candidates = $method->invoke($model, new Response(200, [], $body));

        $this->assertCount(1, $candidates);
    }

    public function testOnlyContentFilteredArtifactsThrow(): void
    {
        $model = $this->makeModel('black-forest-labs/flux-3-image-klein', new ModelConfig());
        $method = new ReflectionMethod(NvidiaImageGenerationModel::class, 'parseResponseToCandidates');
        $method->setAccessible(true);

        $body = (string) json_encode(['artifacts' => [
            ['base64' => '/9j/4AAQSkZJRgABAQAAAQABAAD/2wBD', 'finishReason' => 'CONTENT_FILTERED'],
        ]]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('filtered the image');
        $method->invoke($model, new Response(200, [], $body));
    }

    public function testDetectMimeType(): void
    {
        $model = $this->makeModel('black-forest-labs/flux-3-image-klein', new ModelConfig());
        $method = new ReflectionMethod(NvidiaImageGenerationModel::class, 'detectMimeType');
        $method->setAccessible(true);
        $this->assertSame('image/jpeg', $method->invoke($model, '/9j/4AAQSkZJRg'));
        $this->assertSame('image/png', $method->invoke($model, 'iVBORw0KGgoAAAANS'));
    }
}
