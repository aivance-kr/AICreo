<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Libraries\AimagoClient;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Aimago;

/**
 * 테스트용 aimago 인스턴스를 실제로 호출한다. 아래 환경변수가 없으면 건너뛴다.
 *
 *   AIMAGO_TEST_API_KEY  aimago 의 AIMAGO_TOKEN
 *   AIMAGO_TEST_SOCKET   Unix socket 경로 (TCP 면 비우고 AIMAGO_TEST_URL 사용)
 *   AIMAGO_TEST_URL      예: http://127.0.0.1:8090 (기본 http://localhost)
 *   AIMAGO_TEST_ROOT     aimago 의 SRC_ROOTS·DEST_ROOTS 에 모두 든 쓰기 가능한 디렉터리
 *
 * @internal
 */
final class AimagoLiveTest extends CIUnitTestCase
{
    private string $dir = '';

    protected function setUp(): void
    {
        parent::setUp();

        if ((string) getenv('AIMAGO_TEST_API_KEY') === '' || (string) getenv('AIMAGO_TEST_ROOT') === '') {
            $this->markTestSkipped('AIMAGO_TEST_API_KEY·AIMAGO_TEST_ROOT 가 없어 실제 aimago 호출을 건너뜁니다.');
        }
        $this->dir = rtrim((string) getenv('AIMAGO_TEST_ROOT'), '/') . '/aicreo-live-' . bin2hex(random_bytes(4));
        mkdir($this->dir, 0775, true);
    }

    protected function tearDown(): void
    {
        if ($this->dir !== '' && is_dir($this->dir)) {
            foreach (glob($this->dir . '/*') ?: [] as $path) {
                unlink($path);
            }
            rmdir($this->dir);
        }
        parent::tearDown();
    }

    private function client(): AimagoClient
    {
        $config             = new Aimago();
        $config->apiKey     = (string) getenv('AIMAGO_TEST_API_KEY');
        $config->socketPath = (string) getenv('AIMAGO_TEST_SOCKET');
        $config->baseURL    = (string) (getenv('AIMAGO_TEST_URL') ?: 'http://localhost');

        return new AimagoClient($config);
    }

    public function testProcessesImageIntoTargets(): void
    {
        $src   = $this->dir . '/src.png';
        $image = imagecreatetruecolor(800, 600);
        imagepng($image, $src);

        $data = $this->client()->process([
            'request_id' => 'media_live_' . bin2hex(random_bytes(4)),
            'src_path'   => $src,
            'targets'    => [
                ['key' => 'original', 'dest_path' => $this->dir . '/out.png', 'mode' => 'fit', 'width' => 4000, 'height' => 4000],
                ['key' => 'thumb', 'dest_path' => $this->dir . '/thumb.png', 'mode' => 'fit', 'width' => 400, 'height' => 400],
            ],
        ]);

        $this->assertSame(['original', 'thumb'], array_column($data['results'], 'key'));
        $this->assertSame([400, 300], array_values(array_slice(getimagesize($this->dir . '/thumb.png'), 0, 2)));
        $this->assertFileExists($this->dir . '/out.png');
    }
}
