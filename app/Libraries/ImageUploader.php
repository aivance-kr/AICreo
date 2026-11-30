<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Exceptions\AimagoException;
use CodeIgniter\HTTP\Files\UploadedFile;

class ImageUploader
{
    private const ALLOWED       = ['jpg', 'jpeg', 'png', 'gif'];
    private const ALLOWED_MIMES = ['image/jpeg', 'image/png', 'image/gif'];
    private const MAX_SIZE      = 2 * 1024 * 1024; // 2MB

    private readonly ?AimagoImageProcessor $aimago;

    /**
     * 배너·팝업 이미지. $aimago 를 주지 않으면 설정(aimago.apiKey)이 있을 때만 aimago 로 처리한다.
     */
    public function __construct(private readonly string $folder, ?AimagoImageProcessor $aimago = null)
    {
        $this->aimago = $aimago ?? AimagoImageProcessor::fromConfig();
    }

    /**
     * @return array{success: bool, path?: string, error?: string}
     */
    public function upload(UploadedFile $file): array
    {
        $ext  = strtolower($file->getClientExtension());
        $mime = $file->getMimeType();

        if (! in_array($mime, self::ALLOWED_MIMES, true) || ! in_array($ext, self::ALLOWED, true)) {
            return ['success' => false, 'error' => 'jpg, jpeg, png, gif 파일만 업로드 가능합니다.'];
        }
        if ($file->getSize() > self::MAX_SIZE) {
            return ['success' => false, 'error' => '파일 크기는 2MB 이하여야 합니다.'];
        }

        $subDir       = date('Y/m');
        $storedName   = bin2hex(random_bytes(16)) . '.' . $ext;
        $relativePath = "uploads/{$this->folder}/{$subDir}/{$storedName}";

        if ($this->aimago !== null && $this->aimago->supports($ext)) {
            try {
                // DB 저장은 컨트롤러가 이 경로로 한다
                $this->aimago->process($file, $relativePath, $this->requestPrefix(), static fn (): null => null);
            } catch (AimagoException $e) {
                return ['success' => false, 'error' => AimagoImageProcessor::errorMessage($e)];
            }

            return ['success' => true, 'path' => $relativePath];
        }

        $uploadPath = FCPATH . "uploads/{$this->folder}/{$subDir}";
        if (! is_dir($uploadPath)) {
            mkdir($uploadPath, 0755, true);
        }

        $file->move($uploadPath, $storedName);
        Thumbnail::create($relativePath);

        return ['success' => true, 'path' => $relativePath];
    }

    /**
     * request_id 접두어 — aimago 규칙([A-Za-z0-9_-])에 맞춘 폴더 이름 (banners, popups)
     */
    private function requestPrefix(): string
    {
        return (string) preg_replace('/[^A-Za-z0-9_-]/', '-', $this->folder);
    }
}
