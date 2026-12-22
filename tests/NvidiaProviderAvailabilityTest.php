<?php

declare(strict_types=1);

namespace WordPress\NvidiaAiProvider\Tests;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use WordPress\AiClient\Providers\Contracts\ModelMetadataDirectoryInterface;
use WordPress\AiClient\Providers\Http\Contracts\HttpTransporterInterface;
use WordPress\AiClient\Providers\Http\DTO\ApiKeyRequestAuthentication;
use WordPress\AiClient\Providers\Http\DTO\Request;
use WordPress\AiClient\Providers\Http\DTO\RequestOptions;
use WordPress\AiClient\Providers\Http\DTO\Response;
use WordPress\AiClient\Providers\Models\DTO\ModelMetadata;
use WordPress\NvidiaAiProvider\Provider\NvidiaProviderAvailability;

/**
 * @covers \WordPress\NvidiaAiProvider\Provider\NvidiaProviderAvailability
 */
final class NvidiaProviderAvailabilityTest extends TestCase
{
    /**
     * Builds the availability check with a stub catalog and a transporter that answers the key
     * check with the given status (or throws when $status is null).
     *
     * @param list<Request> $sent Receives every request sent to the transporter.
     */
    private function make(?int $status, bool $catalogOk = true, string $key = 'nvapi-test', array &$sent = []): NvidiaProviderAvailability
    {
        $directory = new class ($catalogOk) implements ModelMetadataDirectoryInterface {
            private bool $ok;

            public function __construct(bool $ok)
            {
                $this->ok = $ok;
            }

            public function listModelMetadata(): array
            {
                if (!$this->ok) {
                    throw new RuntimeException('catalog unreachable');
                }
                return [];
            }

            public function hasModelMetadata(string $modelId): bool
            {
                return false;
            }

            public function getModelMetadata(string $modelId): ModelMetadata
            {
                throw new RuntimeException('not used');
            }
        };

        $transporter = new class ($status, $sent) implements HttpTransporterInterface {
            private ?int $status;
            /** @var list<Request> */
            private array $sent;

            /** @param list<Request> $sent */
            public function __construct(?int $status, array &$sent)
            {
                $this->status = $status;
                $this->sent = &$sent;
            }

            public function send(Request $request, ?RequestOptions $options = null): Response
            {
                $this->sent[] = $request;
                if ($this->status === null) {
                    throw new RuntimeException('network down');
                }
                return new Response($this->status, [], '{}');
            }
        };

        $availability = new NvidiaProviderAvailability($directory);
        $availability->setHttpTransporter($transporter);
        $availability->setRequestAuthentication(new ApiKeyRequestAuthentication($key));
        return $availability;
    }

    public function testValidKeyIsConfigured(): void
    {
        $this->assertTrue($this->make(200)->isConfigured());
    }

    public function testRejectedKeyIsNotConfigured(): void
    {
        // NVIDIA answers 403 for a well-formed but invalid key and 401 for a malformed one.
        $this->assertFalse($this->make(403)->isConfigured());
        $this->assertFalse($this->make(401)->isConfigured());
    }

    public function testServerErrorsFailOpen(): void
    {
        // An NVIDIA outage or rate limit must not disconnect a working site.
        foreach ([429, 500, 502, 503, 404] as $status) {
            $this->assertTrue($this->make($status)->isConfigured(), "status {$status} should fail open");
        }
    }

    public function testNetworkErrorFailsOpen(): void
    {
        $this->assertTrue($this->make(null)->isConfigured());
    }

    public function testUnreachableCatalogIsNotConfigured(): void
    {
        $this->assertFalse($this->make(200, false)->isConfigured());
    }

    public function testEmptyKeyIsNotConfigured(): void
    {
        $this->assertFalse($this->make(200, true, '   ')->isConfigured());
    }

    public function testKeyCheckSendsBearerTokenToAuthenticatedEndpoint(): void
    {
        $sent = [];
        $this->make(200, true, 'nvapi-abc', $sent)->isConfigured();

        $this->assertCount(1, $sent);
        $this->assertSame(NvidiaProviderAvailability::KEY_CHECK_URL, $sent[0]->getUri());
        $this->assertSame('GET', (string) $sent[0]->getMethod());
        $this->assertSame('Bearer nvapi-abc', $sent[0]->getHeaderAsString('Authorization'));
        $this->assertSame(10.0, $sent[0]->getOptions()->getTimeout());
    }

    public function testMissingAuthenticationIsNotConfigured(): void
    {
        $directory = $this->createMock(ModelMetadataDirectoryInterface::class);
        $directory->method('listModelMetadata')->willReturn([]);
        $this->assertFalse((new NvidiaProviderAvailability($directory))->isConfigured());
    }
}
