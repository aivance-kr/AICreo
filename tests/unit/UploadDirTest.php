<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Libraries\UploadDir;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class UploadDirTest extends CIUnitTestCase
{
    private string $base;

    protected function setUp(): void
    {
        parent::setUp();
        $this->base = WRITEPATH . 'upload-dir-test-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        foreach (['/2026/11', '/2026', ''] as $suffix) {
            if (is_dir($this->base . $suffix)) {
                rmdir($this->base . $suffix);
            }
        }
        parent::tearDown();
    }

    public function testCreatesEveryLevelGroupWritableDespiteUmask(): void
    {
        $old = umask(022);

        try {
            $this->assertTrue(UploadDir::ensure($this->base . '/2026/11'));
        } finally {
            umask($old);
        }

        foreach (['', '/2026', '/2026/11'] as $suffix) {
            $this->assertSame(0775, fileperms($this->base . $suffix) & 0777, $suffix);
        }
    }

    public function testExistingDirectoryIsLeftAlone(): void
    {
        mkdir($this->base, 0700);

        $this->assertTrue(UploadDir::ensure($this->base));
        $this->assertSame(0700, fileperms($this->base) & 0777);
    }
}
