<?php

declare(strict_types=1);

namespace App\Libraries;

use Throwable;

/**
 * 업로드 디렉터리 생성. 새로 만드는 단계마다 0775 로 맞춘다.
 *
 * aimago(그룹 www-data)가 PHP 가 만든 월별·thumbs 디렉터리에도 결과를 써야 해서 그룹 쓰기가 필요하다.
 * mkdir 의 모드는 프로세스 umask(보통 022)에 깎이므로 chmod 로 다시 맞춘다.
 * 상위가 setgid 면 리눅스가 새 디렉터리에 그룹·setgid 를 물려준다.
 */
final class UploadDir
{
    private const MODE = 0775;

    public static function ensure(string $path): bool
    {
        $path = rtrim($path, '/');
        if (is_dir($path)) {
            return true;
        }

        $parent = dirname($path);
        if ($parent !== $path && ! self::ensure($parent)) {
            return false;
        }

        try {
            $made = mkdir($path);
        } catch (Throwable) {
            // 동시 요청이 먼저 만든 경우
            $made = false;
        }
        if (! $made) {
            return is_dir($path);
        }

        return chmod($path, self::MODE | (fileperms($path) & 02000));
    }
}
