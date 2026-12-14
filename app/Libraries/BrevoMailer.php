<?php

declare(strict_types=1);

namespace App\Libraries;

use CodeIgniter\HTTP\CURLRequest;
use Throwable;

/**
 * Brevo HTTP API 메일 발송. `.env` 에 `brevo.apiKey` 가 있을 때만 쓰고, 없으면 호출부가 CI4 Email 을 쓴다.
 * 실패는 예외 대신 false 로 돌려주고 로그를 남긴다(키·주소는 남기지 않는다).
 */
final class BrevoMailer
{
    private const ENDPOINT = 'https://api.brevo.com/v3/smtp/email';
    private const TIMEOUT  = 8;

    private readonly string $apiKey;

    public function __construct(?string $apiKey = null, private readonly ?CURLRequest $client = null)
    {
        $this->apiKey = $apiKey ?? (string) env('brevo.apiKey', '');
    }

    public function isEnabled(): bool
    {
        return $this->apiKey !== '';
    }

    /**
     * @param array<string, string> $headers 추가 메일 헤더(List-Unsubscribe 등)
     */
    public function send(string $from, string $fromName, string $to, string $subject, string $body, bool $isHtml, array $headers = []): bool
    {
        $payload = [
            'sender'                                => array_filter(['email' => $from, 'name' => $fromName]),
            'to'                                    => [['email' => $to]],
            'subject'                               => $subject,
            $isHtml ? 'htmlContent' : 'textContent' => $body,
        ];
        if ($headers !== []) {
            $payload['headers'] = $headers;
        }

        try {
            $client   = $this->client ?? service('curlrequest', [], null, null, false);
            $response = $client->request('POST', self::ENDPOINT, [
                'headers'         => ['api-key' => $this->apiKey, 'Accept' => 'application/json'],
                'json'            => $payload,
                'timeout'         => self::TIMEOUT,
                'connect_timeout' => 5,
                'http_errors'     => false,
            ]);
            $status = $response->getStatusCode();
        } catch (Throwable $e) {
            log_message('error', '[Brevo] 발송 예외 ' . $e::class);

            return false;
        }

        if ($status < 200 || $status >= 300) {
            log_message('error', '[Brevo] 발송 실패 status=' . $status);

            return false;
        }

        return true;
    }
}
