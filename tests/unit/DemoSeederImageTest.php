<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Database\Seeds\DemoSeeder;
use App\Libraries\OgImageGenerator;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class DemoSeederImageTest extends CIUnitTestCase
{
    public function testExampleImageIsMadeWithoutFont(): void
    {
        $size = getimagesizefromstring(DemoSeeder::exampleImage('예시', null));

        $this->assertIsArray($size);
        $this->assertSame([OgImageGenerator::WIDTH, OgImageGenerator::HEIGHT, 'image/png'], [$size[0], $size[1], $size['mime']]);
    }
}
