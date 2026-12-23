<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\BoardModel;
use App\Models\PostFileModel;
use App\Models\PostModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\DownloadResponse;
use CodeIgniter\Test\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\FeatureTestCase;

/**
 * 첨부파일 다운로드는 그 글을 볼 수 있는 사람에게만 허용한다.
 *
 * @internal
 */
final class AttachmentDownloadTest extends FeatureTestCase
{
    private const OWNER_ID = 990001;
    private const OTHER_ID = 990002;

    private string $path = '';
    private int $boardId = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->path = 'uploads/test-' . bin2hex(random_bytes(8)) . '.txt';
        file_put_contents(FCPATH . $this->path, 'attachment');

        foreach ([self::OWNER_ID, self::OTHER_ID] as $id) {
            $this->createMember($id);
        }

        $boards        = new BoardModel();
        $this->boardId = (int) $boards->getBySlug('free')['id'];
        $boards->update($this->boardId, ['read_permission' => 'guest']);
    }

    protected function tearDown(): void
    {
        @unlink(FCPATH . $this->path);
        parent::tearDown();
    }

    public function testGuestDownloadsPublicAttachment(): void
    {
        $fileId = $this->attach();

        $this->assertDownloaded($this->download($fileId));
        $this->assertSame(1, (int) (new PostFileModel())->find($fileId)['download_count']);
    }

    public function testUnknownFileRedirects(): void
    {
        $this->assertRefused($this->download(99999999));
    }

    /**
     * @param array<string, mixed> $post
     */
    #[DataProvider('provideUnavailablePostIsNotFound')]
    public function testUnavailablePostIsNotFound(array $post, bool $trash, bool $boardActive): void
    {
        $fileId = $this->attach($post);
        if ($trash) {
            (new PostModel())->delete((int) (new PostFileModel())->find($fileId)['post_id']);
        }
        (new BoardModel())->update($this->boardId, ['is_active' => (int) $boardActive]);

        $this->expectException(PageNotFoundException::class);
        $this->download($fileId);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, bool, bool}>
     */
    public static function provideUnavailablePostIsNotFound(): iterable
    {
        yield 'hidden post' => [['is_active' => 0], false, true];

        yield 'trashed post' => [[], true, true];

        yield 'inactive board' => [[], false, false];
    }

    public function testBoardReadPermissionApplies(): void
    {
        $fileId = $this->attach();

        (new BoardModel())->update($this->boardId, ['read_permission' => 'member']);
        $this->assertRefused($this->download($fileId));
        $this->assertDownloaded($this->download($fileId, self::OTHER_ID));

        (new BoardModel())->update($this->boardId, ['read_permission' => 'admin']);
        $this->assertRefused($this->download($fileId, self::OTHER_ID));
        $this->assertDownloaded($this->download($fileId, 1, 'admin'));
    }

    public function testSecretAttachmentIsLimitedToAuthorAndAdmin(): void
    {
        $fileId = $this->attach(['is_secret' => 1, 'user_id' => self::OWNER_ID]);

        $this->assertRefused($this->download($fileId));
        $this->assertRefused($this->download($fileId, self::OTHER_ID));
        $this->assertSame(0, (int) (new PostFileModel())->find($fileId)['download_count']);

        $this->assertDownloaded($this->download($fileId, self::OWNER_ID));
        $this->assertDownloaded($this->download($fileId, 1, 'admin'));
    }

    public function testAdminDownloadsHiddenAttachment(): void
    {
        $this->assertDownloaded($this->download($this->attach(['is_active' => 0]), 1, 'admin'));
    }

    /**
     * @param array<string, mixed> $post
     */
    private function attach(array $post = []): int
    {
        $postId = (int) (new PostModel())->insert($post + [
            'board_id'    => $this->boardId,
            'title'       => '첨부 글',
            'content'     => '본문',
            'author_name' => '작성자',
        ], true);

        return (int) (new PostFileModel())->insert([
            'post_id'       => $postId,
            'original_name' => 'a.txt',
            'stored_name'   => basename($this->path),
            'file_path'     => $this->path,
            'file_size'     => 10,
            'mime_type'     => 'text/plain',
            'is_image'      => 0,
        ], true);
    }

    private function download(int $fileId, ?int $userId = null, string $role = 'member'): TestResponse
    {
        $session = $userId === null ? [] : ['user_id' => (string) $userId, 'user_role' => $role, 'user_nickname' => 'u', 'session_version' => 0];

        return $this->withSession($session)->get("board/file/{$fileId}/download");
    }

    private function assertDownloaded(TestResponse $result): void
    {
        $this->assertInstanceOf(DownloadResponse::class, $result->response());
    }

    private function assertRefused(TestResponse $result): void
    {
        $this->assertNotInstanceOf(DownloadResponse::class, $result->response());
        $result->assertRedirect();
    }
}
