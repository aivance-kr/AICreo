<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * 소셜 계정의 이메일이 기존 계정과 같지만 자동으로 연동할 수 없을 때 발생한다.
 *
 * 제공자가 검증하지 않은 이메일이거나 기존 계정이 관리자인 경우다. users.email 이 UNIQUE 라
 * 새 계정도 만들 수 없으므로, 사용자에게 처음 가입한 방법으로 로그인하도록 알려야 한다.
 */
class SocialLinkRefusedException extends RuntimeException
{
    public function __construct(string $provider, int $userId)
    {
        parent::__construct("소셜 계정({$provider})을 기존 계정(#{$userId})에 자동 연동하지 않았습니다.");
    }
}
