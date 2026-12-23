<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Libraries\LoginThrottle;
use App\Models\UserModel;
use CodeIgniter\Test\TestResponse;
use Tests\Support\FeatureTestCase;

/**
 * 로그인 시도 제한, 비밀번호 변경 시 다른 세션 종료, 소셜 로그인 state 검증.
 *
 * @internal
 */
final class LoginSecurityTest extends FeatureTestCase
{
    private const USER_ID  = 990011;
    private const EMAIL    = 'user990011@example.com';
    private const PASSWORD = 'correct-password';

    protected function setUp(): void
    {
        parent::setUp();
        cache()->clean();
        $this->createMember(self::USER_ID);
        (new UserModel())->update(self::USER_ID, ['password' => password_hash(self::PASSWORD, PASSWORD_DEFAULT)]);
    }

    protected function tearDown(): void
    {
        cache()->clean();
        parent::tearDown();
    }

    public function testCorrectPasswordIsRefusedAfterTooManyFailures(): void
    {
        for ($i = 0; $i < LoginThrottle::MAX_PER_ACCOUNT; $i++) {
            $this->login('wrong-password');
        }

        $this->login(self::PASSWORD);

        $this->assertNull(session('user_id'));
        $this->assertSame(lang('Auth.tooManyAttempts'), session('error'));
    }

    public function testSuccessfulLoginResetsFailureCount(): void
    {
        for ($i = 0; $i < LoginThrottle::MAX_PER_ACCOUNT - 1; $i++) {
            $this->login('wrong-password');
        }
        $this->login(self::PASSWORD);
        $this->assertSame(self::USER_ID, (int) session('user_id'));

        session()->remove('user_id');
        $this->login('wrong-password');
        $this->login(self::PASSWORD);

        $this->assertSame(self::USER_ID, (int) session('user_id'));
    }

    public function testPasswordChangeEndsOtherSessionsButKeepsCurrentOne(): void
    {
        $before = ['user_id' => self::USER_ID, 'user_nickname' => '회원', 'user_role' => 'member', 'session_version' => 0];

        $this->withSession($before)->post('auth/profile', [
            'tab'              => 'password',
            'current_password' => self::PASSWORD,
            'new_password'     => 'brand-new-password',
            'confirm_password' => 'brand-new-password',
        ])->assertRedirectTo('/auth/profile?tab=password');

        $this->assertSame(1, (int) (new UserModel())->find(self::USER_ID)['session_version']);
        $this->assertSame(1, session('session_version'));

        // 비밀번호를 바꾸기 전에 만든 다른 기기의 세션
        $this->withSession($before)->get('auth/profile')->assertRedirectTo('/auth/login');
    }

    public function testSocialCallbackWithoutAnyStateIsRejected(): void
    {
        $this->withSession([])->get('auth/social/google/callback?code=attacker-code')->assertRedirectTo('/auth/login');

        $this->assertSame(lang('Auth.badRequest'), session('error'));
    }

    private function login(string $password): TestResponse
    {
        return $this->post('auth/login', ['email' => self::EMAIL, 'password' => $password]);
    }
}
