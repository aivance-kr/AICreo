<?php

declare(strict_types=1);

namespace App\Commands;

use App\Models\PasskeyModel;
use App\Models\UserModel;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * 관리자 계정을 만들거나 접근 권한을 다시 발급한다.
 * 비밀번호는 셸 기록에 남지 않도록 인자로 받지 않고 무작위로 만들어 한 번만 보여 준다.
 */
class AdminCreateCommand extends BaseCommand
{
    protected $group       = 'Auth';
    protected $name        = 'admin:create';
    protected $description = '관리자 계정을 만들고 임시 비밀번호를 한 번 출력합니다.';
    protected $usage       = 'admin:create <email> [--reset]';
    protected $arguments   = ['email' => '관리자 이메일'];
    protected $options     = ['--reset' => '기존 관리자의 비밀번호를 새로 발급하고 2단계 인증·패스키 등록을 지웁니다.'];

    public function run(array $params)
    {
        $email = trim((string) ($params[0] ?? ''));
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            CLI::error('올바른 이메일을 지정하세요. 예: php spark admin:create me@example.com');

            return EXIT_USER_INPUT;
        }

        $users = model(UserModel::class);
        $user  = $users->where('email', $email)->first();
        $error = $this->refusal($user, array_key_exists('reset', $params));
        if ($error !== null) {
            CLI::error($error);

            return EXIT_USER_INPUT;
        }

        $password = rtrim(strtr(base64_encode(random_bytes(18)), '+/', '-_'), '=');
        $hash     = password_hash($password, PASSWORD_DEFAULT);

        $saved = $user === null
            ? $users->insert([
                'username' => mb_substr($email, 0, 50), 'email' => $email, 'password' => $hash,
                'nickname' => '관리자', 'role' => 'admin', 'is_active' => 1,
            ])
            : $users->update((int) $user['id'], [
                // 연결된 소셜 계정으로 다시 들어오지 못하게 한다
                'social_provider'     => null,
                'social_id'           => null,
                'social_token'        => null,
                'password'            => $hash,
                'session_version'     => (int) $user['session_version'] + 1, // 기존 로그인을 모두 끊는다
                'totp_secret'         => null,
                'totp_enabled_at'     => null,
                'totp_recovery_codes' => null,
                'totp_last_step'      => null,
                'totp_failures'       => 0,
                'totp_locked_until'   => null,
            ]);

        if ($saved === false) {
            CLI::error('계정을 저장하지 못했습니다.');

            return EXIT_DATABASE;
        }

        // 침입자가 등록해 둔 패스키로 다시 들어오지 못하게 한다
        if ($user !== null) {
            model(PasskeyModel::class)->where('user_id', $user['id'])->delete();
        }

        CLI::write("완료: {$email}", 'green');
        CLI::write("임시 비밀번호(지금만 표시): {$password}");
        CLI::write('바로 로그인해 비밀번호를 바꾸고 2단계 인증을 등록하세요.', 'yellow');

        return EXIT_SUCCESS;
    }

    /**
     * @param array<string, mixed>|null $user
     */
    private function refusal(?array $user, bool $isReset): ?string
    {
        return match (true) {
            $user === null            => $isReset ? '해당 이메일의 관리자가 없습니다.' : null,
            $user['role'] !== 'admin' => '일반 회원 이메일입니다. 다른 이메일을 쓰거나 관리자 화면에서 역할을 바꾸세요.',
            ! $user['is_active']      => '비활성화된 관리자입니다. 먼저 다른 관리자가 활성화해야 합니다.',
            ! $isReset                => '이미 있는 관리자입니다. 비밀번호를 다시 발급하려면 --reset 을 붙이세요.',
            default                   => null,
        };
    }
}
