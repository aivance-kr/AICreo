<?php

declare(strict_types=1);

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * 모든 응답에 보안 헤더를 붙인다. 화면이 직접 정한 값은 덮어쓰지 않는다.
 *
 * CSP 는 다른 사이트의 화면 삽입과 base 변조만 막는다. 스크립트 출처는 제한하지 않는다 —
 * 테마·광고 코드·에디터가 인라인 스크립트와 외부 스크립트를 쓴다.
 */
class SecurityHeadersFilter implements FilterInterface
{
    private const array HEADERS = [
        'X-Content-Type-Options'  => 'nosniff',
        'X-Frame-Options'         => 'SAMEORIGIN',
        'Referrer-Policy'         => 'strict-origin-when-cross-origin',
        'Content-Security-Policy' => "frame-ancestors 'self'; base-uri 'self'",
    ];

    /**
     * 180일. 하위 도메인은 HTTPS 여부를 알 수 없어 포함하지 않는다.
     */
    private const string HSTS = 'max-age=15552000';

    /**
     * 404 등 예외 응답에는 after 필터가 돌지 않으므로 공용 응답에 미리 붙여 둔다.
     *
     * @param mixed|null $arguments
     */
    public function before(RequestInterface $request, $arguments = null)
    {
        $this->apply($request, service('response'));

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return $this->apply($request, $response);
    }

    private function apply(RequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $headers = self::HEADERS;
        if ($request instanceof IncomingRequest && $request->isSecure()) {
            $headers['Strict-Transport-Security'] = self::HSTS;
        }

        foreach ($headers as $name => $value) {
            if (! $response->hasHeader($name)) {
                $response->setHeader($name, $value);
            }
        }

        return $response;
    }
}
