<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Libraries\DemoContent;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Demo;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @internal
 */
final class DemoContentTest extends CIUnitTestCase
{
    protected function tearDown(): void
    {
        config(Demo::class)->enabled = false;
        parent::tearDown();
    }

    #[DataProvider('provideLinkInDemoMode')]
    public function testLinkInDemoMode(?string $url, ?string $expected): void
    {
        config(Demo::class)->enabled = true;

        $this->assertSame($expected, DemoContent::link($url));
    }

    /**
     * @return iterable<string, array{?string, ?string}>
     */
    public static function provideLinkInDemoMode(): iterable
    {
        yield '빈 값' => [null, null];

        yield '내부 경로' => ['/board/free?page=2', '/board/free?page=2'];

        yield '상대 경로' => ['about', 'about'];

        yield '앵커' => ['#', '#'];

        yield '외부 주소' => ['https://example.com/a:b', 'https://example.com/a:b'];

        yield '전화' => ['tel:02-000-0000', 'tel:02-000-0000'];

        yield '스크립트' => ['javascript:alert(1)', null];

        yield '대소문자·앞 공백' => [' JavaScript:alert(1)', null];

        yield '탭으로 끊은 스크립트' => ["java\tscript:alert(1)", null];

        yield 'data 주소' => ['data:text/html,<script>alert(1)</script>', null];
    }

    public function testNothingChangesOutsideDemoMode(): void
    {
        config(Demo::class)->enabled = false;

        $this->assertSame('javascript:void(0)', DemoContent::link('javascript:void(0)'));
        $this->assertSame('<script>1</script>', DemoContent::html('<script>1</script>'));
    }
}
