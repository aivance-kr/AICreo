<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\MediaModel;
use Tests\Support\AdminTestCase;

/**
 * @internal
 */
final class MediaTest extends AdminTestCase
{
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
}
