<?php

declare(strict_types=1);

namespace App\Commands;

use App\Models\UserModel;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Config\Database;
use Config\Demo;

/**
 * 개방할 때마다 새 데모 계정을 발급하고, 닫을 때 모두 무효로 만든다.
 * 비밀번호는 한 번만 출력하고 어디에도 저장하지 않는다.
 */
class DemoAccountCommand extends BaseCommand
{
    private const DOMAIN = '@demo.invalid';

    /**
     * 비밀번호 말고 로그인에 쓰이는 연결(소셜·2단계 인증). 회수할 때 모두 지운다.
     */
    private const array CLEARED_LOGIN = [
        'social_provider' => null, 'social_id' => null, 'social_token' => null,
        'totp_secret'     => null, 'totp_enabled_at' => null, 'totp_recovery_codes' => null,
        'totp_last_step'  => null, 'totp_failures' => 0, 'totp_locked_until' => null,
    ];

    protected $group       = 'Demo';
    protected $name        = 'demo:account';
    protected $description = '데모 계정을 발급하거나 모두 비활성화합니다.';
    protected $usage       = 'demo:account <issue|revoke>';
    protected $arguments   = ['action' => 'issue: 이전 계정을 끊고 새로 발급, revoke: 모두 비활성화'];

    public function run(array $params)
    {
        if (! config(Demo::class)->enabled) {
            CLI::error('데모 모드(demo.enabled)에서만 실행할 수 있습니다.');

            return EXIT_CONFIG;
        }

        return match ($params[0] ?? '') {
            'issue'  => $this->issue(),
            'revoke' => $this->revoke(),
            default  => $this->fail('issue 또는 revoke 를 지정하세요.', EXIT_USER_INPUT),
        };
    }

    private function issue(): int
    {
        $this->revoke();

        $accounts = [];

        foreach (Demo::ACCOUNTS as $username => $profile) {
            $account = $this->reissue($username, $profile);
            if ($account === null) {
                $this->revoke();

                return $this->fail("데모 계정을 발급하지 못했습니다: {$username}. DemoSeeder 를 먼저 실행했는지 확인하세요.", EXIT_DATABASE);
            }
            $accounts[$profile['label']] = $account;
        }

        CLI::write('데모 계정(지금만 표시)', 'green');

        foreach ($accounts as $label => $account) {
            CLI::write("[{$label}]");
            CLI::write('아이디: ' . $account['email']);
            CLI::write('비밀번호: ' . $account['password']);
        }

        return EXIT_SUCCESS;
    }

    /**
     * 예시 데이터가 회원 번호에 묶여 있어 행은 그대로 두고 아이디와 비밀번호만 새로 준다.
     *
     * @param array{label: string, nickname: string, role: string} $profile
     *
     * @return array{email: string, password: string}|null
     */
    private function reissue(string $username, array $profile): ?array
    {
        $users = new UserModel();

        /** @var array<string, mixed>|null $user */
        $user = $users->where('username', $username)->first();
        if ($user === null) {
            return null;
        }

        $email    = 'demo-' . bin2hex(random_bytes(5)) . self::DOMAIN;
        $password = rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
        $saved    = $users->update((int) $user['id'], [
            'email'     => $email,
            'password'  => password_hash($password, PASSWORD_DEFAULT),
            'nickname'  => $profile['nickname'],
            'role'      => $profile['role'],
            'is_active' => 1,
        ]);

        return $saved ? ['email' => $email, 'password' => $password] : null;
    }

    /**
     * 주소를 가리지 않고 모든 회원을 끊는다. 세션 버전이 올라 열려 있던 로그인도 풀린다(StaleSessionFilter).
     */
    private function revoke(): int
    {
        $users = Database::connect()->table('users');
        $ids   = array_column($users->select('id')->get()->getResultArray(), 'id');

        foreach ($ids as $id) {
            $users->set('session_version', 'session_version + 1', false)->where('id', $id)->update([
                'is_active' => 0,
                'password'  => null, // 어떤 비밀번호와도 맞지 않는다
                ...self::CLEARED_LOGIN,
            ]);
        }
        // 등록해 둔 패스키로 다음 개방 때 다시 들어오지 못하게 한다
        Database::connect()->table('passkeys')->emptyTable();
        CLI::write('비활성화한 데모 계정: ' . count($ids) . '개');

        return EXIT_SUCCESS;
    }

    private function fail(string $message, int $code): int
    {
        CLI::error($message);

        return $code;
    }
}
