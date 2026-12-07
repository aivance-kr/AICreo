<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Libraries\UploadFile;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class UploadFileTest extends CIUnitTestCase
{
    private const DIR = 'uploads/_uploadfiletest';

    protected function tearDown(): void
    {
        $base = FCPATH . self::DIR;
        is_dir($base) && chmod($base, 0755);

        foreach ([...glob($base . '/thumbs/*') ?: [], ...glob($base . '/*') ?: []] as $f) {
            is_file($f) && unlink($f);
        }
        is_dir($base . '/thumbs') && rmdir($base . '/thumbs');
        is_dir($base) && rmdir($base);

        parent::tearDown();
    }

    private function makeFile(): string
    {
        $base = FCPATH . self::DIR;
        is_dir($base . '/thumbs') || mkdir($base . '/thumbs', 0755, true);
        file_put_contents($base . '/a.png', 'x');
        file_put_contents($base . '/thumbs/a.png', 'x');

        return self::DIR . '/a.png';
    }

    public function testRemovesOriginalAndThumbnail(): void
    {
        $rel = $this->makeFile();

        $this->assertTrue(UploadFile::remove($rel));
        $this->assertFileDoesNotExist(FCPATH . $rel);
        $this->assertFileDoesNotExist(FCPATH . self::DIR . '/thumbs/a.png');
    }

    public function testMissingFileIsSuccess(): void
    {
        $this->assertTrue(UploadFile::remove(self::DIR . '/none.png'));
        $this->assertTrue(UploadFile::remove(''));
    }

    public function testUnwritableDirectoryReturnsFalseWithoutThrowing(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('root 는 디렉터리 권한을 무시한다');
        }
        $rel = $this->makeFile();
        chmod(FCPATH . self::DIR, 0555);

        $this->assertFalse(UploadFile::remove($rel));
        $this->assertFileExists(FCPATH . $rel);
    }

    public function testRejectsPathOutsideUploads(): void
    {
        $outside = FCPATH . '_outside_uploadfiletest.txt';
        file_put_contents($outside, 'x');

        try {
            $this->assertFalse(UploadFile::remove('uploads/../_outside_uploadfiletest.txt'));
            $this->assertFalse(UploadFile::remove('/etc/hosts'));
            $this->assertFileExists($outside);
        } finally {
            is_file($outside) && unlink($outside);
        }
    }
}
