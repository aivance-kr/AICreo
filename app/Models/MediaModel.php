<?php

namespace App\Models;

use App\Libraries\UploadFile;
use App\Libraries\VideoFile;
use CodeIgniter\Model;

class MediaModel extends Model
{
    protected $table         = 'media';
    protected $primaryKey    = 'id';
    protected $useTimestamps = true;
    protected $updatedField  = '';
    protected $allowedFields = [
        'original_name', 'stored_name', 'file_path', 'file_size', 'mime_type', 'alt',
        'wp_attachment_id', 'created_at',
    ];

    /**
     * @return list<array<string, mixed>>
     */
    public function getList(int $limit = 30, int $offset = 0): array
    {
        return $this->orderBy('id', 'DESC')->findAll($limit, $offset);
    }

    /**
     * 다음 조회에서 동영상을 뺀다 (이미지를 고르는 화면용)
     */
    public function imagesOnly(): static
    {
        $this->notLike('file_path', '.' . VideoFile::EXTENSION, 'before');

        return $this;
    }

    public function deleteWithFile(int $id): bool
    {
        $media = $this->find($id);
        if (! $media) {
            return false;
        }

        // 파일을 못 지우면 행을 남긴다 — 지운 것처럼 보이면서 디스크에 고아 파일이 쌓이지 않게
        if (! UploadFile::remove($media['file_path'])) {
            return false;
        }

        return (bool) $this->delete($id);
    }
}
