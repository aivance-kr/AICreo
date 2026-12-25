<?php

declare(strict_types=1);

namespace App\Libraries;

use CodeIgniter\HTTP\Files\UploadedFile;

/**
 * 동영상(mp4) 업로드 공통 규칙. 에디터 본문과 관리자 미디어 라이브러리가 함께 쓴다.
 */
final class VideoFile
{
    public const EXTENSION = 'mp4';

    /**
     * 운영 서버 PHP 의 upload_max_filesize(10M)와 같다. 올리려면 서버 설정도 함께 바꾼다
     */
    public const MAX_SIZE = 10 * 1024 * 1024;

    /**
     * 서버에서 판별한 MIME 과 비교한다. 같은 mp4 도 브랜드가 M4V 이면 video/x-m4v 로 판별된다
     */
    private const MIMES = ['video/mp4', 'video/x-m4v'];

    /**
     * 확장자만으로 mp4 인지 본다 (저장된 경로·업로드 파일 이름)
     */
    public static function isVideoPath(string $path): bool
    {
        return strtolower(pathinfo($path, PATHINFO_EXTENSION)) === self::EXTENSION;
    }

    /**
     * 확장자와 실제 내용이 모두 mp4 인지 본다
     */
    public static function isValidType(UploadedFile $file): bool
    {
        return strtolower($file->getClientExtension()) === self::EXTENSION
            && in_array($file->getMimeType(), self::MIMES, true);
    }
}
