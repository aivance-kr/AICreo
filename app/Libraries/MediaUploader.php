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
     * $allowVideo 는 미디어 라이브러리 화면만 켠다. 이미지를 고르는 다른 화면(설정·서명·페이지)에 동영상이 들어가지 않게 한다.
     *
     * @return array<string, mixed>
     */
    public function upload(UploadedFile $file, string $alt = '', bool $allowVideo = false): array
    {
        $ext = strtolower($file->getClientExtension());

        if ($allowVideo && $ext === VideoFile::EXTENSION) {
            return $this->uploadVideo($file, $alt);
        }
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
        UploadDir::ensure($uploadPath);

        $file->move($uploadPath, $storedName);
        Thumbnail::create($relativePath);

        $id = (int) $this->model->insert($row($file->getSize(), $file->getClientMimeType()));

        return $this->success($id, $relativePath);
    }

    /**
     * @return array<string, mixed>
     */
    private function uploadVideo(UploadedFile $file, string $alt): array
    {
        if (! VideoFile::isValidType($file)) {
            return ['success' => false, 'error' => 'mp4 동영상만 업로드 가능합니다.'];
        }
        if ($file->getSize() > VideoFile::MAX_SIZE) {
            return ['success' => false, 'error' => '동영상 크기는 10MB 이하여야 합니다.'];
        }

        $dir        = 'uploads/media/' . date('Y/m');
        $storedName = bin2hex(random_bytes(16)) . '.' . VideoFile::EXTENSION;
        $size       = $file->getSize();

        UploadDir::ensure(FCPATH . $dir);
        $file->move(FCPATH . $dir, $storedName);

        $id = (int) $this->model->insert([
            'original_name' => $file->getClientName(),
            'stored_name'   => $storedName,
            'file_path'     => "{$dir}/{$storedName}",
            'file_size'     => $size,
            'mime_type'     => 'video/mp4',
            'alt'           => $alt,
        ]);

        return $this->success($id, "{$dir}/{$storedName}");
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
            // HugeRTE의 images_upload_url 응답 계약을 함께 지원한다.
            'location' => base_url($relativePath),
        ];
    }
}
