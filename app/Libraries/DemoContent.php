<?php

declare(strict_types=1);

namespace App\Libraries;

use Config\Demo;

/**
 * 데모 모드에서 관리자가 저장하는 콘텐츠의 스크립트를 걸러낸다.
 *
 * 데모 관리자는 여러 사람이 차례로 쓰므로, 앞사람이 심은 스크립트가 다음 사람의 로그인으로 돌지 않게 한다.
 * 데모 모드가 아니면 입력을 그대로 돌려준다(운영 사이트의 페이지는 임의 HTML 을 쓴다).
 */
final class DemoContent
{
    private const array SAFE_SCHEMES = ['http', 'https', 'mailto', 'tel'];

    public static function html(?string $html): ?string
    {
        if ($html === null || ! config(Demo::class)->enabled) {
            return $html;
        }

        return HtmlSanitizer::clean($html);
    }

    public static function link(?string $url): ?string
    {
        if ($url === null || ! config(Demo::class)->enabled) {
            return $url;
        }

        // 브라우저는 주소 속 제어 문자와 앞쪽 공백을 무시하므로 먼저 없애고 스킴을 본다
        $plain = (string) preg_replace('/[\x00-\x20]+/', '', $url);
        if (preg_match('/^([a-z][a-z0-9+.\-]*):/i', $plain, $match) !== 1) {
            return $url;
        }

        return in_array(strtolower($match[1]), self::SAFE_SCHEMES, true) ? $url : null;
    }
}
