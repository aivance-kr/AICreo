<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Exceptions\AimagoException;
use App\Libraries\AimagoClient;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Aimago;

/**
 * aimago 클라이언트의 응답 해석과 재시도 규칙(TRD 8.4).
 *
 * @internal
 */
final class AimagoClientTest extends CIUnitTestCase
{
    /**
     * @var list<array<string, mixed>> 전송된 요청 본문
     */
    private array $sent = [];

    /**
     * @var list<int>
     */
    private array $slept = [];

    /**
     * @param list<AimagoException|array{status: int, retry_after: int|null, body: string}> $responses
     */
    private function client(array $responses): AimagoClient
    {
        $config         = new Aimago();
        $config->apiKey = str_repeat('k', 32);

        return new AimagoClient(
            $config,
            function (string $json) use (&$responses): array {
                $this->sent[] = json_decode($json, true);
                $next         = array_shift($responses);
                if ($next instanceof AimagoException) {
                    throw $next;
                }

                return $next;
            },
            function (int $seconds): void {
                $this->slept[] = $seconds;
            },
        );
    }

    /**
     * @return array{status: int, retry_after: int|null, body: string}
     */
    private static function ok(): array
    {
        return ['status' => 200, 'retry_after' => null, 'body' => json_encode([
            'status' => 'success',
            'data'   => ['request_id' => 'media_x', 'results' => [['key' => 'original', 'file_size' => 10]]],
        ])];
    }

    /**
     * @return array{status: int, retry_after: int|null, body: string}
     */
    private static function error(int $status, string $code, ?int $retryAfter = null): array
    {
        return ['status' => $status, 'retry_after' => $retryAfter, 'body' => json_encode([
            'status' => 'error', 'code' => $code, 'message' => '실패', 'details' => [],
        ])];
    }

    public function testSuccessReturnsDataWithoutRetry(): void
    {
        $data = $this->client([self::ok()])->process(['request_id' => 'media_x']);

        $this->assertSame('media_x', $data['request_id']);
        $this->assertCount(1, $this->sent);
    }

    public function testBusyWaitsRetryAfterThenRetriesSameRequestOnce(): void
    {
        $this->client([self::error(503, 'SERVER_BUSY', 2), self::ok()])->process(['request_id' => 'media_x']);

        $this->assertSame([2], $this->slept);
        $this->assertCount(2, $this->sent);
        $this->assertSame($this->sent[0], $this->sent[1]);
    }

    public function testBusyWaitIsCapped(): void
    {
        $this->client([self::error(503, 'SERVER_BUSY', 120), self::ok()])->process([]);

        $this->assertSame([5], $this->slept);
    }

    public function testBusyTwiceThrowsBusy(): void
    {
        try {
            $this->client([self::error(503, 'SERVER_BUSY', 1), self::error(503, 'SERVER_BUSY', 1)])->process([]);
            $this->fail('예외가 나야 한다');
        } catch (AimagoException $e) {
            $this->assertTrue($e->isBusy());
            $this->assertSame('SERVER_BUSY', $e->errorCode());
        }
        $this->assertCount(2, $this->sent);
    }

    public function testTimeoutRetriesWithOverwrite(): void
    {
        $this->client([self::error(504, 'PROCESSING_TIMEOUT'), self::ok()])->process(['overwrite' => false]);

        $this->assertCount(2, $this->sent);
        $this->assertFalse($this->sent[0]['overwrite']);
        $this->assertTrue($this->sent[1]['overwrite']);
        $this->assertSame([], $this->slept);
    }

    public function testConnectionErrorRetriesWithOverwrite(): void
    {
        $this->client([AimagoException::connection('refused'), self::ok()])->process([]);

        $this->assertCount(2, $this->sent);
        $this->assertTrue($this->sent[1]['overwrite']);
    }

    public function testConnectionErrorTwiceThrows(): void
    {
        $this->expectException(AimagoException::class);

        $this->client([AimagoException::connection('a'), AimagoException::connection('b')])->process([]);
    }

    public function testClientErrorIsNotRetried(): void
    {
        try {
            $this->client([self::error(422, 'DECODE_FAILED'), self::ok()])->process([]);
            $this->fail('예외가 나야 한다');
        } catch (AimagoException $e) {
            $this->assertSame(422, $e->httpStatusCode());
            $this->assertSame('DECODE_FAILED', $e->errorCode());
        }
        $this->assertCount(1, $this->sent);
    }

    public function testNonJsonBodyIsInvalidResponse(): void
    {
        $this->expectExceptionMessage('INVALID_RESPONSE');

        $this->client([['status' => 200, 'retry_after' => null, 'body' => '<html>']])->process([]);
    }

    public function testDisabledWithoutApiKey(): void
    {
        $this->assertFalse((new Aimago())->enabled());
    }

    public function testStagingPathDefaultsToWritable(): void
    {
        $this->assertSame(WRITEPATH . 'aimago-staging', (new Aimago())->stagingPath);
    }
}
