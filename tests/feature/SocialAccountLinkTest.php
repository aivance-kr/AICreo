<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\UserModel;
use CodeIgniter\Test\TestResponse;
use Config\OAuth as OAuthConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\FeatureTestCase;

/**
 * 소셜 로그인이 이메일 일치만으로 기존 계정에 로그인시키지 않는지 확인한다.
 *
 * 제공자 응답을 임시 파일로 대신해 실제 콜백 경로(토큰 교환 → 프로필 → 계정 처리 → 세션)를 그대로 지난다.
 *
 * @internal
 */
final class SocialAccountLinkTest extends FeatureTestCase
{
    private const string EMAIL     = 'owner@example.com';
    private const string SOCIAL_ID = 'social-1';

    /**
     * @var list<string>
     */
    private array $stubFiles = [];

    protected function setUp(): void
    {
        parent::setUp();
        cache()->delete('site_settings');
    }

    protected function tearDown(): void
    {
        foreach ($this->stubFiles as $file) {
            unlink($file);
        }

        parent::tearDown();
    }

    /**
     * @param array<string, mixed> $response
     */
    #[DataProvider('provideUnverifiedProfiles')]
    public function testUnverifiedEmailDoesNotLogInToExistingMember(string $provider, array $response): void
    {
        $userId = $this->insertUser('member');

        $result = $this->socialLogin($provider, $response);

        $this->assertLoginRefused($result, $userId);
    }

    /**
     * @param array<string, mixed> $response
     */
    #[DataProvider('provideUnverifiedProfiles')]
    #[DataProvider('provideVerifiedProfiles')]
    public function testMatchingEmailNeverLogsInToAdmin(string $provider, array $response): void
    {
        $userId = $this->insertUser('admin');

        $result = $this->socialLogin($provider, $response);

        $this->assertLoginRefused($result, $userId);
    }

    /**
     * @param array<string, mixed> $response
     */
    #[DataProvider('provideVerifiedProfiles')]
    public function testVerifiedEmailLinksExistingMember(string $provider, array $response): void
    {
        $userId = $this->insertUser('member');

        $this->socialLogin($provider, $response);

        $this->assertSame($userId, (int) session('user_id'));
        $user = (new UserModel())->find($userId);
        $this->assertSame($provider, $user['social_provider']);
        $this->assertSame(self::SOCIAL_ID, $user['social_id']);
    }

    /**
     * 이메일 소유자보다 먼저 가입해 둔 사람이 아는 비밀번호는 연동 뒤에 쓸 수 없어야 한다.
     *
     * @param array<string, mixed> $response
     */
    #[DataProvider('provideVerifiedProfiles')]
    public function testLinkingDisablesPreviousPassword(string $provider, array $response): void
    {
        $userId = $this->insertUser('member');
        $this->socialLogin($provider, $response);
        $this->assertNotEmpty(session()->getFlashdata('success'));

        $this->withSession([])->post('auth/login', ['email' => self::EMAIL, 'password' => 'local-password']);

        $this->assertNull(session('user_id'));
        $this->assertNull((new UserModel())->find($userId)['password']);
    }

    public function testPasswordStillWorksWithoutLinking(): void
    {
        $userId = $this->insertUser('member');

        $this->withSession([])->post('auth/login', ['email' => self::EMAIL, 'password' => 'local-password']);
        $this->assertSame($userId, (int) session('user_id'));

        $this->withSession($_SESSION)->get('auth/profile')->assertStatus(200);
        $this->assertSame($userId, (int) session('user_id'));
    }

    /**
     * @param array<string, mixed> $response
     */
    #[DataProvider('provideVerifiedProfiles')]
    public function testLinkingEndsOtherSessionsOnly(string $provider, array $response): void
    {
        $userId = $this->insertUser('member');
        $this->withSession([])->post('auth/login', ['email' => self::EMAIL, 'password' => 'local-password']);
        $otherSession = $_SESSION;
        $this->assertSame($userId, (int) $otherSession['user_id']);

        $this->socialLogin($provider, $response);
        $linkedSession = $_SESSION;

        $this->withSession($otherSession)->get('auth/profile')->assertRedirectTo('/auth/login');
        $this->assertNull(session('user_id'));

        // 배포 전에 만들어져 버전 값이 없는 세션도 끊는다
        $this->withSession(['user_id' => $userId, 'user_nickname' => '기존계정', 'user_role' => 'member'])->get('auth/profile');
        $this->assertNull(session('user_id'));

        $this->withSession($linkedSession)->get('auth/profile')->assertStatus(200);
        $this->assertSame($userId, (int) session('user_id'));
    }

