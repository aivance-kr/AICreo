<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Libraries\AimagoStaging;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class AimagoStagingTest extends CIUnitTestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = WRITEPATH . 'aimago-staging-test-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/{,.}*', GLOB_BRACE) ?: [] as $path) {
            if (is_file($path)) {
                unlink($path);
            } elseif (is_dir($path) && ! in_array(basename($path), ['.', '..'], true)) {
                rmdir($path);
            }
        }
        rmdir($this->dir);
        parent::tearDown();
    }

    public function testRemovesOnlyFilesOlderThanRetention(): void
    {
        $now = time();
        touch($this->dir . '/old.jpg', $now - 25 * 3600);
        touch($this->dir . '/new.jpg', $now - 3600);
        mkdir($this->dir . '/sub');
        touch($this->dir . '/sub', $now - 48 * 3600);

        $this->assertSame(1, AimagoStaging::purge($this->dir, 24, $now));
        $this->assertFileDoesNotExist($this->dir . '/old.jpg');
        $this->assertFileExists($this->dir . '/new.jpg');
        $this->assertDirectoryExists($this->dir . '/sub');
    }

    public function testMissingDirectoryIsNoop(): void
    {
        $this->assertSame(0, AimagoStaging::purge($this->dir . '/none'));
    }
}
