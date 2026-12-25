<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Database\Seeds\DemoSeeder;
use App\Filters\DemoGuardFilter;
use App\Models\AdminLogModel;
use App\Models\InquiryModel;
use App\Models\PageModel;
use App\Models\PopupModel;
use App\Models\SettingModel;
use App\Models\SubscriberModel;
use Config\Database;
use Config\Demo;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\DemoTestCase;

/**
 * 닫힌 테스트 사이트 데모 모드: 위험 기능·외부 연동 차단과 화면 안내.
 *
 * @internal
 */
final class DemoModeTest extends DemoTestCase
{
    #[DataProvider('provideBlocksPathEvenForAdmin')]
    public function testBlocksPathEvenForAdmin(string $method, string $path): void
    {
        $this->loginAs('관리자');

        $this->request($method, $path)->assertStatus(403);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideBlocksPathEvenForAdmin(): iterable
    {
        $paths = [
            'GET' => [
                'auth/register', 'auth/social/naver', 'auth/social/google/callback',
                'admin/backup', 'admin/settings/theme', 'admin/settings/oauth',
                'admin/subscribers/export', 'admin/inquiries/export',
            ],
            'POST' => [
                'auth/register', 'auth/profile', 'auth/withdraw', 'my/plugins/bookmark/activate', 'my/plugins/bookmark/cancel',
                'admin/backup/create', 'admin/backup/restore', 'admin/backup/restore-server',
                'admin/settings/general', 'admin/settings/seo', 'admin/settings/theme', 'admin/settings/theme/upload',
                'admin/settings/oauth', 'admin/settings/signatures', 'admin/settings/signatures/1/delete',
                'admin/security/enable', 'admin/security/disable', 'admin/security/recovery', 'admin/security/passkeys',
                'admin/security/passkeys/options', 'admin/users/1/edit', 'admin/users/1/delete',
                'admin/plugins/sync', 'admin/plugins/upload', 'admin/plugins/sample/activate', 'admin/plugins/sample/uninstall',
                'admin/subscribers/1/delete', 'admin/stats/block-ip', 'admin/blocked-ips/1/delete',
                'inquiry/submit', 'admin/redirects', 'admin/redirects/1/delete', 'admin/inquiry-fields', 'admin/inquiry-fields/1/toggle',
                'admin/ads/create', 'board/ai-suggest', 'board/series-suggest', 'newsletter/subscribe',
            ],
        ];

        foreach ($paths as $method => $list) {
            foreach ($list as $path) {
                yield "{$method} {$path}" => [$method, $path];
            }
        }
    }

    #[DataProvider('provideScreensStayOpen')]
    public function testScreensStayOpen(string $label, string $path): void
    {
        $this->loginAs($label);

        $this->request('GET', $path)->assertStatus(200);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideScreensStayOpen(): iterable
    {
        foreach (['/', 'auth/profile', 'my/plugins', 'board/free', 'board/free/write', 'series/website-guide', 'tags', 'contact'] as $path) {
            yield "회원 {$path}" => ['회원', $path];
        }

        $adminPaths = [
            'dashboard', 'pages', 'boards', 'posts', 'comments', 'menus', 'media', 'banners', 'popups', 'series', 'ads',
            'inquiries', 'inquiry-fields', 'subscribers', 'stats', 'blocked-ips', 'logs', 'users', 'plugins', 'redirects',
            'security', 'trash', 'settings/general', 'settings/seo', 'settings/signatures',
        ];

        foreach ($adminPaths as $path) {
            yield "관리자 {$path}" => ['관리자', "admin/{$path}"];
        }
    }

    public function testContentIsStillSaved(): void
    {
        $this->loginAs('관리자');

        $this->request('POST', 'admin/menus', ['title' => '새 메뉴', 'url' => '/series', 'target' => '_self']);
        $this->seeInDatabase('menus', ['title' => '새 메뉴']);

        $this->request('POST', 'board/free/write', ['title' => '데모 새 글', 'content' => '<p>본문입니다</p>']);
        $this->seeInDatabase('posts', ['title' => '데모 새 글']);
    }

    /**
     * 데모 관리자는 여러 사람이 차례로 쓰므로, 저장한 스크립트가 다음 사람 화면에서 돌면 안 된다.
     */
    public function testScriptsAreStrippedFromPagesAndPopups(): void
    {
        $this->loginAs('관리자');
        $html = '<p>소개 본문</p><script>alert(1)</script><img src="/a.png" onerror="alert(1)"><a href="javascript:alert(1)">링크</a>';

        $this->request('POST', 'admin/pages/create', ['title' => '새 페이지', 'slug' => 'demo-new', 'content' => $html]);
        $page = (array) model(PageModel::class)->where('slug', 'demo-new')->first();
        $this->assertSafeContent((string) $page['content']);

        $this->request('POST', 'admin/pages/' . $page['id'] . '/edit', ['title' => '새 페이지', 'content' => '<p>고침</p>' . $html]);
        $updated = (string) ((array) model(PageModel::class)->find($page['id']))['content'];
        $this->assertStringContainsString('고침', $updated);
        $this->assertSafeContent($updated);

        $this->request('POST', 'admin/popups/create', ['title' => '새 팝업', 'content' => $html]);
        $popup = (array) model(PopupModel::class)->where('title', '새 팝업')->first();
        $this->assertSafeContent((string) $popup['content']);
    }

    public function testScriptLinksAreDroppedFromMenus(): void
    {
        $this->loginAs('관리자');

        $this->request('POST', 'admin/menus', ['title' => '나쁜 메뉴', 'url' => "java\tscript:alert(1)", 'target' => '_self']);

        $this->seeInDatabase('menus', ['title' => '나쁜 메뉴', 'url' => null]);
    }

    public function testPageContentIsKeptAsIsOutsideDemoMode(): void
    {
        $this->loginAs('관리자');
        config(Demo::class)->enabled = false;
        $html                        = '<div class="row"><script>var a = 1;</script></div>';

        $this->request('POST', 'admin/pages/create', ['title' => '일반 페이지', 'slug' => 'plain-new', 'content' => $html]);

        $this->seeInDatabase('pages', ['slug' => 'plain-new', 'content' => $html]);
    }

    public function testInquiryIsNotStoredAndFormSaysSo(): void
    {
        $before = model(InquiryModel::class)->countAllResults();

        $this->request('POST', 'inquiry/submit', ['name' => '방문자', 'email' => 'visitor@example.com', 'message' => '실제 연락처'])->assertStatus(403);

        $this->assertSame($before, model(InquiryModel::class)->countAllResults());
        $this->request('GET', 'contact')->assertSee('데모 사이트에서는 문의를 접수하지 않습니다.');
    }

    public function testBlockedSaveLeavesDataUntouched(): void
    {
        $this->loginAs('관리자');

        $this->request('POST', 'admin/settings/general', ['site_name' => '바뀐 이름', 'signup_enabled' => '1']);
        $this->request('POST', 'newsletter/subscribe', ['email' => 'visitor@example.com']);

        $settings = model(SettingModel::class)->getAllAsMap();
        $this->assertSame('AICreo 데모', $settings['site_name']);
        $this->assertSame('0', $settings['signup_enabled']);
        $this->assertNull(model(SubscriberModel::class)->where('email', 'visitor@example.com')->first());
    }

    public function testGuardPassesOutsideDemoMode(): void
    {
        config(Demo::class)->enabled = false;

        $this->assertNull((new DemoGuardFilter())->before(service('request')));
        $this->loginAs('관리자');
        $this->request('GET', 'admin/settings/oauth')->assertStatus(200);
    }

    public function testBlockedFetchGetsJsonAndPageGetsHtml(): void
    {
        $this->loginAs('회원');

        $json = $this->request('POST', 'board/ai-suggest', [], ['Accept' => '*/*']);
        $json->assertStatus(403);
        $body = json_decode((string) $json->response()->getBody(), true);
        $this->assertSame(DemoGuardFilter::MESSAGE, $body['error']);
        // 토큰을 돌려주지 않으면 같은 화면의 다음 저장이 CSRF 오류로 실패한다
        $this->assertSame(csrf_token(), $body['csrf_token_name']);
        $this->assertNotEmpty($body['csrf_hash']);

        $html = $this->request('POST', 'auth/profile', [], ['Accept' => 'text/html,application/xhtml+xml']);
        $html->assertStatus(403);
        $this->assertStringContainsString('<h1>' . DemoGuardFilter::MESSAGE, (string) $html->response()->getBody());
    }

    public function testSignupSocialAndNewsletterAreHidden(): void
    {
        foreach (['auth/login', '/'] as $path) {
            $body = (string) $this->request('GET', $path)->response()->getBody();
            $this->assertStringNotContainsString('/auth/register', $body, $path);
            $this->assertStringNotContainsString('/auth/social/', $body, $path);
            $this->assertStringNotContainsString('newsletter/subscribe', $body, $path);
        }
    }

    public function testAdminMenuHidesBlockedScreens(): void
    {
        $links = ['/admin/settings/theme"', '/admin/settings/oauth"', '/admin/backup"'];
        $this->loginAs('관리자');

        foreach (['admin/settings/general', 'admin/settings/signatures'] as $path) {
            $body = (string) $this->request('GET', $path)->response()->getBody();

            foreach ($links as $link) {
                $this->assertStringNotContainsString($link, $body, $path);
            }
        }
        $this->assertStringNotContainsString('subscribers/export', (string) $this->request('GET', 'admin/subscribers')->response()->getBody());

        config(Demo::class)->enabled = false;
        $body                        = (string) $this->request('GET', 'admin/settings/general')->response()->getBody();

        foreach ($links as $link) {
            $this->assertStringContainsString($link, $body);
        }
        $this->assertStringContainsString('subscribers/export', (string) $this->request('GET', 'admin/subscribers')->response()->getBody());
    }

    public function testVisitorIpIsMaskedOnlyInDemo(): void
    {
        // 데모 관리자 계정은 다음 방문자도 쓰므로 앞 방문자의 IP 를 보여 주지 않는다
        $this->loginAs('관리자');
        $now = date('Y-m-d H:i:s');
        db_connect()->table('page_visits')->insert(['ip_address' => '203.0.113.7', 'uri' => '/', 'user_agent' => 'x', 'created_at' => $now]);
        db_connect()->table('admin_logs')->insert(['action' => 'update', 'target_type' => 'post', 'ip_address' => '203.0.113.7', 'created_at' => $now]);
        db_connect()->table('blocked_ips')->insert(['ip_address' => '203.0.113.7', 'reason' => 'auto', 'blocked_until' => date('Y-m-d H:i:s', time() + DAY)]);
        $paths = ['admin/stats/day/' . date('Y-m-d'), 'admin/logs', 'admin/blocked-ips'];
        $found = static fn (): int => model(AdminLogModel::class)->search('', '', '203.0.113', 1, 20)['total'];
        $this->assertSame(0, $found());

        foreach ($paths as $path) {
            $this->assertStringNotContainsString('203.0.113.7', (string) $this->request('GET', $path)->response()->getBody(), $path);
        }

        config(Demo::class)->enabled = false;

        foreach ($paths as $path) {
            $this->assertStringContainsString('203.0.113.7', (string) $this->request('GET', $path)->response()->getBody(), $path);
        }
        $this->assertSame(1, $found());
    }

    public function testSeederRefusesOutsideDemoMode(): void
    {
        config(Demo::class)->enabled = false;
        $this->expectException(RuntimeException::class);

        Database::seeder()->call(DemoSeeder::class);
    }

    private function assertSafeContent(string $html): void
    {
        $this->assertStringContainsString('소개 본문', $html);
        $this->assertDoesNotMatchRegularExpression('/<script|onerror|javascript:/i', $html);
    }
}
