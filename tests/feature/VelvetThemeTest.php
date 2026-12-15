<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Libraries\ThemeView;
use App\Models\BoardCategoryModel;
use App\Models\BoardModel;
use App\Models\PostCommentModel;
use App\Models\PostModel;
use App\Models\SeriesModel;
use App\Models\SettingModel;
use Tests\Support\FeatureTestCase;

/**
 * 벨벳 소울(velvet) 블로그형 테마와 홈 시리즈 데이터(homeSeries).
 *
 * @internal
 */
final class VelvetThemeTest extends FeatureTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        (new SettingModel())->saveSettings(['active_theme' => 'velvet']);
        // 앞선 테스트가 만든 공유 렌더러는 활성 테마를 기억하고 있다.
        $this->resetServices();
        $this->mockSession();
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        cache()->clean();
        $this->resetServices();
    }

    public function testIsBlogTheme(): void
    {
        $this->assertTrue(ThemeView::isBlogTheme('velvet'));
    }

    public function testEmptyHomeHidesShelfAndCategories(): void
    {
        $body = $this->get('/')->getBody();

        $this->assertStringContainsString('themes/velvet/css/style.css', $body);
        $this->assertStringContainsString('class="skip-link"', $body);
        $this->assertStringContainsString('id="main-content"', $body);
        $this->assertStringContainsString('vl-masthead', $body);
        $this->assertStringNotContainsString('vl-sides', $body);
        $this->assertStringNotContainsString('vl-cats', $body);
        $this->assertStringNotContainsString('vl-staff', $body);
    }

    public function testHomeSplitsPostsIntoLeadAndTracklist(): void
    {
        foreach (range(1, 9) as $i) {
            $this->insertPost(['title' => "글 {$i}번"]);
        }

        $body = $this->get('/')->getBody();

        $this->assertStringContainsString('vl-lead', $body);
        $this->assertStringContainsString('vl-tracklist', $body);
        $this->assertSame(6, substr_count($body, 'class="vl-no"'));
    }

    public function testShelfShowsAtMostEightSeries(): void
    {
        foreach (range(1, 9) as $i) {
            $this->makeSeries("연재 {$i}호", "s{$i}", [$this->insertPost(['title' => "연재글 {$i}"])]);
        }

        $body = $this->get('/')->getBody();

        $this->assertStringContainsString('vl-sides', $body);
        $this->assertSame(8, substr_count($body, '<a class="vl-spine"'));
        $this->assertStringContainsString('href="/series/s9"', $body);
        $this->assertStringNotContainsString('href="/series/s1"', $body);
        $this->assertStringContainsString('href="/series"', $body);
    }

    public function testHomeShowsRecentPublicCommentsOnly(): void
    {
        $postId   = $this->insertPost(['title' => '댓글 달린 글']);
        $secretId = $this->insertPost(['title' => '비밀 글', 'is_secret' => 1]);
        $comments = new PostCommentModel();
        $comments->insert(['post_id' => $postId, 'content' => '잘 읽었습니다', 'author_name' => '홍길동']);
        $comments->insert(['post_id' => $postId, 'content' => '숨긴 댓글', 'author_name' => '홍길동', 'is_active' => 0]);
        $comments->insert(['post_id' => $secretId, 'content' => '비밀 댓글', 'author_name' => '홍길동']);

        $body = html_entity_decode((string) $this->get('/')->getBody());

        $this->assertStringContainsString('vl-recent-comments', $body);
        $this->assertStringContainsString('잘 읽었습니다', $body);
        $this->assertStringContainsString('href="/board/notice/' . $postId . '#comments"', $body);
        $this->assertStringNotContainsString('홍길동', $body);
        $this->assertStringNotContainsString('숨긴 댓글', $body);
        $this->assertStringNotContainsString('비밀 댓글', $body);
    }

    public function testHomeWithoutCommentsHidesCommentSection(): void
    {
        $this->insertPost(['title' => '조용한 글']);

        $this->assertStringNotContainsString('vl-recent-comments', (string) $this->get('/')->getBody());
    }

    public function testNoNocturneElementsInHeader(): void
    {
        $body = $this->withSession(['user_id' => 1, 'user_nickname' => '웅파', 'user_role' => 'admin'])
            ->get('/')->getBody();
        $this->assertStringContainsString('vl-masthead', $body);
        $this->assertStringContainsString('vl-menu', $body);
    }

    public function testListShowsCategoriesInMenubarWithoutRowChips(): void
    {
        $categoryId = (int) (new BoardCategoryModel())->insert(['board_id' => $this->boardId(), 'name' => '개발일지']);
        $postId     = $this->insertPost(['title' => '목록 글', 'category_id' => $categoryId]);
        $this->insertPost(['title' => '비밀 목록 글', 'content' => '<p>감춰야 하는 본문</p>', 'is_secret' => 1]);
        $this->makeSeries('서버 일지', 'server', [$postId]);

        // 응답 본문은 한글이 숫자 엔티티로 담겨 오므로 풀어서 비교한다.
        $body = html_entity_decode((string) $this->get('/board/notice')->getBody());

        $this->assertStringContainsString('vl-cats', $body);
        $this->assertStringContainsString('vl-post-row', $body);
        $this->assertStringContainsString('vl-list-bar', $body);
        $this->assertStringNotContainsString('서버 일지', $body);
        $this->assertStringNotContainsString('vl-cat-label', $body);
        $this->assertStringNotContainsString('감춰야 하는 본문', $body);
        $this->assertStringNotContainsString('nav-pills', $body);
    }

    public function testViewHasActionBarsAndSeriesLabel(): void
    {
        $first  = $this->insertPost(['title' => '첫 회']);
        $second = $this->insertPost(['title' => '둘째 회']);
        $this->makeSeries('파는 일', 'sell', [$first, $second]);

        $body = $this->get('/board/notice/' . $second)->getBody();

        $this->assertStringContainsString('vl-byline', $body);
        $this->assertStringContainsString('vl-action-bar', $body);
        $this->assertStringContainsString('vl-kicker', $body);
        $this->assertStringContainsString('data-share-copy', $body);
        $this->assertStringContainsString('id="share-btn"', $body);
        $this->assertStringContainsString('vl-prev-next', $body);
        $this->assertStringNotContainsString('vl-rail', $body);
        $this->assertStringContainsString('id="comments"', $body);
    }

    public function testSeriesTitlesForPosts(): void
    {
        $id = $this->insertPost(['title' => '묶인 글']);
        $this->makeSeries('묶음', 'bundle', [$id]);

        $this->assertSame([$id => '묶음'], (new SeriesModel())->titlesForPosts([$id, 999999]));
        $this->assertSame([], (new SeriesModel())->titlesForPosts([]));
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

    /**
     * @param list<int> $postIds
     */
    private function makeSeries(string $title, string $slug, array $postIds): void
    {
        $model = new SeriesModel();
        $id    = (int) $model->insert(['title' => $title, 'slug' => $slug]);
        $model->attachPosts($id, $postIds);
    }
}
