<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Filters\SecurityHeadersFilter;
use CodeIgniter\Config\Services;
use CodeIgniter\HTTP\Response;
use Config\App;
use Config\Cookie;
use Tests\Support\FeatureTestCase;

/**
 * 보안 응답 헤더와 HTTPS 쿠키.
 *
 * @internal
 */
final class SecurityHeadersTest extends FeatureTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Services::resetSingle('response'); // 앞선 테스트 화면이 정한 헤더가 남지 않게 한다
    }

    protected function tearDown(): void
    {
        service('superglobals')->unsetServer('HTTPS');
        Services::resetSingle('request');
        parent::tearDown();
    }

    public function testPagesCarrySecurityHeaders(): void
    {
        $response = $this->get('auth/login')->response();

        $this->assertSame('nosniff', $response->getHeaderLine('X-Content-Type-Options'));
        $this->assertSame('SAMEORIGIN', $response->getHeaderLine('X-Frame-Options'));
        $this->assertSame("frame-ancestors 'self'; base-uri 'self'", $response->getHeaderLine('Content-Security-Policy'));
        $this->assertSame('strict-origin-when-cross-origin', $response->getHeaderLine('Referrer-Policy'));
        $this->assertFalse($response->hasHeader('Strict-Transport-Security'));
    }

    public function testHstsIsSentOnlyOverHttps(): void
    {
        service('superglobals')->setServer('HTTPS', 'on');

        $response = (new SecurityHeadersFilter())->after(Services::incomingrequest(null, false), new Response(config(App::class)));

        $this->assertSame('max-age=15552000', $response->getHeaderLine('Strict-Transport-Security'));
    }

    public function testStricterReferrerPolicyOfThePageIsKept(): void
    {
        $response = (new Response(config(App::class)))->setHeader('Referrer-Policy', 'no-referrer');

        $response = (new SecurityHeadersFilter())->after(Services::incomingrequest(null, false), $response);

        $this->assertSame('no-referrer', $response->getHeaderLine('Referrer-Policy'));
    }

    public function testCookiesAreSecureOnlyOverHttps(): void
    {
        Services::injectMock('request', Services::incomingrequest(null, false));
        $this->assertFalse((new Cookie())->secure);

        service('superglobals')->setServer('HTTPS', 'on');
        $this->assertTrue((new Cookie())->secure);
    }
}
