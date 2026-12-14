<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Libraries\ThemeView;
use App\Models\BoardCategoryModel;
use App\Models\BoardModel;
use App\Models\PostModel;
use App\Models\SeriesModel;
use App\Models\SettingModel;
use Tests\Support\FeatureTestCase;

/**
 * 일간 크리스마스 특집호(ilgan-noel) 테마.
 *
 * @internal
 */
final class IlganNoelThemeTest extends FeatureTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        (new SettingModel())->saveSettings(['active_theme' => 'ilgan-noel']);
        // 앞선 테스트가 만든 공유 렌더러는 활성 테마를 기억하고 있다.
        $this->resetServices();
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        cache()->clean();
        $this->resetServices();
    }

    public function testIsBlogTheme(): void
    {
        $this->assertTrue(ThemeView::isBlogTheme('ilgan-noel'));
    }

    public function testHomeRendersThemeAndHidesEmptySections(): void
    {
        $body = $this->get('/')->getBody();

        $this->assertStringContainsString('themes/ilgan-noel/css/style.css', $body);
        $this->assertStringContainsString('class="skip-link"', $body);
        $this->assertStringContainsString('id="main-content"', $body);
        $this->assertStringContainsString('ix-garland', $body);
        $this->assertStringNotContainsString('ix-special', $body);
        $this->assertStringNotContainsString('ix-series', $body);
        $this->assertStringNotContainsString('ix-cats', $body);
    }

    public function testHomeShowsSpecialCornerForTaggedPosts(): void
    {
        $this->insertPost(['title' => '트리를 꺼낸 날', 'tags' => '크리스마스']);
        $this->insertPost(['title' => '평범한 글']);

        $body = $this->get('/')->getBody();

        $this->assertStringContainsString('ix-special', $body);
    }

    public function testListShowsCategoriesOnlyInMenubar(): void
    {
        $categoryId = (int) (new BoardCategoryModel())->insert([
            'board_id' => $this->boardId(),
            'name'     => '개발일지',
        ]);
        $this->insertPost(['title' => '목록 글', 'category_id' => $categoryId]);
        $this->insertPost(['title' => '비밀 목록 글', 'content' => '<p>감춰야 하는 본문</p>', 'is_secret' => 1]);

        $body = $this->get('/board/notice?category=' . $categoryId)->getBody();

        $this->assertStringContainsString('ix-cats', $body);
        $this->assertStringContainsString('ix-rows', $body);
        $this->assertStringNotContainsString('nav-pills', $body);

        $all = $this->get('/board/notice')->getBody();
        $this->assertStringNotContainsString('감춰야 하는 본문', $all);
    }

    public function testViewHasActionBarAboveAndBelow(): void
    {
        $id = $this->insertPost(['title' => '읽기 글']);

        $body = $this->get('/board/notice/' . $id)->getBody();

        $this->assertSame(1, substr_count($body, 'class="ix-actions"'));
        $this->assertSame(1, substr_count($body, 'class="ix-actions ix-actions--bottom"'));
        $this->assertStringContainsString('id="comments"', $body);
        $this->assertStringNotContainsString('ix-series-kicker', $body);
    }

    public function testHomeFollowsApprovedMockup(): void
    {
        $this->insertPost(['title' => '리드 글', 'content' => '<p><img src="/uploads/a.jpg">본문</p>']);
        $this->insertPost(['title' => '아래 글']);

        $body = $this->get('/')->getBody();

        foreach (['ix-sheet', 'ix-lead', 'ix-chacha-lead', 'LATEST', 'ix-notice', 'ix-footer-grid', 'ix-chacha'] as $needle) {
            $this->assertStringContainsString($needle, $body);
        }
    }

    public function testViewFollowsApprovedMockup(): void
    {
        $older = $this->insertPost(['title' => '이전 글감']);
        $id    = $this->insertPost(['title' => '읽기 글']);

        $body = $this->get('/board/notice/' . $id)->getBody();

        $this->assertGreaterThan($older, $id);

        foreach (['ix-article-head', 'ix-like', 'ix-prevnext', 'ix-comment-form', 'COMMENTS', 'name="captcha_answer"', 'name="website"'] as $needle) {
            $this->assertStringContainsString($needle, $body);
        }
    }

    public function testViewShowsSeriesBoxBelowHeadNotAboveTitle(): void
    {
        $id     = $this->insertPost(['title' => '연재 글']);
        $series = new SeriesModel();

        foreach (['첫 연재' => 'first', '둘째 연재' => 'second'] as $title => $slug) {
            $seriesId = (int) $series->insert(['slug' => $slug, 'title' => $title, 'status' => 'ongoing']);
            $series->attachPosts($seriesId, [$id]);
        }

        $body = $this->get('/board/notice/' . $id)->getBody();

        $this->assertSame(2, substr_count($body, 'class="series-nav '));
        $this->assertStringNotContainsString('ix-series-kicker', $body);
        $this->assertGreaterThan(strpos($body, 'ix-actions'), strpos($body, 'class="series-nav '));
    }

    private function boardId(): int
    {
        return (int) (new BoardModel())->getBySlug('notice')['id'];
    }

    /**
     * @param array<string, mixed> $data
     */
    private function insertPost(array $data): int
    {
        return (int) (new PostModel())->insert($data + [
            'board_id'    => $this->boardId(),
            'title'       => '제목',
            'content'     => '<p>본문</p>',
            'author_name' => '관리자',
        ]);
    }
}
