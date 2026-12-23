<?php

declare(strict_types=1);

namespace App\Filters;

use App\Models\UserModel;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * 로그인 뒤에 계정이 삭제·정지됐거나 역할·세션 버전이 바뀐 세션을 로그아웃시킨다. 요청은 비로그인 상태로 이어 간다.
 * 역할은 세션에 맞춰 넣지 않고 끊는다 — 승격을 바로 반영하면 관리자 2단계 인증을 건너뛰게 된다.
 * 버전 값이 없는 세션은 0 으로 본다.
 */
class StaleSessionFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $session = session();
        $userId  = (int) $session->get('user_id');
        if ($userId === 0) {
            return null;
        }

        $user = model(UserModel::class)->select('id, role, is_active, session_version')->find($userId);
        if (
            $user === null
            || ! $user['is_active']
            || $user['role'] !== $session->get('user_role')
            || (int) $user['session_version'] !== (int) $session->get('session_version')
        ) {
            $session->remove(['user_id', 'user_nickname', 'user_role', 'session_version']);
            $session->regenerate(true);
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
