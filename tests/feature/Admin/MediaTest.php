<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\BoardModel;
use App\Models\MediaModel;
use App\Models\PostModel;
use Tests\Support\AdminTestCase;

/**
 * @internal
 */
final class MediaTest extends AdminTestCase
{
    private const BOARD_DIR = 'uploads/board/images/zz-media-test';

    private function makeMedia(): int
    {
        return (int) (new MediaModel())->insert([
            'original_name' => 'photo.jpg',
            'stored_name'   => 'abc123.jpg',
            'file_path'     => 'uploads/media/abc123.jpg',
            'file_size'     => 1024,
            'mime_type'     => 'image/jpeg',
            'alt'           => '',
        ]);
    }

    public function testIndexLoads(): void
    {
        $this->withSession($this->adminSession)->get('admin/media')->assertStatus(200);
    }

    public function testPickerListReturnsJsonItems(): void
    {
        $id = $this->makeMedia();

        $result = $this->withSession($this->adminSession)->get('admin/media/list');

        $result->assertStatus(200);
        $result->assertJSONFragment([
            'currentPage' => 1,
            'items'       => [
                ['id' => $id, 'path' => 'uploads/media/abc123.jpg', 'name' => 'photo.jpg', 'alt' => ''],
            ],
        ]);
    }

    public function testVideoIsPlayableInLibraryButHiddenFromImagePicker(): void
    {
        $imageId = $this->makeMedia();
        (new MediaModel())->insert([
            'original_name' => 'clip.mp4',
            'stored_name'   => 'clip123.mp4',
            'file_path'     => 'uploads/media/clip123.mp4',
            'file_size'     => 2048,
            'mime_type'     => 'video/mp4',
            'alt'           => '',
        ]);

        $body = (string) $this->withSession($this->adminSession)->get('admin/media')->getBody();
        $this->assertStringContainsString('<video src="/uploads/media/clip123.mp4"', $body);
        $this->assertStringNotContainsString('<img loading="lazy" src="/uploads/media/clip123.mp4"', $body);

        $list = json_decode((string) $this->withSession($this->adminSession)->get('admin/media/list')->getJSON(), true);
        $this->assertSame([$imageId], array_map(intval(...), array_column($list['items'], 'id')));
        $this->assertSame(1, $list['totalPages']);
    }

    public function testUploadWithoutFileReturnsError(): void
    {
        $result = $this->withSession($this->adminSession)->post('admin/media/upload');

        $result->assertStatus(200);
        $result->assertJSONFragment(['success' => false, 'error' => '파일 없음']);
    }

    public function testUpdateAltChangesAltText(): void
    {
        $id = $this->makeMedia();

        $result = $this->withSession($this->adminSession)->post("admin/media/{$id}/alt", [
            'alt' => '대체 텍스트',
        ]);

        $result->assertStatus(200);
        $result->assertJSONFragment(['success' => true]);
        $this->assertSame('대체 텍스트', (new MediaModel())->find($id)['alt']);
    }

    public function testAdminDeletesMedia(): void
    {
        $id = $this->makeMedia();

        $result = $this->withSession($this->adminSession)->post("admin/media/{$id}/delete");

        $result->assertRedirectTo('/admin/media');
        $this->assertNull((new MediaModel())->find($id));
    }

    public function testDeleteKeepsRowWhenFileCannotBeRemoved(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('root 는 디렉터리 권한을 무시한다');
        }
        $dir = FCPATH . 'uploads/_mediadeletetest';
        is_dir($dir) || mkdir($dir, 0755, true);
        file_put_contents($dir . '/locked.png', 'x');
        chmod($dir, 0555);

        $id = (int) (new MediaModel())->insert([
            'original_name' => 'locked.png',
            'stored_name'   => 'locked.png',
            'file_path'     => 'uploads/_mediadeletetest/locked.png',
            'file_size'     => 1,
            'mime_type'     => 'image/png',
            'alt'           => '',
        ]);

