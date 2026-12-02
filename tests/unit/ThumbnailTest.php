<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Libraries\Thumbnail;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class ThumbnailTest extends CIUnitTestCase
{
    private const DIR = 'uploads/_thumbtest';

    protected function tearDown(): void
    {
        $base = FCPATH . self::DIR;

        foreach ([...glob($base . '/thumbs/*') ?: [], ...glob($base . '/display/*') ?: [], ...glob($base . '/*') ?: []] as $f) {
            is_file($f) && unlink($f);
        }
        is_dir($base . '/thumbs') && rmdir($base . '/thumbs');
        is_dir($base . '/display') && rmdir($base . '/display');
        is_dir($base) && rmdir($base);

        parent::tearDown();
    }

    private function makeImage(string $name, int $width, int $height): string
    {
        $dir = FCPATH . self::DIR;
        is_dir($dir) || mkdir($dir, 0755, true);

        // 압축이 잘 안 되도록 노이즈를 채워 썸네일이 원본보다 확실히 작게 한다
        $img = imagecreatetruecolor($width, $height);

        for ($i = 0; $i < 300; $i++) {
            imagefilledrectangle($img, random_int(0, $width), random_int(0, $height), random_int(0, $width), random_int(0, $height), random_int(0, 0xFFFFFF));
        }
        imagejpeg($img, $dir . '/' . $name, 95);

        return self::DIR . '/' . $name;
    }

    public function testPathForPutsThumbInThumbsFolder(): void
    {
        $this->assertSame('uploads/a/2026/10/thumbs/x.jpg', Thumbnail::pathFor('uploads/a/2026/10/x.jpg'));
        $this->assertTrue(Thumbnail::isThumbPath('uploads/a/thumbs/x.jpg'));
        $this->assertFalse(Thumbnail::isThumbPath('uploads/a/x.jpg'));
    }

    public function testLargeImageGetsThumbnailAndResolveReturnsIt(): void
    {
        $rel = $this->makeImage('big.jpg', 1200, 800);

        $this->assertTrue(Thumbnail::create($rel));
        $this->assertSame(Thumbnail::pathFor($rel), Thumbnail::resolve($rel));

        [$w, $h] = getimagesize(FCPATH . Thumbnail::pathFor($rel));
        $this->assertSame(Thumbnail::MAX_EDGE, $w);
        $this->assertSame(267, $h);
    }

    public function testSmallImageKeepsOriginal(): void
    {
        $rel = $this->makeImage('small.jpg', 300, 200);

        $this->assertFalse(Thumbnail::create($rel));
        $this->assertSame($rel, Thumbnail::resolve($rel));
    }

    public function testRemoveDeletesThumbnail(): void
    {
        $rel = $this->makeImage('rm.jpg', 1000, 1000);
        Thumbnail::create($rel);
        Thumbnail::remove($rel);

        $this->assertSame($rel, Thumbnail::resolve($rel));
    }

    public function testUnsupportedExtensionIsIgnored(): void
    {
        $this->assertFalse(Thumbnail::create('uploads/none/anim.gif'));
        $this->assertFalse(Thumbnail::supports('uploads/logo.svg'));
    }

    public function testContentThumbUrlSwapsLocalUploadsOnly(): void
    {
        $rel = $this->makeImage('c.jpg', 1000, 700);
        Thumbnail::create($rel);

        $thumb = '/' . self::DIR . '/thumbs/c.jpg';
        $this->assertSame($thumb, content_thumb_url('/' . $rel));
        $this->assertSame('../../' . self::DIR . '/thumbs/c.jpg', content_thumb_url('../../' . $rel));
        $this->assertSame('/' . self::DIR . '/none.jpg', content_thumb_url('/' . self::DIR . '/none.jpg'));
        $this->assertSame('https://other.example/' . $rel, content_thumb_url('https://other.example/' . $rel));
        $this->assertSame('/' . $rel . '?v=1', content_thumb_url('/' . $rel . '?v=1'));
    }

    public function testDisplayCopyIsLimitedToDisplayWidth(): void
    {
        // 세로로 긴 이미지도 가로 기준으로 줄인다
        $rel = $this->makeImage('tall.jpg', 2800, 2000);

        $this->assertTrue(Thumbnail::createDisplay($rel));
        $this->assertSame(Thumbnail::displayPathFor($rel), Thumbnail::resolveDisplay($rel));
        [$w, $h] = getimagesize(FCPATH . Thumbnail::displayPathFor($rel));
        $this->assertSame(Thumbnail::DISPLAY_WIDTH, $w);
        $this->assertSame(1000, $h);  // 2800x2000 → 1400x1000
    }

    public function testNarrowImageHasNoDisplayCopy(): void
    {
        $rel = $this->makeImage('narrow.jpg', 1000, 1200);

        $this->assertFalse(Thumbnail::createDisplay($rel));
        $this->assertSame($rel, Thumbnail::resolveDisplay($rel));
    }

    public function testRemoveDeletesDisplayCopy(): void
    {
        $rel = $this->makeImage('rmd.jpg', 1800, 1000);
        Thumbnail::createDisplay($rel);
        Thumbnail::remove($rel);

        $this->assertSame($rel, Thumbnail::resolveDisplay($rel));
    }

    public function testContentThumbUrlMapsDisplayCopyToThumbnail(): void
    {
        $rel = $this->makeImage('d.jpg', 1800, 1000);
        Thumbnail::createDisplay($rel);
        Thumbnail::create($rel);

        $this->assertSame('/' . self::DIR . '/thumbs/d.jpg', content_thumb_url('/' . Thumbnail::displayPathFor($rel)));
    }

    public function testDisplayCopyCountsAsDerivedPath(): void
    {
        $this->assertTrue(Thumbnail::isThumbPath('uploads/board/images/2026/12/display/a.png'));
        $this->assertTrue(Thumbnail::isThumbPath('uploads/board/images/2026/12/thumbs/a.png'));
        $this->assertFalse(Thumbnail::isThumbPath('uploads/board/images/2026/12/a.png'));
    }

    public function testHugeDimensionsAreNotDecoded(): void
    {
        // 헤더만 있는 PNG(20000×20000) — 디코딩하면 메모리가 바닥난다
        $dir = FCPATH . self::DIR;
        is_dir($dir) || mkdir($dir, 0755, true);
        $ihdr = pack('NNCCCCC', 20000, 20000, 8, 2, 0, 0, 0);
        $png  = "\x89PNG\r\n\x1a\n" . pack('N', 13) . 'IHDR' . $ihdr . pack('N', crc32('IHDR' . $ihdr));
        file_put_contents($dir . '/bomb.png', $png);
        $rel = self::DIR . '/bomb.png';

        $this->assertFalse(Thumbnail::create($rel));
        $this->assertFalse(Thumbnail::createDisplay($rel));
        $this->assertSame($rel, Thumbnail::resolveDisplay($rel));
    }
}
