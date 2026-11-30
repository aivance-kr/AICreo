<?php

declare(strict_types=1);

namespace App\Libraries;

use DirectoryIterator;

/**
 * aimago 스테이징 디렉터리 정리. 업로드 처리 중 비정상 종료로 남은 원본을 지운다
 * (정상 흐름에서는 MediaUploader 가 처리 직후 지운다).
 */
final class AimagoStaging
{
    public const RETENTION_HOURS = 24;

    /**
     * $dir 바로 아래의 일반 파일 중 수정 시각이 $hours 시간보다 오래된 것을 지운다. 지운 개수를 돌려준다.
     */
    public static function purge(string $dir, int $hours = self::RETENTION_HOURS, ?int $now = null): int
    {
        if (! is_dir($dir)) {
            return 0;
        }

        $cutoff  = ($now ?? time()) - $hours * 3600;
        $removed = 0;

        foreach (new DirectoryIterator($dir) as $item) {
            if (! $item->isFile() || $item->isLink() || $item->getMTime() >= $cutoff) {
                continue;
            }
            if (unlink($item->getPathname())) {
                $removed++;
            }
        }

        return $removed;
    }
}