        try {
            $result = $this->withSession($this->adminSession)->post("admin/media/{$id}/delete");

            $result->assertRedirectTo('/admin/media');
            $result->assertSessionHas('error');
            $this->assertNotNull((new MediaModel())->find($id));
        } finally {
            chmod($dir, 0755);
            unlink($dir . '/locked.png');
            rmdir($dir);
        }
    }

    public function testDeleteIsBlockedWhenMediaIsUsed(): void
    {
        $id = $this->makeMedia();
        $this->db->table('banners')->insert(['image_path' => 'uploads/media/abc123.jpg']);

        $result = $this->withSession($this->adminSession)->post("admin/media/{$id}/delete");

        $result->assertRedirectTo('/admin/media');
        $result->assertSessionHas('error');
        $this->assertNotNull((new MediaModel())->find($id));
    }

    private function makeBoardImage(string $name): string
    {
        $dir = FCPATH . self::BOARD_DIR;
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        file_put_contents($dir . '/' . $name, 'img');

        return self::BOARD_DIR . '/' . $name;
    }

    protected function tearDown(): void
    {
        $dir = FCPATH . self::BOARD_DIR;
        if (is_dir($dir)) {
            array_map('unlink', glob($dir . '/*') ?: []);
            rmdir($dir);
        }
        parent::tearDown();
    }

    public function testBoardTabListsBoardImages(): void
    {
        $this->makeBoardImage('zz-board-listed.jpg');

        $result = $this->withSession($this->adminSession)->get('admin/media?source=board');

        $result->assertStatus(200);
        $result->assertSee('zz-board-listed.jpg');
    }

    public function testBoardTabListsAndDeletesVideo(): void
    {
        $path = $this->makeBoardImage('zz-board-clip.mp4');

        $body = (string) $this->withSession($this->adminSession)->get('admin/media?source=board')->getBody();
        $this->assertStringContainsString('<video src="/' . $path . '"', $body);

        $this->withSession($this->adminSession)->post('admin/media/board/delete', ['path' => $path])->assertSessionHas('success');
        $this->assertFileDoesNotExist(FCPATH . $path);
    }

    public function testBoardVideoDeleteIsBlockedWhenUsedInPost(): void
    {
        $path    = $this->makeBoardImage('zz-board-clip-used.mp4');
        $boardId = (int) (new BoardModel())->getBySlug('notice')['id'];
        (new PostModel())->insert([
            'board_id' => $boardId, 'title' => '제목', 'content' => '<video controls src="/' . $path . '"></video>', 'author_name' => '작성자',
        ]);

        $this->withSession($this->adminSession)->post('admin/media/board/delete', ['path' => $path])->assertSessionHas('error');
        $this->assertFileExists(FCPATH . $path);
    }

    public function testBoardImageDeleteRemovesUnusedFile(): void
    {
        $path = $this->makeBoardImage('zz-board-unused.jpg');

        $result = $this->withSession($this->adminSession)->post('admin/media/board/delete', ['path' => $path]);

        $result->assertRedirectTo('/admin/media?source=board');
        $result->assertSessionHas('success');
        $this->assertFileDoesNotExist(FCPATH . $path);
    }

    public function testBoardImageDeleteIsBlockedWhenUsedInPost(): void
    {
        $path    = $this->makeBoardImage('zz-board-used.jpg');
        $boardId = (int) (new BoardModel())->getBySlug('notice')['id'];
        (new PostModel())->insert([
            'board_id' => $boardId, 'title' => '제목', 'content' => '<img src="/' . $path . '">', 'author_name' => '작성자',
        ]);

        $result = $this->withSession($this->adminSession)->post('admin/media/board/delete', ['path' => $path]);

        $result->assertSessionHas('error');
        $this->assertFileExists(FCPATH . $path);
    }

    public function testBoardImageDeleteRejectsPathOutsideBoardImages(): void
    {
        $result = $this->withSession($this->adminSession)->post('admin/media/board/delete', [
            'path' => 'uploads/board/images/../../../index.php',
        ]);

        $result->assertSessionHas('error');
        $this->assertFileExists(FCPATH . 'index.php');
    }
}
