<?php

declare(strict_types=1);

namespace WordPress\NvidiaAiProvider\Tests;

use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use WordPress\AiClient\Messages\DTO\Message;
use WordPress\AiClient\Messages\DTO\MessagePart;
use WordPress\AiClient\Messages\Enums\MessageRoleEnum;
use WordPress\AiClient\Providers\DTO\ProviderMetadata;
use WordPress\AiClient\Providers\Enums\ProviderTypeEnum;
use WordPress\AiClient\Providers\Http\DTO\Response;
use WordPress\AiClient\Providers\Models\DTO\ModelConfig;
use WordPress\AiClient\Providers\Models\DTO\ModelMetadata;
use WordPress\NvidiaAiProvider\Models\NvidiaImageGenerationModel;

/**
 * @covers \WordPress\NvidiaAiProvider\Models\NvidiaImageGenerationModel
 */
final class NvidiaImageGenerationModelTest extends TestCase
{
    private function makeModel(?ModelConfig $config = null): NvidiaImageGenerationModel
    {
        $modelMetadata = new ModelMetadata('google/diffusiongemma-26b-a4b-it', 'google/diffusiongemma-26b-a4b-it', [], []);
        $providerMetadata = new ProviderMetadata('nvidia', 'NVIDIA', ProviderTypeEnum::cloud());
        $model = new NvidiaImageGenerationModel($modelMetadata, $providerMetadata);
        $model->setConfig($config ?? new ModelConfig());
        return $model;
    }

    public function testPrepareImageParamsBuildsOpenAiCompatibleBody(): void
    {
        $config = new ModelConfig();
        $config->setCandidateCount(2);
        $model = $this->makeModel($config);

        $method = new ReflectionMethod(NvidiaImageGenerationModel::class, 'prepareGenerateImageParams');
        $method->setAccessible(true);
        $prompt = [new Message(MessageRoleEnum::user(), [new MessagePart('A neon city at night')])];
        /** @var array<string, mixed> $params */
        $params = $method->invoke($model, $prompt);

        $this->assertSame('google/diffusiongemma-26b-a4b-it', $params['model']);
        $this->assertSame('A neon city at night', $params['prompt']);
        $this->assertSame(2, $params['n']);
        $this->assertArrayHasKey('response_format', $params);
    }

    public function testCreateRequestTargetsNvidiaImagesEndpoint(): void
    {
        $model = $this->makeModel();
        $method = new ReflectionMethod(NvidiaImageGenerationModel::class, 'createRequest');
        $method->setAccessible(true);

        $request = $method->invoke(
            $model,
            \WordPress\AiClient\Providers\Http\Enums\HttpMethodEnum::POST(),
            'images/generations',
            ['Content-Type' => 'application/json'],
            ['model' => 'x']
        );

        $this->assertStringContainsString(
            'integrate.api.nvidia.com/v1/images/generations',
            $request->getUri()
        );
    }

    public function testGetResultIdMapsCreatedTimestamp(): void
    {
        $model = $this->makeModel();
        $method = new ReflectionMethod(NvidiaImageGenerationModel::class, 'getResultId');
        $method->setAccessible(true);

        $this->assertSame('img-1700000000', $method->invoke($model, ['created' => 1700000000]));
        $this->assertSame('', $method->invoke($model, ['no_created' => true]));
    }

    public function testParseResponseProducesImageCandidate(): void
    {
        $model = $this->makeModel();
        $method = new ReflectionMethod(NvidiaImageGenerationModel::class, 'parseResponseToGenerativeAiResult');
        $method->setAccessible(true);

        $body = (string) json_encode([
            'created' => 1700000000,
            'data' => [['b64_json' => base64_encode('fake-image-bytes')]],
        ]);
        $result = $method->invoke($model, new Response(200, [], $body), 'image/png');

        $this->assertSame('img-1700000000', $result->getId());
        $candidates = $result->getCandidates();
        $this->assertCount(1, $candidates);
        $parts = $candidates[0]->getMessage()->getParts();
        $this->assertTrue($parts[0]->getType()->isFile());
    }
}
