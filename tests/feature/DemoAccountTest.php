<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Database\Seeds\DemoSeeder;
use App\Libraries\DemoSanitizer;
use App\Models\PostModel;
use App\Models\UserModel;
use Config\Database;
use Config\Demo;
use Tests\Support\DemoTestCase;

/**
 * 데모 계정 발급·회수와 DB 정리.
 *
 * @internal
 */
final class DemoAccountTest extends DemoTestCase
{
    public function testIssuedAccountsLogIn(): void
    {
        foreach (['회원' => 'member', '관리자' => 'admin'] as $label => $role) {
            $_SESSION = [];
            $this->request('POST', 'auth/login', $this->issue()[$label])->assertSessionHas('user_role', $role);
        }
    }

    public function testReissueReplacesIdAndPasswordButKeepsPosts(): void
    {
        $first  = $this->issue();
        $userId = (int) $this->user($first['회원']['email'])['id'];
        $posts  = model(PostModel::class)->where('user_id', $userId)->countAllResults();
        $second = $this->issue();

        $this->assertSame([], $this->user($first['회원']['email']));
        $this->assertNotSame($first['회원']['password'], $second['회원']['password']);
        $this->assertSame($userId, (int) $this->user($second['회원']['email'])['id']);
        $this->assertGreaterThan(0, $posts);
        $this->assertSame($posts, model(PostModel::class)->where('user_id', $userId)->countAllResults());
    }

    public function testSessionFromPreviousOpeningIsLoggedOut(): void
    {
        $this->loginAs('관리자');
        $this->request('GET', 'admin/users')->assertStatus(200);

        $this->issue();

        $this->request('GET', 'admin/users')->assertRedirectTo('/auth/login');
    }

    public function testRevokeStopsEveryLoginMethod(): void
    {
        $member = $this->issue()['회원'];
        $userId = (int) $this->user($member['email'])['id'];
        $db     = db_connect();
        $db->table('users')->where('id', $userId)->update(['social_provider' => 'naver', 'social_id' => 'x', 'totp_secret' => 'x']);
        $db->table('passkeys')->insert(['user_id' => $userId, 'credential_id' => 'x', 'public_key' => 'x', 'name' => 'x']);
        $this->request('POST', 'auth/login', $member);
        $this->request('GET', 'auth/profile')->assertStatus(200);

        command('demo:account revoke');

        $this->request('GET', 'auth/profile')->assertRedirectTo('/auth/login');
        $this->assertSame(0, model(UserModel::class)->where('is_active', 1)->countAllResults());
        $this->assertSame(0, $db->table('passkeys')->countAllResults());
        $user = $this->user($member['email']);
        $this->assertNull($user['social_id']);
        $this->assertNull($user['totp_secret']);
        $_SESSION = [];
        $this->request('POST', 'auth/login', $member);
        $this->assertNull(session('user_id'));
    }

    public function testCommandsRefuseOutsideDemoMode(): void
    {
        $member                      = $this->issue()['회원'];
        config(Demo::class)->enabled = false;

        command('demo:account issue');
        command('demo:account revoke');
        command('demo:sanitize');

        $this->assertSame(1, (int) $this->user($member['email'])['is_active']);
        $this->assertNotNull(model(UserModel::class)->find(1));
    }

    public function testSeederRunsTwiceWithoutDuplicates(): void
    {
        $count = model(PostModel::class)->countAllResults();

        Database::seeder()->call(DemoSeeder::class);

        $this->assertSame($count, model(PostModel::class)->countAllResults());
        $this->assertSame(1, db_connect()->table('banners')->countAllResults());
    }

    public function testSanitizerKeepsOnlyDemoAccountsAndSamples(): void
    {
        $db    = db_connect();
        $posts = model(PostModel::class)->countAllResults();
        // 1번 회원의 글, 비회원 글, 실제 주소로 남은 문의·구독은 지워져야 한다
        $post = ['board_id' => 2, 'title' => '남의 글', 'content' => '본문', 'author_name' => '방문자'];
        $db->table('posts')->insert($post + ['user_id' => 1]);
        $realPostId = $db->insertID();
        $db->table('posts')->insert($post + ['user_id' => null]);
        $demoId = (int) (model(UserModel::class)->where('username', 'demo-member')->first()['id'] ?? 0);
        $db->table('post_comments')->insert(['post_id' => $realPostId, 'user_id' => $demoId, 'content' => '댓글', 'author_name' => '데모']);
        $db->table('inquiries')->insert(['name' => '문의자', 'email' => 'real@example.com', 'subject' => '제목', 'message' => '내용']);
        $db->table('blocked_ips')->insert(['ip_address' => '203.0.113.7']);

        $sanitizer = new DemoSanitizer($db);
        $emptied   = $sanitizer->run();

        $this->assertContains('blocked_ips', $emptied);
        $this->assertNotContains('migrations', $emptied);
        $this->assertSame($posts, $db->table('posts')->countAllResults());
        $this->assertSame(0, $db->table('post_comments')->where('post_id', $realPostId)->countAllResults());
        $this->assertSame(3, $db->table('inquiries')->countAllResults());
        $this->assertNull(model(UserModel::class)->find(1));
        $this->assertSame([], $sanitizer->missingReferenceData());

        $db->table('banners')->emptyTable();
        $this->assertSame(['banners'], $sanitizer->missingReferenceData());
    }
}
