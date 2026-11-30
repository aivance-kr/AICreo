<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Exceptions\AimagoException;
use App\Models\MediaModel;
use CodeIgniter\HTTP\Files\UploadedFile;

class MediaUploader
{
    private const ALLOWED  = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg'];
    private const MAX_SIZE = 5 * 1024 * 1024; // 5MB

    private readonly MediaModel $model;
    private readonly ?AimagoImageProcessor $aimago;

    /**
     * $aimago 를 주지 않으면 설정(aimago.apiKey)이 있을 때만 만든다. 없으면 기존 GD 썸네일 방식이다.
     */
    public function __construct(?AimagoImageProcessor $aimago = null)
    {
        $this->model  = new MediaModel();
        $this->aimago = $aimago ?? AimagoImageProcessor::fromConfig();
    }

    /**
     * @return array<string, mixed>
     */
    public function upload(UploadedFile $file, string $alt = ''): array
    {
        $ext = strtolower($file->getClientExtension());

        if (! in_array($ext, self::ALLOWED, true)) {
            return ['success' => false, 'error' => '이미지 파일만 업로드 가능합니다.'];
        }
        if ($file->getSize() > self::MAX_SIZE) {
            return ['success' => false, 'error' => '파일 크기는 5MB 이하여야 합니다.'];
        }

        $subDir       = date('Y/m');
        $storedName   = bin2hex(random_bytes(16)) . '.' . $ext;
        $relativePath = "uploads/media/{$subDir}/{$storedName}";

        $row = static fn (int $size, string $mime): array => [
            'original_name' => $file->getName(),
            'stored_name'   => $storedName,
            'file_path'     => $relativePath,
            'file_size'     => $size,
            'mime_type'     => $mime,
            'alt'           => $alt,
        ];

        if ($this->aimago !== null && $this->aimago->supports($ext)) {
            try {
                $id = $this->aimago->process(
                    $file,
                    $relativePath,
                    'media',
                    fn (int $size, string $mime): int => (int) $this->model->insert($row($size ?: $file->getSize(), $mime)),
                );
            } catch (AimagoException $e) {
                return ['success' => false, 'error' => AimagoImageProcessor::errorMessage($e)];
            }

            return $this->success($id, $relativePath);
        }

        $uploadPath = FCPATH . "uploads/media/{$subDir}";
        if (! is_dir($uploadPath)) {
            mkdir($uploadPath, 0755, true);
        }

        $file->move($uploadPath, $storedName);
        Thumbnail::create($relativePath);

        $id = (int) $this->model->insert($row($file->getSize(), $file->getClientMimeType()));

        return $this->success($id, $relativePath);
    }

    /**
     * @return array<string, mixed>
     */
    private function success(int $id, string $relativePath): array
    {
        return [
            'success' => true,
            'id'      => $id,
            'path'    => '/' . $relativePath,
            'url'     => base_url($relativePath),
            // TinyMCE의 images_upload_url 응답 계약을 함께 지원한다.
            'location' => base_url($relativePath),
        ];
    }
}
