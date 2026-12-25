<?php

declare(strict_types=1);

namespace App\Libraries;

use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\BaseConnection;
use Config\Demo;

/**
 * 데모 DB 에 기본 데이터와 데모 계정의 예시만 남긴다. 빈 DB 로 시작하므로 보통은 지울 것이 없고,
 * 다른 데이터가 섞여 들어왔을 때 회원·문의가 데모로 새지 않게 막는 안전장치다.
 * 새 테이블이 생겨도 새지 않도록, 남길 테이블만 적고 나머지는 모두 비운다.
 */
final class DemoSanitizer
{
    private const array SHARED_TABLES = ['boards', 'menus', 'pages', 'plugins', 'settings'];

    /**
     * 작성자(user_id)로 주인을 가리는 예시 테이블. 데모 계정 것만 남긴다.
     */
    private const array OWNED_TABLES = ['posts', 'post_comments'];

    /**
     * 방문자 연락처가 든 예시 테이블. 배달되지 않는 데모 주소만 남긴다.
     */
    private const array CONTACT_TABLES = ['inquiries', 'subscribers'];

    /**
     * 개인정보가 없는 예시 테이블.
     */
    private const array SAMPLE_TABLES = ['banners', 'board_categories', 'media', 'popups', 'post_series', 'series'];

    /**
     * @param BaseConnection<object, object> $db
     */
    public function __construct(private readonly BaseConnection $db)
    {
    }

    /**
     * @return list<string> 비운 테이블
     */
    public function run(): array
    {
        $emptied = [];
        // whereNotIn 은 빈 목록을 받지 않는다. 데모 계정이 없으면 0번(없는 회원)만 남긴다
        $demoIds = [...array_values($this->demoUserIds()), 0];
        $this->db->disableForeignKeyChecks();

        try {
            foreach ($this->db->listTables() as $table) {
                $name = substr((string) $table, strlen($this->db->getPrefix()));
                if ($name === 'users') {
                    $this->db->table($name)->whereNotIn('id', $demoIds)->delete();
                } elseif (in_array($name, self::OWNED_TABLES, true)) {
                    // user_id 가 NULL 인 비회원 글은 whereNotIn 에 걸리지 않는다
                    $this->db->table($name)->whereNotIn('user_id', $demoIds)->orWhere('user_id', null)->delete();
                } elseif (in_array($name, self::CONTACT_TABLES, true)) {
                    $this->db->table($name)->notLike('email', '@demo.invalid', 'before')->delete();
                } elseif (! in_array($name, ['migrations', ...self::SHARED_TABLES, ...self::SAMPLE_TABLES], true)) {
                    // truncate 는 진행 중인 트랜잭션을 확정해 버린다
                    $this->db->table($name)->emptyTable();
                    $emptied[] = $name;
                }
            }

            foreach (['post_comments', 'post_series'] as $name) {
                $this->db->table($name)
                    ->whereNotIn('post_id', static fn (BaseBuilder $posts): BaseBuilder => $posts->select('id')->from('posts'))
                    ->delete();
            }
        } finally {
            $this->db->enableForeignKeyChecks();
        }

        return $emptied;
    }

    /**
     * 시더가 조용히 실패하면 빈 화면으로 열리므로 기본 데이터와 예시, 데모 계정이 있는지 확인한다.
     *
     * @return list<string> 비어 있는 항목
     */
    public function missingReferenceData(): array
    {
        $missing = array_values(array_filter(
            [...self::SHARED_TABLES, ...self::OWNED_TABLES, ...self::CONTACT_TABLES, ...self::SAMPLE_TABLES],
            fn (string $table): bool => $this->db->table($table)->countAllResults() === 0,
        ));
        $demoIds = $this->demoUserIds();

        foreach (array_keys(Demo::ACCOUNTS) as $username) {
            if (! isset($demoIds[$username])) {
                $missing[] = "users({$username})";
            }
        }

        return $missing;
    }

    /**
     * @return array<string, int> username => 회원 번호
     */
    private function demoUserIds(): array
    {
        $rows = $this->db->table('users')->select('id, username')
            ->whereIn('username', array_keys(Demo::ACCOUNTS))->get()->getResultArray();

        return array_map(intval(...), array_column($rows, 'id', 'username'));
    }
}