    /**
     * @param array<string, mixed> $response
     */
    #[DataProvider('provideUnverifiedProfiles')]
    #[DataProvider('provideVerifiedProfiles')]
    public function testLinkedAccountLogsIn(string $provider, array $response): void
    {
        $userId = $this->insertUser('member', ['social_provider' => $provider, 'social_id' => self::SOCIAL_ID]);

        $this->socialLogin($provider, $response);

        $this->assertSame($userId, (int) session('user_id'));
    }

    /**
     * @param array<string, mixed> $response
     */
    #[DataProvider('provideUnverifiedProfiles')]
    #[DataProvider('provideVerifiedProfiles')]
    public function testNewEmailSignsUp(string $provider, array $response): void
    {
        $this->socialLogin($provider, $response);

        $user = (new UserModel())->where('email', self::EMAIL)->first();
        $this->assertNotNull($user);
        $this->assertSame('member', $user['role']);
        $this->assertSame($provider, $user['social_provider']);
        $this->assertSame(self::SOCIAL_ID, $user['social_id']);
        $this->assertSame((int) $user['id'], (int) session('user_id'));
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>}>
     */
    public static function provideUnverifiedProfiles(): iterable
    {
        yield 'naver: 검증 여부를 알려주지 않음' => ['naver', ['response' => ['id' => self::SOCIAL_ID, 'email' => self::EMAIL, 'nickname' => '사용자']]];

        yield 'kakao: 검증 값 없음' => ['kakao', self::kakaoProfile([])];

        yield 'kakao: 미인증' => ['kakao', self::kakaoProfile(['is_email_valid' => true, 'is_email_verified' => false])];

        yield 'kakao: 만료된 이메일' => ['kakao', self::kakaoProfile(['is_email_valid' => false, 'is_email_verified' => true])];

        yield 'google: 검증 값 없음' => ['google', ['sub' => self::SOCIAL_ID, 'email' => self::EMAIL, 'name' => '사용자']];

        yield 'google: 미검증' => ['google', ['sub' => self::SOCIAL_ID, 'email' => self::EMAIL, 'name' => '사용자', 'email_verified' => false]];
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>}>
     */
    public static function provideVerifiedProfiles(): iterable
    {
        yield 'kakao: 인증됨' => ['kakao', self::kakaoProfile(['is_email_valid' => true, 'is_email_verified' => true])];

        yield 'google: 검증됨' => ['google', ['sub' => self::SOCIAL_ID, 'email' => self::EMAIL, 'name' => '사용자', 'email_verified' => true]];
    }

    /**
     * @param array<string, bool> $flags
     *
     * @return array<string, mixed>
     */
    private static function kakaoProfile(array $flags): array
    {
        return [
            'id'            => self::SOCIAL_ID,
            'kakao_account' => ['email' => self::EMAIL, 'profile' => ['nickname' => '사용자']] + $flags,
        ];
    }

    private function assertLoginRefused(TestResponse $result, int $userId): void
    {
        $result->assertRedirectTo('/auth/login');
        $this->assertSame(lang('Auth.socialEmailTaken'), session('error'));
        $this->assertNull(session('user_id'));
        $this->assertNull(session('twofa_user_id'));

        $user = (new UserModel())->find($userId);
        $this->assertNull($user['social_provider']);
        $this->assertNull($user['social_id']);
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function insertUser(string $role, array $overrides = []): int
    {
        return (int) (new UserModel())->insert($overrides + [
            'username'  => self::EMAIL,
            'email'     => self::EMAIL,
            'password'  => password_hash('local-password', PASSWORD_BCRYPT, ['cost' => 4]),
            'nickname'  => '기존계정',
            'role'      => $role,
            'is_active' => 1,
        ]);
    }

    /**
     * @param array<string, mixed> $profileResponse 제공자 프로필 API 의 원본 응답
     */
    private function socialLogin(string $provider, array $profileResponse): TestResponse
    {
        $config              = config(OAuthConfig::class);
        $config->{$provider} = [
            'token_url'   => $this->stubUrl(['access_token' => 'test-token']),
            'profile_url' => $this->stubUrl($profileResponse),
        ] + $config->{$provider};

        return $this->withSession(['oauth_state' => 'test-state'])
            ->get("auth/social/{$provider}/callback?code=dummy&state=test-state");
    }

    /**
     * @param array<string, mixed> $response
     */
    private function stubUrl(array $response): string
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'oauth');
        file_put_contents($file, json_encode($response));
        $this->stubFiles[] = $file;

        return 'file://' . $file;
    }
}
