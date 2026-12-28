<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\SettingModel;
use Tests\Support\AdminTestCase;

/**
 * @internal
 */
final class SettingTest extends AdminTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        cache()->delete('site_settings');
    }

    public function testAdminSavesSettings(): void
    {
        $result = $this->withSession($this->adminSession)->post('admin/settings/general', [
            'site_name' => '내 회사',
            'site_desc' => '새 설명',
        ]);

        $result->assertRedirectTo('/admin/settings/general');

        $map = (new SettingModel())->getAllAsMap();
        $this->assertSame('내 회사', $map['site_name']);
        $this->assertSame('새 설명', $map['site_desc']);
    }

    public function testGeneralTabRendersMediaPickerControlsForImageFields(): void
    {
        $result = $this->withSession($this->adminSession)->get('admin/settings/general');

        $result->assertStatus(200);
        $result->assertSee('미디어에서 선택');
        $result->assertSee('직접 업로드');
    }

    public function testAdminCanToggleHomeSearchAndFooterNewsletter(): void
    {
        $this->withSession($this->adminSession)->get('admin/settings/general')->assertSee('메인 검색창 노출');
        $this->withSession($this->adminSession)->get('admin/settings/footer')->assertSee('푸터 새 글 알림 받기 노출');

        $home = $this->get('/');
        $this->assertStringContainsString('id="site-search-q"', $home->getBody());
        $this->assertStringContainsString('newsletter/subscribe', $home->getBody());

        (new SettingModel())->saveSettings(['show_home_search' => '0', 'show_footer_newsletter' => '0']);

        $home = $this->get('/');
        $this->assertStringNotContainsString('id="site-search-q"', $home->getBody());
        $this->assertStringNotContainsString('newsletter/subscribe', $home->getBody());
    }

    public function testWebhookUrlRejectsHttpAndInternalAddress(): void
    {
        foreach (['http://8.8.8.8/hook', 'https://10.0.0.5/hook'] as $url) {
            $this->withSession($this->adminSession)->post('admin/settings/notify', ['webhook_url' => $url]);
            $this->assertNotSame($url, (new SettingModel())->getAllAsMap()['webhook_url'] ?? '');
        }

        $this->withSession($this->adminSession)->post('admin/settings/notify', ['webhook_url' => 'https://8.8.8.8/hook']);
        $this->assertSame('https://8.8.8.8/hook', (new SettingModel())->getAllAsMap()['webhook_url'] ?? '');
    }

    public function testAdminCanToggleLatestHomeNotices(): void
    {
        $result = $this->withSession($this->adminSession)->get('admin/settings/general');

        $result->assertStatus(200);
        $result->assertSee('홈 최신 공지사항 표시');

        $result = $this->withSession($this->adminSession)->post('admin/settings/general', [
            'home_show_latest_notices' => '0',
        ]);

        $result->assertRedirectTo('/admin/settings/general');
        $this->assertSame('0', (new SettingModel())->getAllAsMap()['home_show_latest_notices']);
    }

    public function testAdminBlogHomePostLimitIsBounded(): void
    {
        $result = $this->withSession($this->adminSession)->post('admin/settings/general', [
            'blog_home_post_limit' => '1000',
        ]);

        $result->assertRedirectTo('/admin/settings/general');
        $this->assertSame('100', (new SettingModel())->getAllAsMap()['blog_home_post_limit']);
    }
}
