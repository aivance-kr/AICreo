<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Exceptions\AimagoException;
use CodeIgniter\HTTP\Files\UploadedFile;

/**
 * 글쓰기 에디터(TinyMCE) 본문 이미지 업로드.
 *
 * 원본을 `uploads/board/images/Y/m/` 에 두고 본문 표시용 사본(가로 700px)을 `display/`, 목록용 썸네일(긴 변 400px)을 `thumbs/` 에 만든다.
 * 본문에 넣을 주소로 표시용 사본(가로가 700px 이하라 없으면 원본)을 돌려준다. 원본은 글 보기에서 이미지를 누르면 레이어로 보인다.
 * aimago 설정이 있으면 jpg·png·webp 를 aimago 로 처리하고(EXIF 제거·4000px 축소), 없으면 GD 썸네일 방식이다.
 */
final class EditorImageUploader
{
    public const MAX_SIZE = 10 * 1024 * 1024;

    /**
     * 확장자 → 허용 MIME (서버에서 판별한 값과 비교한다)
     */
    private const EXT_MIME_MAP = [
        'jpg'  => ['image/jpeg', 'image/pjpeg'],
        'jpeg' => ['image/jpeg', 'image/pjpeg'],
        'png'  => ['image/png'],
        'gif'  => ['image/gif'],
        'webp' => ['image/webp'],
    ];

    private readonly ?AimagoImageProcessor $aimago;

    /**
     * $aimago 를 주지 않으면 설정(aimago.apiKey)이 있을 때만 aimago 로 처리한다.
     */
    public function __construct(?AimagoImageProcessor $aimago = null)
    {
        $this->aimago = $aimago ?? AimagoImageProcessor::fromConfig();
    }

    /**
     * @return array{success: false, error: string}|array{success: true, path: string}
     *                                                                                 path 는 본문에 넣을 상대 경로(표시용 사본이 있으면 사본)
     */
    public function upload(UploadedFile $file): array
    {
        $ext = strtolower($file->getClientExtension());
        if (! isset(self::EXT_MIME_MAP[$ext]) || ! in_array($file->getMimeType(), self::EXT_MIME_MAP[$ext], true)) {
            return ['success' => false, 'error' => lang('Board.imageOnly')];
        }

        if ($file->getSize() > self::MAX_SIZE) {
            return ['success' => false, 'error' => lang('Board.fileSizeLimit')];
        }

        $storedName   = bin2hex(random_bytes(16)) . '.' . $ext;
        $relativePath = 'uploads/board/images/' . date('Y/m') . '/' . $storedName;

        if ($this->aimago !== null && $this->aimago->supports($ext)) {
            try {
                $this->aimago->process($file, $relativePath, 'editor', static fn (): null => null, true);
            } catch (AimagoException $e) {
                return ['success' => false, 'error' => AimagoImageProcessor::errorMessage($e)];
            }
        } else {
            UploadDir::ensure(FCPATH . dirname($relativePath));
            $file->move(FCPATH . dirname($relativePath), $storedName);
            Thumbnail::createDisplay($relativePath);
            Thumbnail::create($relativePath);
        }

        return ['success' => true, 'path' => Thumbnail::resolveDisplay($relativePath)];
    }
}
