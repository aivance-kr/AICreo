<?php

declare(strict_types=1);

namespace App\Libraries;

use Closure;
use CodeIgniter\Database\BaseConnection;

/**
 * 비밀번호 로그인 시도 제한(캐시 카운터, 고정 구간).
 *
 * 계정만으로는 잠그지 않는다. 남이 일부러 틀려 주인의 로그인을 막을 수 있기 때문이다.
 */
class LoginThrottle
{
    /**
     * 같은 접속자가 같은 계정에 시도할 수 있는 횟수
     */
    public const int MAX_PER_ACCOUNT = 10;

    /**
     * 같은 접속자가 여러 계정에 걸쳐 시도할 수 있는 횟수
     */
    public const int MAX_PER_CLIENT = 50;

    private const int WINDOW_SECONDS    = 900;
    private const int LOCK_WAIT_SECONDS = 3;

    private readonly string $accountKey;
    private readonly string $clientKey;
    private readonly string $lockName;

    /**
     * @var BaseConnection<mixed, mixed>
     */
    private readonly BaseConnection $db;

    /**
     * @param string                            $account 찾은 계정이 있으면 그 번호. 입력한 이메일을 쓰면 DB 가 같게 보는 다른 표기(é·e)로 제한을 피한다
     * @param BaseConnection<mixed, mixed>|null $db
     */
    public function __construct(string $account, string $ip, ?BaseConnection $db = null)
    {
        $client           = hash('sha256', $this->client($ip));
        $this->accountKey = 'login_account_' . hash('sha256', $account . '|' . $client);
        $this->clientKey  = 'login_client_' . $client;
        // 두 카운터 모두 접속자별이라 잠금 하나로 충분하다 (MySQL 잠금 이름은 64자까지)
        $this->lockName = 'login_' . substr($client, 0, 40);
        $this->db       = $db ?? db_connect();
    }

    /**
     * 시도를 기록하고 허용 여부를 돌려준다. 비밀번호를 확인하기 전에 부른다.
     * 확인 뒤에 세면 그 사이에 동시에 들어온 요청이 제한을 피한다.
     */
    public function attempt(): bool
    {
        // 잠금을 얻지 못할 만큼 같은 접속자의 요청이 몰리면 거절한다
        return $this->locked(function (): bool {
            if ($this->count($this->accountKey) >= self::MAX_PER_ACCOUNT || $this->count($this->clientKey) >= self::MAX_PER_CLIENT) {
                return false;
            }

            $this->add($this->accountKey, 1);
            $this->add($this->clientKey, 1);

            return true;
        });
    }

    /**
     * 비밀번호가 맞았으면 이번 시도를 실패로 세지 않는다.
     */
    public function succeeded(): void
    {
        $this->locked(function (): bool {
            cache()->delete($this->accountKey);
            $this->add($this->clientKey, -1);

            return true;
        });
    }

    /**
     * 읽기·비교·증가를 한 번에 하나씩만 실행한다. 잠금을 얻지 못하면 실행하지 않고 false.
     *
     * @param Closure(): bool $work
     */
    private function locked(Closure $work): bool
    {
        $row = $this->db->query('SELECT GET_LOCK(?, ?) AS locked', [$this->lockName, self::LOCK_WAIT_SECONDS])->getRowArray();
        if ((int) ($row['locked'] ?? 0) !== 1) {
            return false;
        }

        try {
            return $work();
        } finally {
            $this->db->query('SELECT RELEASE_LOCK(?)', [$this->lockName]);
        }
    }

    private function count(string $key): int
    {
        return $this->read($key)['count'];
    }

    private function add(string $key, int $amount): void
    {
        $entry          = $this->read($key);
        $entry['count'] = max(0, $entry['count'] + $amount);

        cache()->save($key, $entry, max(1, $entry['expires'] - time()));
    }

    /**
     * @return array{count: int, expires: int}
     */
    private function read(string $key): array
    {
        $entry = cache()->get($key);

        if (! is_array($entry) || $entry['expires'] <= time()) {
            return ['count' => 0, 'expires' => time() + self::WINDOW_SECONDS];
        }

        return $entry;
    }

    /**
     * IPv6 는 한 사용자가 /64 대역을 통째로 쓰므로 대역으로 묶는다.
     */
    private function client(string $ip): string
    {
        $packed = inet_pton($ip);

        return $packed !== false && strlen($packed) === 16 ? bin2hex(substr($packed, 0, 8)) : $ip;
    }
}
