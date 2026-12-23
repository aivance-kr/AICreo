<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Libraries\LoginThrottle;
use App\Models\UserModel;
use CodeIgniter\Cache\Handlers\FileHandler;
use CodeIgniter\Test\TestResponse;
use Config\Cache;
use Config\Database;
use Config\Services;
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

    /**
     * MySQL 은 é 와 e 를 같게 보고 계정을 찾는다. 표기를 바꿔도 같은 계정으로 세야 한다.
     */
    public function testEmailVariantsShareTheAccountLimit(): void
    {
        for ($i = 0; $i < LoginThrottle::MAX_PER_ACCOUNT; $i++) {
            $this->login('wrong-password');
        }

        $this->login(self::PASSWORD, 'user990011@éxample.com');

        $this->assertNull(session('user_id'));
        $this->assertSame(lang('Auth.tooManyAttempts'), session('error'));
    }

    public function testParallelAttemptsCannotExceedTheLimit(): void
    {
        if (! function_exists('pcntl_fork')) {
            $this->markTestSkipped('pcntl 확장이 필요하다.');
        }

        $dir = sys_get_temp_dir() . '/login-throttle-' . bin2hex(random_bytes(6));
        mkdir($dir . '/cache', 0o777, true);
        // 테스트 기본 캐시는 프로세스 안에만 있어 경쟁이 생기지 않는다. 운영과 같은 파일 캐시를 쓴다
        $config                    = new Cache();
        $config->file['storePath'] = $dir . '/cache';
        Services::injectMock('cache', new FileHandler($config));
        $startAt  = microtime(true) + 0.3;
        $children = [];

        for ($i = 0; $i < 30; $i++) {
            $pid = pcntl_fork();
            if ($pid === 0) {
                // 부모의 DB 연결을 닫지 않도록 새 연결을 쓰고, 정리 코드 없이 끝낸다
                $throttle = new LoginThrottle('race', '203.0.113.7', Database::connect('tests', false));
                time_sleep_until($startAt);
                if ($throttle->attempt()) {
                    touch("{$dir}/{$i}");
                }
                posix_kill(getmypid(), SIGKILL);
            }
            $children[] = $pid;
        }

        foreach ($children as $pid) {
            pcntl_waitpid($pid, $status);
        }

        $allowed = glob("{$dir}/[0-9]*");
        array_map(unlink(...), [...$allowed, ...glob("{$dir}/cache/*")]);
        rmdir($dir . '/cache');
        rmdir($dir);

        $this->assertCount(LoginThrottle::MAX_PER_ACCOUNT, $allowed);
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

    private function login(string $password, string $email = self::EMAIL): TestResponse
    {
        return $this->post('auth/login', ['email' => $email, 'password' => $password]);
    }
}
