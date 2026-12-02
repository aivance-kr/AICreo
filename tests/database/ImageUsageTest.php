<?php

declare(strict_types=1);

namespace Tests\Database;

use App\Libraries\ImageUsage;
use App\Models\BoardModel;
use App\Models\PostModel;
use Tests\Support\DatabaseTestCase;

/**
 * @internal
 */
final class ImageUsageTest extends DatabaseTestCase
{
    private const PATH = 'uploads/media/2026/11/usage-test.jpg';

    private ImageUsage $usage;
    private int $boardId;

    protected function setUp(): void
    {
        parent::setUp();
        cache()->clean();
        $this->usage   = new ImageUsage();
        $this->boardId = (int) (new BoardModel())->getBySlug('notice')['id'];
    }

    private function makePost(string $content): int
    {
        return (int) (new PostModel())->insert([
            'board_id' => $this->boardId, 'title' => '제목', 'content' => $content, 'author_name' => '작성자',
        ]);
    }

    public function testUnusedImageHasNoUsage(): void
    {
        $this->makePost('<p>그림 없음</p>');

        $this->assertSame([], $this->usage->find(self::PATH));
    }

    public function testFindsPostContentWithAnyUrlForm(): void
    {
        $id = $this->makePost('<img src="https://example.com/' . self::PATH . '">');

        $this->assertSame(["글 #{$id} 본문"], $this->usage->find(self::PATH));
    }

    public function testFindsThumbnailReference(): void
    {
        $id = $this->makePost('<img src="/uploads/media/2026/11/thumbs/usage-test.jpg">');

        $this->assertSame(["글 #{$id} 본문"], $this->usage->find(self::PATH));
    }

    public function testFindsDisplayCopyReference(): void
    {
        $id = $this->makePost('<img src="/uploads/media/2026/11/display/usage-test.jpg">');

        $this->assertSame(["글 #{$id} 본문"], $this->usage->find(self::PATH));
    }

    public function testTrashedPostStillCountsAsUsage(): void
    {
        $id = $this->makePost('<img src="/' . self::PATH . '">');
        (new PostModel())->delete($id);

        $this->assertSame(["글 #{$id} 본문 (휴지통)"], $this->usage->find(self::PATH));
    }

    public function testFindsAttachmentBannerPopupSettingAndPage(): void
    {
        $postId = $this->makePost('본문');
        $this->db->table('post_files')->insert([
            'post_id'   => $postId, 'original_name' => 'a.jpg', 'stored_name' => 'usage-test.jpg',
            'file_path' => self::PATH, 'file_size' => 1, 'mime_type' => 'image/jpeg', 'is_image' => 1,
        ]);
        $this->db->table('banners')->insert(['image_path' => self::PATH]);
        $bannerId = (int) $this->db->insertID();
        $this->db->table('popups')->insert(['title' => '팝업', 'image_path' => self::PATH]);
        $popupId = (int) $this->db->insertID();
        $this->db->table('settings')->insert(['group' => 'general', 'key' => 'usage_test_logo', 'value' => self::PATH, 'type' => 'image']);
        $this->db->table('pages')->insert(['slug' => 'usage-test', 'title' => '소개', 'status' => 'published', 'content' => '<img src="/' . self::PATH . '">']);
        $pageId = (int) $this->db->insertID();

        $found = $this->usage->find(self::PATH);

        $this->assertContains("글 #{$postId} 첨부", $found);
        $this->assertContains("배너 #{$bannerId}", $found);
        $this->assertContains("팝업 #{$popupId}", $found);
        $this->assertContains('사이트 설정 (usage_test_logo)', $found);
        $this->assertContains("페이지 #{$pageId}", $found);
    }

    public function testAttachmentOfMissingPostIsNotUsage(): void
    {
        $this->db->table('post_files')->insert([
            'post_id'   => 999999, 'original_name' => 'a.jpg', 'stored_name' => 'usage-test.jpg',
            'file_path' => self::PATH, 'file_size' => 1, 'mime_type' => 'image/jpeg', 'is_image' => 1,
        ]);

        $this->assertSame([], $this->usage->find(self::PATH));
    }
}
