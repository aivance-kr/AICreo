<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Libraries\BrevoMailer;
use CodeIgniter\HTTP\CURLRequest;
use CodeIgniter\HTTP\Response;
use CodeIgniter\Test\CIUnitTestCase;
use Config\App;
use RuntimeException;

/**
 * @internal
 */
final class BrevoMailerTest extends CIUnitTestCase
{
    public function testDisabledWithoutApiKey(): void
    {
        $this->assertFalse((new BrevoMailer(''))->isEnabled());
        $this->assertTrue((new BrevoMailer('key'))->isEnabled());
    }

    public function testSendPostsPayloadWithApiKey(): void
    {
        $client = $this->createMock(CURLRequest::class);
        $client->expects($this->once())->method('request')->with(
            'POST',
            'https://api.brevo.com/v3/smtp/email',
            $this->callback(static fn (array $o): bool => $o['headers']['api-key'] === 'key'
                && $o['json']['sender'] === ['email' => 'from@example.com', 'name' => 'Site']
                && $o['json']['to'] === [['email' => 'to@example.com']]
                && $o['json']['htmlContent'] === '<p>hi</p>'
                && $o['json']['headers'] === ['List-Unsubscribe' => '<u>']),
        )->willReturn((new Response(new App()))->setStatusCode(201));

        $this->assertTrue((new BrevoMailer('key', $client))->send('from@example.com', 'Site', 'to@example.com', 'S', '<p>hi</p>', true, ['List-Unsubscribe' => '<u>']));
    }

    public function testRejectedRequestReturnsFalse(): void
    {
        $client = $this->createMock(CURLRequest::class);
        $client->method('request')->willReturn((new Response(new App()))->setStatusCode(401));

        $this->assertFalse((new BrevoMailer('key', $client))->send('from@example.com', 'Site', 'to@example.com', 'S', 'body', false));
    }

    public function testTransportErrorReturnsFalse(): void
    {
        $client = $this->createMock(CURLRequest::class);
        $client->method('request')->willThrowException(new RuntimeException('timeout'));

        $this->assertFalse((new BrevoMailer('key', $client))->send('from@example.com', 'Site', 'to@example.com', 'S', 'body', false));
    }
}
