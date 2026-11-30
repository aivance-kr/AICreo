<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Exceptions\AimagoException;
use Closure;
use Config\Aimago;

/**
 * aimago(이미지 처리 데몬) `POST /v1/process` 클라이언트.
 *
 * 재시도 규칙 (aimago TRD 8.4, 한 요청당 최대 1회):
 * - 503 SERVER_BUSY: Retry-After 만큼 기다린 뒤 같은 요청을 1회.
 * - 504 PROCESSING_TIMEOUT·연결 오류: 결과 파일이 일부 커밋됐을 수 있어 `overwrite: true` 로 1회.
 * - 그 밖의 4xx·5xx: 재시도하지 않는다.
 */
final class AimagoClient
{
    private const CONNECT_TIMEOUT = 3;
    private const MAX_RETRY_WAIT  = 5;

    private readonly Closure $transport;
    private readonly Closure $sleeper;

    /**
     * $transport 는 테스트용 전송 대체(JSON 본문 → 응답, 연결 실패는 AimagoException), $sleeper 는 테스트용 대기 대체(초)다.
     *
     * @param (Closure(string): array{status: int, retry_after: int|null, body: string})|null $transport
     * @param (Closure(int): void)|null                                                       $sleeper
     */
    public function __construct(
        private readonly Aimago $config,
        ?Closure $transport = null,
        ?Closure $sleeper = null,
    ) {
        $this->transport = $transport ?? $this->curlTransport(...);
        $this->sleeper   = $sleeper ?? static function (int $seconds): void {
            sleep($seconds);
        };
    }

    public function stagingPath(): string
    {
        return $this->config->stagingPath;
    }

    /**
     * @param array<string, mixed> $payload `/v1/process` 요청 본문
     *
     * @return array<string, mixed> 성공 응답의 `data`
     *
     * @throws AimagoException
     */
    public function process(array $payload): array
    {
        try {
            $response = $this->send($payload);
        } catch (AimagoException $e) {
            if ($e->errorCode() !== AimagoException::CONNECTION_FAILED) {
                throw $e;
            }

            return $this->parse($this->send(['overwrite' => true] + $payload));
        }

        if ($response['status'] === 503) {
            ($this->sleeper)(min(max($response['retry_after'] ?? 1, 1), self::MAX_RETRY_WAIT));
            $response = $this->send($payload);
        } elseif ($response['status'] === 504) {
            $response = $this->send(['overwrite' => true] + $payload);
        }

        return $this->parse($response);
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array{status: int, retry_after: int|null, body: string}
     */
    private function send(array $payload): array
    {
        return ($this->transport)(json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    /**
     * @param array{status: int, retry_after: int|null, body: string} $response
     *
     * @return array<string, mixed>
     */
    private function parse(array $response): array
    {
        $json = json_decode($response['body'], true);

        if ($response['status'] === 200 && is_array($json) && ($json['status'] ?? null) === 'success' && is_array($json['data'] ?? null)) {
            return $json['data'];
        }

        $code = is_array($json) && is_string($json['code'] ?? null) ? $json['code'] : AimagoException::INVALID_RESPONSE;

        throw new AimagoException($response['status'], $code, sprintf('aimago 처리 실패: HTTP %d %s', $response['status'], $code));
    }

    /**
     * @return array{status: int, retry_after: int|null, body: string}
     */
    private function curlTransport(string $json): array
    {
        $retryAfter = null;
        $curl       = curl_init(rtrim($this->config->baseURL, '/') . '/v1/process');

        $options = [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $json,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $this->config->timeout,
            CURLOPT_CONNECTTIMEOUT => self::CONNECT_TIMEOUT,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'X-API-Key: ' . $this->config->apiKey,
            ],
            CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$retryAfter): int {
                if (preg_match('/^Retry-After:\s*(\d+)/i', $line, $m) === 1) {
                    $retryAfter = (int) $m[1];
                }

                return strlen($line);
            },
        ];
        if ($this->config->socketPath !== '') {
            $options[CURLOPT_UNIX_SOCKET_PATH] = $this->config->socketPath;
        }
        curl_setopt_array($curl, $options);

        $body = curl_exec($curl);
        if (! is_string($body)) {
            throw AimagoException::connection(curl_error($curl));
        }

        return [
            'status'      => (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE),
            'retry_after' => $retryAfter,
            'body'        => $body,
        ];
    }
}
