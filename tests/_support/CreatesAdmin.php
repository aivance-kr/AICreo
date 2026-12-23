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
}
