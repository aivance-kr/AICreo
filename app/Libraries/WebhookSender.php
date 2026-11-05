<?php

declare(strict_types=1);

namespace App\Libraries;

use Closure;
use CodeIgniter\Config\Services;
use Throwable;

/**
 * 웹훅 URL 로 JSON 을 POST 한다. 성공이면 null, 실패면 (URL 이 지워진) 짧은 사유를 돌려준다.
 * Slack Incoming Webhook 도 그대로 받도록 `text` 를 최상위에 둔다.
 */
final class WebhookSender
{
    private const TIMEOUT         = 5;
    private const CONNECT_TIMEOUT = 3;

    /**
     * @param Closure(string, array<string, mixed>): int|null $http 테스트용 HTTP 대체 (url, 옵션 → 상태 코드)
     */
    public function __construct(private readonly ?Closure $http = null)
    {
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function send(string $url, array $payload): ?string
    {
        if (! self::isSafeUrl($url)) {
            return 'invalid url';
        }

        $options = [
            'json'            => $payload,
            'timeout'         => self::TIMEOUT,
            'connect_timeout' => self::CONNECT_TIMEOUT,
            'http_errors'     => false,
            // 리다이렉트로 검사를 우회해 내부 주소로 가지 못하게 한다
            'allow_redirects' => false,
        ];

        try {
            $status = $this->http !== null
                ? ($this->http)($url, $options)
                // 공유 인스턴스는 이전 호출의 옵션을 들고 있을 수 있어 새로 만든다
                : Services::curlrequest([], null, null, false)->post($url, $options)->getStatusCode();
        } catch (Throwable $e) {
            return mb_substr((string) preg_replace('#https?://\S+#i', '[url]', $e->getMessage()), 0, 200);
        }

        return $status >= 200 && $status < 300 ? null : 'http ' . $status;
    }

    /**
     * 외부 공개 주소의 http(s) URL 인지 본다(SSRF 방지). 저장 시와 발송 직전에 모두 쓴다.
     * 사용자 정보(user:pass@)가 있거나, 호스트가 사설·예약·루프백 IP 이거나 그런 IP 로 풀리면 거부한다.
     * 풀리지 않는 호스트는 어차피 발송이 실패하므로 막지 않는다.
     */
    public static function isSafeUrl(string $url): bool
    {
        $parts = parse_url($url);

        if (! is_array($parts) || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
                               || ($parts['host'] ?? '') === '' || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        $host = trim($parts['host'], '[]');
        $ips  = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : (gethostbynamel($host) ?: []);

        foreach ($ips as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                return false;
            }
        }

        return true;
    }
}
