<?php

declare(strict_types=1);

namespace App\Libraries;

use Throwable;

/**
 * 업로드 파일(원본 + 썸네일) 삭제.
 *
 * aimago 가 만든 월별·thumbs 디렉터리는 소유자가 aimago 계정이라, 서버 권한(ACL)이 어긋나면
 * 웹 PHP 가 그 안의 파일을 지울 수 없다. 이때 unlink 경고가 ErrorException 으로 바뀌어 500 이 나지 않도록
 * 실패를 로그로 남기고 false 를 돌려준다.
 */
final class UploadFile
{
    /**
     * @param string $relativePath FCPATH 기준 경로 (예: uploads/media/2026/11/abc.png)
     *
     * @return bool 원본이 없거나 지웠으면 true, 남아 있으면 false
     */
    public static function remove(string $relativePath): bool
    {
        if ($relativePath === '') {
            return true;
        }

        // DB 에 저장된 경로라도 업로드 폴더 밖을 가리키면 지우지 않는다(경로 이탈 방어)
        if (str_starts_with($relativePath, '/') || str_contains($relativePath, '..') || str_contains($relativePath, "\0")) {
            log_message('error', '[Upload] 허용되지 않는 삭제 경로를 거절했다');

            return false;
        }

        $removed      = self::unlink(FCPATH . $relativePath);
        $thumbRemoved = self::unlink(FCPATH . Thumbnail::pathFor($relativePath));

        return $removed && $thumbRemoved;
    }

    private static function unlink(string $fullPath): bool
    {
        if (! is_file($fullPath)) {
            return true;
        }

        $base = realpath(FCPATH . 'uploads');
        $real = realpath($fullPath);
        if ($base === false || $real === false || ! str_starts_with($real, $base . DIRECTORY_SEPARATOR)) {
            log_message('error', '[Upload] uploads 밖의 파일 삭제를 거절했다');

            return false;
        }

        try {
            if (unlink($fullPath)) {
                return true;
            }
        } catch (Throwable) {
            // 아래에서 로그를 남긴다
        }

        // 경로에는 저장 파일명만 있어 민감 정보가 아니다
        log_message('error', '[Upload] 파일 삭제 실패(디렉터리 쓰기 권한 확인 필요): {path}', [
            'path' => substr($fullPath, strlen(FCPATH)),
        ]);

        return false;
    }
}
