<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * 테스트용 관리자(id=1). 마이그레이션은 관리자를 만들지 않으므로 테스트가 직접 넣는다.
 * 예전 시드가 남은 테스트 DB 에서도 돌도록 REPLACE 를 쓴다.
 */
trait CreatesAdmin
{
    protected function createAdmin(): void
    {
        db_connect()->table('users')->replace([
            'id'         => 1,
            'username'   => 'admin',
            'email'      => 'admin@example.com',
            'password'   => password_hash(AdminTestCase::ADMIN_PASSWORD, PASSWORD_BCRYPT, ['cost' => 4]),
            'nickname'   => '관리자',
            'role'       => 'admin',
            'is_active'  => 1,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * 세션 필터가 실제 계정을 확인하므로, 로그인 상태를 흉내 내는 테스트는 그 번호의 회원을 먼저 만든다.
     */
    protected function createMember(int $id, string $role = 'member'): void
    {
        db_connect()->table('users')->replace([
            'id'         => $id,
            'username'   => 'user' . $id,
            'email'      => "user{$id}@example.com",
            'password'   => password_hash(AdminTestCase::ADMIN_PASSWORD, PASSWORD_BCRYPT, ['cost' => 4]),
            'nickname'   => '회원' . $id,
            'role'       => $role,
            'is_active'  => 1,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }
}
