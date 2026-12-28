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
 * 밤의 피아노(nocturne) 블로그형 테마.
 *
 * @internal
 */
final class NocturneThemeTest extends FeatureTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        (new SettingModel())->saveSettings(['active_theme' => 'nocturne']);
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
        $this->assertTrue(ThemeView::isBlogTheme('nocturne'));
    }

    public function testEmptyHomeHidesSeriesAndCategories(): void
    {
        $body = $this->get('/')->getBody();

        $this->assertStringContainsString('themes/nocturne/css/style.css', $body);
        $this->assertStringContainsString('class="skip-link"', $body);
        $this->assertStringContainsString('id="main-content"', $body);
        $this->assertStringContainsString('nc-masthead', $body);
        $this->assertStringNotContainsString('nc-movements', $body);
        $this->assertStringNotContainsString('nc-cats', $body);
        $this->assertStringNotContainsString('nc-write', $body);
    }

    public function testHomeSplitsPostsIntoLeadAndSyncopatedColumns(): void
    {
        foreach (range(1, 9) as $i) {
            $this->insertPost(['title' => "글 {$i}번"]);
        }

        $body = $this->get('/')->getBody();

        $this->assertStringContainsString('class="nc-lead"', $body);
        $this->assertSame(3, substr_count($body, 'class="nc-swing__col"'));
        $this->assertSame(6, substr_count($body, '<article class="nc-post">'));
    }

    public function testShelfShowsAtMostEightSeries(): void
    {
        foreach (range(1, 9) as $i) {
            $this->makeSeries("연재 {$i}호", "s{$i}", [$this->insertPost(['title' => "연재글 {$i}"])]);
        }

        $body = $this->get('/')->getBody();

        $this->assertStringContainsString('nc-movements', $body);
        $this->assertSame(8, substr_count($body, '<a class="nc-movement"'));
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

        $this->assertStringContainsString('nc-talk', $body);
        $this->assertStringContainsString('잘 읽었습니다', $body);
        $this->assertStringContainsString('href="/board/notice/' . $postId . '#comments"', $body);
        $this->assertStringNotContainsString('홍길동', $body);
        $this->assertStringNotContainsString('숨긴 댓글', $body);
        $this->assertStringNotContainsString('비밀 댓글', $body);
    }

    public function testHomeWithoutCommentsHidesCommentSection(): void
    {
        $this->insertPost(['title' => '조용한 글']);

        $this->assertStringNotContainsString('nc-talk', (string) $this->get('/')->getBody());
    }

    public function testWriteButtonOnlyForLoggedInUser(): void
    {
        $body = $this->withSession(['user_id' => 1, 'user_nickname' => '웅파', 'user_role' => 'admin'])
            ->get('/')->getBody();
        $this->assertStringContainsString('nc-write', $body);
    }

    public function testListShowsCategoriesInMenubarAndSeriesName(): void
    {
        $categoryId = (int) (new BoardCategoryModel())->insert(['board_id' => $this->boardId(), 'name' => '개발일지']);
        $postId     = $this->insertPost(['title' => '목록 글', 'category_id' => $categoryId]);
        $this->insertPost(['title' => '비밀 목록 글', 'content' => '<p>감춰야 하는 본문</p>', 'is_secret' => 1]);
        $this->makeSeries('서버 일지', 'server', [$postId]);

        // 응답 본문은 한글이 숫자 엔티티로 담겨 오므로 풀어서 비교한다.
        $body = html_entity_decode((string) $this->get('/board/notice')->getBody());

        $this->assertStringContainsString('nc-cats', $body);
        $this->assertStringContainsString('nc-rows', $body);
        $this->assertStringContainsString('서버 일지', $body);
        $this->assertStringNotContainsString('감춰야 하는 본문', $body);
        $this->assertStringNotContainsString('nav-pills', $body);
    }

    public function testViewHasActionBarsAndSeriesRail(): void
    {
        $first  = $this->insertPost(['title' => '첫 회']);
        $second = $this->insertPost(['title' => '둘째 회']);
        $this->makeSeries('파는 일', 'sell', [$first, $second]);

        $body = $this->get('/board/notice/' . $second)->getBody();

        $this->assertStringContainsString('nc-arthead', $body);
        $this->assertStringContainsString('nc-actionbar', $body);
        $this->assertStringContainsString('nc-cat', $body);
        $this->assertStringContainsString('nc-rail', $body);
        $this->assertStringContainsString('nc-railbox', $body);
        $this->assertStringContainsString('id="comments"', $body);
    }

    public function testSeriesRailStartsBesideTitleAndHoldsEverySeries(): void
    {
        $id = $this->insertPost(['title' => '두 시리즈 글']);
        $this->makeSeries('파는 일', 'sell', [$id]);
        $this->makeSeries('만드는 일', 'make', [$id]);

        $body = (string) $this->get('/board/notice/' . $id)->getBody();

        // 글 머리가 격자 안에 있어야 레일이 제목 높이에서 시작한다
        $grid = strpos($body, 'class="nc-artgrid"');
        $head = strpos($body, 'class="nc-arthead"');
        $this->assertIsInt($grid);
        $this->assertIsInt($head);
        $this->assertLessThan($head, $grid);

        // 시리즈가 여럿이어도 고정되는 레일은 하나다
        $this->assertSame(1, substr_count($body, 'class="nc-rail"'));
        $this->assertSame(2, substr_count($body, 'class="nc-railbox"'));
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
