<?php

declare(strict_types=1);

namespace Tests\Database;

use App\Libraries\EditorVideoUploader;
use App\Libraries\MediaUploader;
use App\Libraries\VideoFile;
use App\Models\MediaModel;
use CodeIgniter\HTTP\Files\UploadedFile;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * mp4 업로드 규칙(에디터 본문·미디어 라이브러리). move() 는 move_uploaded_file 기반이라 stub 으로 파일을 만든다.
 *
 * @internal
 */
final class VideoUploadTest extends CIUnitTestCase
{
    use DatabaseTestTrait;

    protected $namespace;

    /**
     * @var list<string>
     */
    private array $created = [];

    protected function tearDown(): void
    {
        foreach ($this->created as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        parent::tearDown();
    }

    private function file(string $ext, string $mime, int $size = 2048): UploadedFile
    {
        $mock = $this->createMock(UploadedFile::class);
        $mock->method('getClientExtension')->willReturn($ext);
        $mock->method('getClientName')->willReturn('clip.' . $ext);
        $mock->method('getMimeType')->willReturn($mime);
        $mock->method('getSize')->willReturn($size);
        $mock->method('move')->willReturnCallback(function (string $dir, string $name): bool {
            $path            = rtrim($dir, '/') . '/' . $name;
            $this->created[] = $path;

            return file_put_contents($path, 'video') !== false;
        });

        return $mock;
    }

    public function testEditorStoresVideoInBoardFolder(): void
    {
        $result = (new EditorVideoUploader())->upload($this->file('MP4', 'video/mp4', VideoFile::MAX_SIZE));

        $this->assertTrue($result['success']);
        $this->assertMatchesRegularExpression('~^uploads/board/images/\d{4}/\d{2}/[0-9a-f]{32}\.mp4$~', $result['path']);
        $this->assertFileExists(FCPATH . $result['path']);
    }

    #[DataProvider('provideRejectsInvalidVideo')]
    public function testRejectsInvalidVideo(string $ext, string $mime, int $size): void
    {
        $this->assertFalse((new EditorVideoUploader())->upload($this->file($ext, $mime, $size))['success']);
        $this->assertFalse((new MediaUploader())->upload($this->file($ext, $mime, $size), '', true)['success']);
        $this->assertSame([], $this->created);
    }

    /**
     * @return array<string, array{string, string, int}>
     */
    public static function provideRejectsInvalidVideo(): iterable
    {
        return [
            '내용이 PHP'   => ['mp4', 'text/x-php', 100],
            '확장자가 PHP' => ['php', 'video/mp4', 100],
            '다른 동영상'  => ['webm', 'video/webm', 100],
            '10MB 초과'    => ['mp4', 'video/mp4', VideoFile::MAX_SIZE + 1],
        ];
    }

    public function testMediaLibraryStoresVideoRow(): void
    {
        $result = (new MediaUploader())->upload($this->file('mp4', 'video/x-m4v'), '설명', true);

        $this->assertTrue($result['success']);
        $row = (new MediaModel())->where('original_name', 'clip.mp4')->orderBy('id', 'DESC')->first();
        $this->assertIsArray($row);
        $this->assertSame('video/mp4', $row['mime_type']);
        $this->assertSame('설명', $row['alt']);
        $this->assertFileExists(FCPATH . $row['file_path']);
    }

    public function testImageOnlyScreensRejectVideo(): void
    {
        $this->assertFalse((new MediaUploader())->upload($this->file('mp4', 'video/mp4'))['success']);
        $this->assertSame([], $this->created);
    }
}
