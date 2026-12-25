<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Database\Seeds\DemoSeeder;
use App\Models\UserModel;
use CodeIgniter\Config\Services;
use CodeIgniter\Test\StreamFilterTrait;
use CodeIgniter\Test\TestResponse;
use Config\Database;
use Config\Demo;

/**
 * 데모 모드 공용 베이스. 트랜잭션 안에서 시딩하므로 테스트가 끝나면 DB 는 되돌아간다.
 *
 * @internal
 */
abstract class DemoTestCase extends FeatureTestCase
{
    use StreamFilterTrait;

    protected function setUp(): void
    {
        parent::setUp();
        config(Demo::class)->enabled = true;
        Database::seeder()->call(DemoSeeder::class);
    }

    protected function tearDown(): void
    {
        config(Demo::class)->enabled = false;
        $_SESSION                    = [];
        parent::tearDown();
        // 되돌아간 DB 와 어긋난 캐시, 시더가 만든 예시 이미지를 지운다
        cache()->clean();

        foreach (['uploads/banners/demo-main.png', 'uploads/media/demo-guide.png'] as $path) {
            if (is_file(FCPATH . $path)) {
                unlink(FCPATH . $path);
            }
        }
    }

    /**
     * @param array<string, mixed>  $params
     * @param array<string, string> $headers
     */
    protected function request(string $method, string $path, array $params = [], array $headers = []): TestResponse
    {
        Services::resetSingle('routes');
        Services::resetSingle('router');

        return $this->withSession()->withHeaders($headers)->call($method, $path, $params);
    }

    /**
     * 데모 계정으로 바로 로그인한다. 발급은 비밀번호 해시가 여러 번 들어 느리므로 발급 자체를 볼 때만 issue() 를 쓴다.
     */
    protected function loginAs(string $label): void
    {
        $username = $label === '관리자' ? 'demo-admin' : 'demo-member';
        db_connect()->table('users')->where('username', $username)->update(['is_active' => 1]);
        $user     = (array) model(UserModel::class)->where('username', $username)->first();
        $_SESSION = [
            'user_id'         => $user['id'],
            'user_nickname'   => $user['nickname'],
            'user_role'       => $user['role'],
            'session_version' => (int) $user['session_version'],
        ];
    }

    /**
     * @return array<string, array{email: string, password: string}> 라벨(회원·관리자) => 계정
     */
    protected function issue(): array
    {
        $this->resetStreamFilterBuffer();
        command('demo:account issue');
        $count = preg_match_all('/\[(\S+)\]\R아이디: (\S+)\R비밀번호: (\S+)/u', $this->getStreamFilterBuffer(), $matches, PREG_SET_ORDER);
        $this->assertSame(2, $count);
        $accounts = [];

        foreach ($matches as $match) {
            $accounts[$match[1]] = ['email' => $match[2], 'password' => $match[3]];
        }

        return $accounts;
    }

    /**
     * @return array<string, mixed>
     */
    protected function user(string $email): array
    {
        return (array) model(UserModel::class)->where('email', $email)->first();
    }
}
