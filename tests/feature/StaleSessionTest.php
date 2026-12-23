<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\UserModel;
use CodeIgniter\Test\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\FeatureTestCase;

/**
 * 로그인한 뒤 계정 상태가 바뀌면 이미 열린 세션도 바로 끊긴다.
 *
 * @internal
 */
final class StaleSessionTest extends FeatureTestCase
{
    private const USER_ID = 990001;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createMember(self::USER_ID, 'admin');
    }

    public function testUnchangedAdminKeepsSession(): void
    {
        $this->openAdmin()->assertStatus(200);
        $this->assertNotNull(session('user_id'));
    }

    /**
     * @param array<string, mixed>|null $change null 이면 계정 삭제
     */
    #[DataProvider('provideChangedAccountIsLoggedOut')]
    public function testChangedAccountIsLoggedOut(?array $change): void
    {
        $users = new UserModel();
        $change === null ? $users->delete(self::USER_ID) : $users->update(self::USER_ID, $change);

        $this->openAdmin()->assertRedirectTo('/auth/login');
        $this->assertNull(session('user_id'));
        $this->assertNull(session('user_role'));
    }

    /**
     * @return iterable<string, array{array<string, mixed>|null}>
     */
    public static function provideChangedAccountIsLoggedOut(): iterable
    {
        yield 'demoted' => [['role' => 'member']];

        yield 'deactivated' => [['is_active' => 0]];

        yield 'session version raised' => [['session_version' => 1]];

        yield 'deleted' => [null];
    }

    public function testPromotedMemberMustLogInAgain(): void
    {
        // 승격을 세션에 바로 반영하면 관리자 2단계 인증을 거치지 않게 된다
        $this->withSession(['user_id' => self::USER_ID, 'user_role' => 'member', 'user_nickname' => 'u', 'session_version' => 0])
            ->get('admin/users')
            ->assertRedirectTo('/auth/login');
    }

    private function openAdmin(): TestResponse
    {
        return $this->withSession(['user_id' => self::USER_ID, 'user_role' => 'admin', 'user_nickname' => 'u', 'session_version' => 0])
            ->get('admin/users');
    }
}
