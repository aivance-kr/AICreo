<?php

declare(strict_types=1);

namespace App\Libraries;

use Closure;
use RuntimeException;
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
     * @param Closure(string, array<string, mixed>): int|null $http     테스트용 HTTP 대체 (url, 옵션 → 상태 코드)
     * @param Closure(string): list<string>|null              $resolver 테스트용 DNS 대체 (호스트 → IP 목록)
     */
    public function __construct(private readonly ?Closure $http = null, private readonly ?Closure $resolver = null)
    {
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function send(string $url, array $payload): ?string
    {
        $ip = self::publicIp($url, $this->resolver);

        if ($ip === null) {
            return 'invalid url';
        }

        $options = [
            'json'            => $payload,
            'timeout'         => self::TIMEOUT,
            'connect_timeout' => self::CONNECT_TIMEOUT,
            'ip'              => $ip,
        ];

        try {
            $status = $this->http !== null ? ($this->http)($url, $options) : $this->post($url, $options);
        } catch (Throwable $e) {
            return mb_substr((string) preg_replace('#https?://\S+#i', '[url]', $e->getMessage()), 0, 200);
        }

        return $status >= 200 && $status < 300 ? null : 'http ' . $status;
    }

    /**
     * 외부 공개 주소의 https URL 인지 본다(SSRF 방지). 설정 저장 시 쓰고, 발송 때도 같은 검사를 거친다.
     *
     * @param Closure(string): list<string>|null $resolver
     */
    public static function isSafeUrl(string $url, ?Closure $resolver = null): bool
    {
        return self::publicIp($url, $resolver) !== null;
    }

    /**
     * URL 을 검사하고 접속할 공개 IP 하나를 돌려준다. 하나라도 어긋나면 null.
     * 사용자 정보(user:pass@)가 있거나, 호스트가 풀리지 않거나, 풀린 IP 중 하나라도 공개 주소가 아니면 거부한다.
     *
     * @param Closure(string): list<string>|null $resolver
     */
    private static function publicIp(string $url, ?Closure $resolver): ?string
    {
        $parts = parse_url($url);

        if (! is_array($parts) || strtolower($parts['scheme'] ?? '') !== 'https'
                               || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        $host = trim($parts['host'] ?? '', '[]');

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            $ips = [$host];
        } elseif (preg_match('/^[a-z0-9._-]+$/i', $host) === 1) {
            $ips = $resolver !== null ? $resolver($host) : self::resolve($host);
        } else {
            return null;
        }

        foreach ($ips as $ip) {
            if (! self::isPublicIp($ip)) {
                return null;
            }
        }

        return $ips[0] ?? null;
    }

    /**
     * IPv6 가 없는 서버에서도 닿도록 IPv4 를 앞에 둔다.
     *
     * @return list<string>
     */
    private static function resolve(string $host): array
    {
        // 조회 실패는 경고가 아니라 빈 목록으로 다룬다
        $aaaa = @dns_get_record($host, DNS_AAAA) ?: [];

        return [...(gethostbynamel($host) ?: []), ...array_column($aaaa, 'ipv6')];
    }

    private static function isPublicIp(string $ip): bool
    {
        // 사설·예약에 더해 CGNAT(100.64.0.0/10, Tailscale)·6to4 도 거른다
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE | FILTER_FLAG_GLOBAL_RANGE) === false) {
            return false;
        }

        $first = ord(((string) inet_pton($ip))[0]);

        // 위 필터가 놓치는 멀티캐스트(IPv4 224/4)와, 2000::/3 밖의 IPv6(NAT64 64:ff9b:: 등)를 막는다
        return str_contains($ip, ':') ? ($first & 0xE0) === 0x20 : $first < 224;
    }

    /**
     * CI4 CURLRequest 는 접속 IP 를 고정할 수 없어 curl 을 직접 쓴다.
     *
     * @param array{json: array<string, mixed>, timeout: int, connect_timeout: int, ip: string} $options
     */
    private function post(string $url, array $options): int
    {
        $ip   = str_contains($options['ip'], ':') ? '[' . $options['ip'] . ']' : $options['ip'];
        $curl = curl_init($url);

        if ($curl === false) {
            throw new RuntimeException('curl init failed');
        }

        curl_setopt_array($curl, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($options['json'], JSON_THROW_ON_ERROR),
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $options['timeout'],
            CURLOPT_CONNECTTIMEOUT => $options['connect_timeout'],
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
            // 리다이렉트로 검사를 우회해 내부 주소로 가지 못하게 한다
            CURLOPT_FOLLOWLOCATION => false,
            // 검사 뒤 DNS 응답이 바뀌어도 검사한 IP 로만 접속한다. 인증서는 원래 호스트로 검증된다
            CURLOPT_CONNECT_TO => ['::' . $ip . ':'],
        ]);

        if (curl_exec($curl) === false) {
            throw new RuntimeException(curl_error($curl));
        }

        return (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    }
}
