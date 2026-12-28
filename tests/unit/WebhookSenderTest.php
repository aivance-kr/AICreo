<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Libraries\WebhookSender;
use CodeIgniter\Test\CIUnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

/**
 * @internal
 */
final class WebhookSenderTest extends CIUnitTestCase
{
    public function testSuccessReturnsNullAndSendsTimeoutAndJson(): void
    {
        $seen   = [];
        $sender = new WebhookSender(static function (string $url, array $options) use (&$seen): int {
            $seen = [$url, $options];

            return 204;
        }, static fn (): array => ['8.8.8.8', '2606:4700::1111']);

        $this->assertNull($sender->send('https://hooks.example/x', ['text' => 'hi']));
        $this->assertSame('https://hooks.example/x', $seen[0]);
        $this->assertSame(['text' => 'hi'], $seen[1]['json']);
        $this->assertSame(5, $seen[1]['timeout']);
        $this->assertSame('8.8.8.8', $seen[1]['ip']);
    }

    public function testNon2xxIsFailure(): void
    {
        $sender = new WebhookSender(static fn (): int => 500, static fn (): array => ['8.8.8.8']);

        $this->assertSame('http 500', $sender->send('https://hooks.example/x', []));
    }

    public function testExceptionMessageHasUrlStripped(): void
    {
        $sender = new WebhookSender(static fn (): int => throw new RuntimeException('failed https://hooks.example/SECRET-TOKEN now'), static fn (): array => ['8.8.8.8']);
        $error  = (string) $sender->send('https://hooks.example/SECRET-TOKEN', []);

        $this->assertStringNotContainsString('SECRET-TOKEN', $error);
    }

    public function testRejectsNonHttpUrlWithoutCalling(): void
    {
        $sender = new WebhookSender(static fn (): int => throw new RuntimeException('호출되면 안 됨'));

        $this->assertSame('invalid url', $sender->send('file:///etc/passwd', []));
    }

    #[DataProvider('provideRejectsInternalAndCredentialUrls')]
    public function testRejectsInternalAndCredentialUrls(string $url): void
    {
        $this->assertFalse(WebhookSender::isSafeUrl($url));
        $this->assertSame('invalid url', (new WebhookSender(static fn (): int => 200))->send($url, []));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideRejectsInternalAndCredentialUrls(): iterable
    {
        yield 'loopback' => ['https://127.0.0.1/hook'];

        yield 'private' => ['https://10.0.0.5/hook'];

        yield 'metadata' => ['https://169.254.169.254/latest'];

        yield 'ipv6 loopback' => ['https://[::1]/hook'];

        yield 'userinfo' => ['https://user:pw@8.8.8.8/hook'];

        yield 'http' => ['http://8.8.8.8/hook'];

        yield 'cgnat' => ['https://100.64.0.1/hook'];

        yield 'multicast' => ['https://224.0.0.1/hook'];

        yield 'ipv4-mapped ipv6' => ['https://[::ffff:10.0.0.1]/hook'];

        yield 'nat64' => ['https://[64:ff9b::7f00:1]/hook'];

        yield '6to4' => ['https://[2002:7f00:1::]/hook'];

        yield 'encoded host' => ['https://%31%32%37.0.0.1/hook'];

        yield 'no host' => ['https:///hook'];
    }

    public function testAcceptsPublicIpUrl(): void
    {
        $this->assertTrue(WebhookSender::isSafeUrl('https://8.8.8.8/hook'));
    }

    public function testRejectsHostWhenAnyResolvedAddressIsInternalOrNoneResolves(): void
    {
        foreach ([['8.8.8.8', 'fd00::1'], ['fd00::1'], ['8.8.8.8', '10.0.0.1'], []] as $ips) {
            $this->assertFalse(WebhookSender::isSafeUrl('https://hooks.example/x', static fn (): array => $ips));
        }

        $this->assertTrue(WebhookSender::isSafeUrl('https://hooks.example/x', static fn (): array => ['2606:4700::1111']));
    }

    public function testConnectsToCheckedAddressInsteadOfResolvingAgain(): void
    {
        $post = self::getPrivateMethodInvoker(new WebhookSender(), 'post');

        // .invalid 는 풀리지 않으므로, 이름 조회 오류가 아닌 접속 거부가 나면 고정한 IP 로 간 것이다
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageMatches('/connect/i');
        $post('https://hooks.invalid:1/x', ['json' => [], 'timeout' => 5, 'connect_timeout' => 3, 'ip' => '127.0.0.1']);
    }
}
