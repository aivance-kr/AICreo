<?php

declare(strict_types=1);

namespace Tests\Database;

use App\Libraries\AimagoClient;
use App\Libraries\AimagoImageProcessor;
use App\Libraries\FileUploader;
use App\Libraries\ImageUploader;
use App\Libraries\MediaUploader;
use App\Libraries\Thumbnail;
use CodeIgniter\HTTP\Files\UploadedFile;
use Config\Aimago;
use Tests\Support\DatabaseTestCase;

/**
 * aimago 를 켠 업로드(미디어·배너/팝업·게시글 첨부): 스테이징 → 호출 → DB 저장 → 스테이징 삭제.
 * aimago 는 전송 대체로 흉내 낸다 (실제 인스턴스 호출은 Tests\Feature\AimagoLiveTest).
 *
 * @internal
 */
final class AimagoUploadTest extends DatabaseTestCase
{
    private string $staging;

    /**
     * @var list<array<string, mixed>>
     */
    private array $requests = [];

    /**
     * @var list<string> 테스트가 만든 결과 파일 (정리용)
     */
    private array $created = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->staging = WRITEPATH . 'aimago-staging-test-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        foreach ($this->created as $path) {
            if (is_file($path)) {
                unlink($path);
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

    /**
     * @param array{status: int, retry_after: int|null, body: string}|null $fixed 고정 응답 (null 이면 결과 파일을 만들고 성공)
     */
    private function processor(?array $fixed = null): AimagoImageProcessor
    {
        $config              = new Aimago();
        $config->apiKey      = str_repeat('k', 32);
        $config->stagingPath = $this->staging;

        $client = new AimagoClient(
            $config,
            function (string $json) use ($fixed): array {
                $request          = json_decode($json, true);
                $this->requests[] = $request;
                $this->assertFileExists($request['src_path'], '호출 시점에 스테이징 원본이 있어야 한다');

                return $fixed ?? $this->fakeProcess($request);
            },
            static function (): void {},
        );

        return new AimagoImageProcessor($client);
    }

    /**
     * @param array{status: int, retry_after: int|null, body: string}|null $fixed
     */
    private function uploader(?array $fixed = null): MediaUploader
    {
        return new MediaUploader($this->processor($fixed));
    }

    /**
     * @param array<string, mixed> $request
     *
     * @return array{status: int, retry_after: int|null, body: string}
     */
    private function fakeProcess(array $request): array
    {
        $results = [];

        foreach ($request['targets'] as $target) {
            if (! is_dir(dirname($target['dest_path']))) {
                mkdir(dirname($target['dest_path']), 0775, true);
            }
            file_put_contents($target['dest_path'], 'processed');
            $this->created[] = $target['dest_path'];
            $results[]       = ['key' => $target['key'], 'dest_path' => $target['dest_path'], 'format' => 'png', 'width' => 10, 'height' => 10, 'file_size' => 1234];
        }

        return ['status' => 200, 'retry_after' => null, 'body' => json_encode([
            'status' => 'success',
            'data'   => ['request_id' => $request['request_id'], 'results' => $results],
        ])];
    }

    private function file(string $ext, int $width, int $height): UploadedFile
    {
        $mock = $this->createMock(UploadedFile::class);
        $mock->method('getClientExtension')->willReturn($ext);
        $mock->method('getSize')->willReturn(2048);
        $mock->method('getName')->willReturn('photo.' . $ext);
        $mock->method('getClientMimeType')->willReturn('image/' . $ext);
        $mock->method('getMimeType')->willReturn($ext === 'jpg' ? 'image/jpeg' : 'image/' . $ext);
        $mock->method('isValid')->willReturn(true);
        $mock->method('getError')->willReturn(UPLOAD_ERR_OK);
        $mock->method('move')->willReturnCallback(static function (string $dir, string $name) use ($width, $height): bool {
            $image = imagecreatetruecolor($width, $height);
            imagepng($image, $dir . '/' . $name);

            return true;
        });

        return $mock;
    }

    public function testProcessesThroughAimagoAndStoresResult(): void
    {
        $result = $this->uploader()->upload($this->file('png', 800, 600), '대체');

        $this->assertTrue($result['success']);
        $request = $this->requests[0];
        $this->assertMatchesRegularExpression('/^media_[0-9a-f]{32}$/', $request['request_id']);
        $this->assertTrue($request['create_dirs']);
        $this->assertSame(['original', 'thumb'], array_column($request['targets'], 'key'));

        $relative = ltrim($result['path'], '/');
        $this->assertSame(FCPATH . Thumbnail::pathFor($relative), $request['targets'][1]['dest_path']);
        $this->assertSame([], glob($this->staging . '/*'), '처리 후 스테이징 원본은 지운다');

        $row = $this->db->table('media')->where('id', $result['id'])->get()->getRowArray();
        $this->assertSame($relative, $row['file_path']);
        $this->assertSame(substr($request['request_id'], 6) . '.png', $row['stored_name']);
        $this->assertSame(1234, (int) $row['file_size']);
        $this->assertSame('image/png', $row['mime_type']);
    }

    public function testSmallImageSkipsThumbnail(): void
    {
        $this->uploader()->upload($this->file('png', 300, 200));

        $this->assertSame(['original'], array_column($this->requests[0]['targets'], 'key'));
    }

    public function testBusyFailureCleansStagingAndSavesNothing(): void
    {
        $before = $this->db->table('media')->countAllResults();
        $busy   = ['status' => 503, 'retry_after' => 1, 'body' => json_encode(['status' => 'error', 'code' => 'SERVER_BUSY', 'message' => '', 'details' => []])];

        $result = $this->uploader($busy)->upload($this->file('jpg', 800, 600));

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('다시 업로드', $result['error']);
        $this->assertCount(2, $this->requests, '503 은 1회 재시도');
        $this->assertSame([], glob($this->staging . '/*'));
        $this->assertSame($before, $this->db->table('media')->countAllResults());
    }

    public function testGifSkipsAimago(): void
    {
        $uploader = $this->uploader();
        $mock     = $this->createMock(UploadedFile::class);
        $mock->method('getClientExtension')->willReturn('gif');
        $mock->method('getSize')->willReturn(10);
        $mock->method('getName')->willReturn('a.gif');
        $mock->method('getClientMimeType')->willReturn('image/gif');
        $mock->method('move')->willReturnCallback(function (string $dir, string $name): bool {
            file_put_contents($dir . '/' . $name, 'GIF89a');
            $this->created[] = $dir . '/' . $name;

            return true;
        });

        $this->assertTrue($uploader->upload($mock)['success']);
        $this->assertSame([], $this->requests);
    }

    public function testBannerImageGoesThroughAimago(): void
    {
        $result = (new ImageUploader('banners', $this->processor()))->upload($this->file('jpg', 800, 600));

        $this->assertTrue($result['success']);
        $this->assertMatchesRegularExpression('#^uploads/banners/\d{4}/\d{2}/[0-9a-f]{32}\.jpg$#', $result['path']);
        $this->assertSame('banners_' . pathinfo($result['path'], PATHINFO_FILENAME), $this->requests[0]['request_id']);
        $this->assertSame(FCPATH . $result['path'], $this->requests[0]['targets'][0]['dest_path']);
        $this->assertSame([], glob($this->staging . '/*'));
    }

    public function testBannerFailureReturnsError(): void
    {
        $failed = ['status' => 422, 'retry_after' => null, 'body' => json_encode(['status' => 'error', 'code' => 'DECODE_FAILED', 'message' => '', 'details' => []])];

        $result = (new ImageUploader('popups', $this->processor($failed)))->upload($this->file('png', 800, 600));

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('손상된 이미지', $result['error']);
        $this->assertSame([], glob($this->staging . '/*'));
    }

    public function testPostImageAttachmentGoesThroughAimago(): void
    {
        $upload = (new FileUploader($this->processor()))->savePostFiles(987654, [$this->file('png', 800, 600)]);

        $this->assertSame(['saved' => 1, 'errors' => []], $upload);
        $row = $this->db->table('post_files')->where('post_id', 987654)->get()->getRowArray();
        $this->assertSame('post987654_' . pathinfo($row['stored_name'], PATHINFO_FILENAME), $this->requests[0]['request_id']);
        $this->assertStringStartsWith('uploads/board/images/', $row['file_path']);
        $this->assertSame(1234, (int) $row['file_size']);
        $this->assertSame(1, (int) $row['is_image']);
        $this->assertSame([], glob($this->staging . '/*'));
    }

    public function testPostAttachmentFailureIsReportedAndNotSaved(): void
    {
        $busy   = ['status' => 503, 'retry_after' => 1, 'body' => json_encode(['status' => 'error', 'code' => 'SERVER_BUSY', 'message' => '', 'details' => []])];
        $upload = (new FileUploader($this->processor($busy)))->savePostFiles(987655, [$this->file('jpg', 800, 600)]);

        $this->assertSame(0, $upload['saved']);
        $this->assertStringContainsString('photo.jpg', $upload['errors'][0]);
        $this->assertSame(0, $this->db->table('post_files')->where('post_id', 987655)->countAllResults());
    }
}
