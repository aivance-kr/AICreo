<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Libraries\AimagoClient;
use App\Libraries\AimagoImageProcessor;
use App\Libraries\EditorImageUploader;
use App\Libraries\Thumbnail;
use CodeIgniter\HTTP\Files\UploadedFile;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Aimago;

/**
 * 에디터 본문 이미지 업로드: 원본 + 썸네일을 만들고 본문용 주소로 썸네일(없으면 원본)을 돌려준다.
 * move() 는 move_uploaded_file 기반이라 stub 으로 실제 이미지를 대상 경로에 만든다.
 *
 * @internal
 */
final class EditorImageUploaderTest extends CIUnitTestCase
{
    /**
     * @var list<string> 테스트가 만든 파일 (정리용 — 공용 업로드 폴더라 디렉터리는 지우지 않는다)
     */
    private array $created = [];

    private string $staging;

    /**
     * @var list<array<string, mixed>>
     */
    private array $requests = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->staging = WRITEPATH . 'aimago-staging-editor-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        foreach ($this->created as $path) {
            foreach ([FCPATH . $path, FCPATH . Thumbnail::pathFor($path), FCPATH . Thumbnail::displayPathFor($path)] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
        }

        foreach (glob($this->staging . '/*') ?: [] as $path) {
            unlink($path);
        }
        if (is_dir($this->staging)) {
            rmdir($this->staging);
        }
        parent::tearDown();
    }

    private function file(string $ext, string $mime, int $width, int $height, int $size = 2048): UploadedFile
    {
        $mock = $this->createMock(UploadedFile::class);
        $mock->method('getClientExtension')->willReturn($ext);
        $mock->method('getMimeType')->willReturn($mime);
        $mock->method('getSize')->willReturn($size);
        $mock->method('move')->willReturnCallback(function (string $dir, string $name) use ($width, $height): bool {
            $image = imagecreatetruecolor($width, $height);

            // 줄인 사본이 원본보다 작아야 남으므로 압축이 안 되는 노이즈를 채운다
            for ($y = 0; $y < $height; $y++) {
                for ($x = 0; $x < $width; $x++) {
                    imagesetpixel($image, $x, $y, mt_rand(0, 0xFFFFFF));
                }
            }
            imagepng($image, rtrim($dir, '/') . '/' . $name);
            $this->created[] = 'uploads/board/images/' . date('Y/m') . '/' . $name;

            return true;
        });

        return $mock;
    }

    private function aimagoProcessor(): AimagoImageProcessor
    {
        $config              = new Aimago();
        $config->apiKey      = str_repeat('k', 32);
        $config->stagingPath = $this->staging;

        $client = new AimagoClient(
            $config,
            function (string $json): array {
                $request          = json_decode($json, true);
                $this->requests[] = $request;
                $results          = [];

                foreach ($request['targets'] as $target) {
                    if (! is_dir(dirname($target['dest_path']))) {
                        mkdir(dirname($target['dest_path']), 0775, true);
                    }
                    file_put_contents($target['dest_path'], 'processed');
                    $results[] = ['key' => $target['key'], 'dest_path' => $target['dest_path'], 'format' => 'png', 'width' => 10, 'height' => 10, 'file_size' => 9];
                }

                return ['status' => 200, 'retry_after' => null, 'body' => (string) json_encode([
                    'status' => 'success',
                    'data'   => ['request_id' => $request['request_id'], 'results' => $results],
                ])];
            },
            static function (): void {},
        );

        return new AimagoImageProcessor($client);
    }

    /**
     * aimago 를 끈 상태(GD) 업로더 — 테스트 환경 설정과 무관하게 GD 경로를 탄다.
     */
    private function gdUploader(): EditorImageUploader
    {
        $config         = config(Aimago::class);
        $original       = $config->apiKey;
        $config->apiKey = '';
        $uploader       = new EditorImageUploader();
        $config->apiKey = $original;

        return $uploader;
    }

    public function testVeryWideImageReturnsDisplayCopyPath(): void
    {
        $result = $this->gdUploader()->upload($this->file('png', 'image/png', 1600, 1000));

        $this->assertTrue($result['success']);
        $this->assertSame(Thumbnail::displayPathFor($this->created[0]), $result['path']);
        $this->assertSame(Thumbnail::DISPLAY_WIDTH, getimagesize(FCPATH . $result['path'])[0]);
        $this->assertFileExists(FCPATH . $this->created[0], '원본도 남아 있어야 한다');
        $this->assertFileExists(FCPATH . Thumbnail::pathFor($this->created[0]), '목록용 썸네일도 만든다');
    }

    public function testImageUpTo1400WideKeepsOriginalInBody(): void
    {
        $result = $this->gdUploader()->upload($this->file('png', 'image/png', 1000, 600));

        $this->assertTrue($result['success']);
        $this->assertSame($this->created[0], $result['path']);
        $this->assertFileExists(FCPATH . Thumbnail::pathFor($this->created[0]), '긴 변이 400px 를 넘으면 목록용 썸네일은 만든다');
    }

    public function testSmallImageReturnsOriginalPath(): void
    {
        $result = $this->gdUploader()->upload($this->file('png', 'image/png', 200, 100));

        $this->assertTrue($result['success']);
        $this->assertSame($this->created[0], $result['path']);
    }

    public function testGifKeepsOriginalWithoutThumbnail(): void
    {
        $result = $this->gdUploader()->upload($this->file('gif', 'image/gif', 1200, 800));

        $this->assertTrue($result['success']);
        $this->assertSame($this->created[0], $result['path']);
        $this->assertFileDoesNotExist(FCPATH . Thumbnail::pathFor($this->created[0]));
    }

    public function testRejectsMimeMismatch(): void
    {
        $result = $this->gdUploader()->upload($this->file('jpg', 'text/html', 100, 100));

        $this->assertFalse($result['success']);
        $this->assertSame([], $this->created);
    }

    public function testRejectsNonImageExtension(): void
    {
        $result = $this->gdUploader()->upload($this->file('svg', 'image/svg+xml', 100, 100));

        $this->assertFalse($result['success']);
    }

    public function testRejectsOversizedFile(): void
    {
        $result = $this->gdUploader()->upload($this->file('png', 'image/png', 100, 100, EditorImageUploader::MAX_SIZE + 1));

        $this->assertFalse($result['success']);
        $this->assertSame([], $this->created);
    }

    public function testAimagoReturnsDisplayCopyPathAndUsesEditorPrefix(): void
    {
        $result = (new EditorImageUploader($this->aimagoProcessor()))->upload($this->file('png', 'image/png', 1600, 1000));

        $this->assertTrue($result['success']);
        $this->assertCount(1, $this->requests);
        $this->assertStringStartsWith('editor_', $this->requests[0]['request_id']);
        $this->assertSame(['original', 'display', 'thumb'], array_column($this->requests[0]['targets'], 'key'));
        $this->assertSame(Thumbnail::DISPLAY_WIDTH, $this->requests[0]['targets'][1]['width']);

        // 스테이징 이름이 아닌 실제 저장 경로로 원본·썸네일 정리 목록을 맞춘다
        $original      = 'uploads/board/images/' . date('Y/m') . '/' . basename($this->requests[0]['src_path']);
        $this->created = [$original];
        $this->assertSame(Thumbnail::displayPathFor($original), $result['path']);
        $this->assertFileDoesNotExist($this->requests[0]['src_path'], '스테이징 원본은 지워져야 한다');
    }
}
