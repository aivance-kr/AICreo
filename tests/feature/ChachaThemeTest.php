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
 * 차차의 낮잠(chacha) 블로그형 테마.
 *
 * @internal
 */
final class ChachaThemeTest extends FeatureTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        (new SettingModel())->saveSettings(['active_theme' => 'chacha']);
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
        $this->assertTrue(ThemeView::isBlogTheme('chacha'));
    }

    public function testEmptyHomeShowsThemeLabelAndHidesEmptySections(): void
    {
        $body = html_entity_decode((string) $this->get('/')->getBody());

        $this->assertStringContainsString('themes/chacha/css/style.css', $body);
        $this->assertStringContainsString('class="skip-link"', $body);
        $this->assertStringContainsString('id="main-content"', $body);
        $this->assertStringContainsString('THEME · chacha', $body);
        $this->assertStringContainsString('cc-masthead-row', $body);
        $this->assertStringContainsString('/themes/chacha/img/chacha-hero.webp', $body);
        $this->assertStringContainsString('/themes/chacha/img/chacha-face.webp', $body);
        // 빈 섹션은 그리지 않고, 홈에는 카테고리를 두지 않는다
        $this->assertStringNotContainsString('class="cc-shelf"', $body);
        $this->assertStringNotContainsString('class="cc-comments"', $body);
        $this->assertStringNotContainsString('class="cc-pair"', $body);
        $this->assertStringNotContainsString('cc-cat-group', $body);
    }

    public function testHeroHasDayImageForLightAndKeepsNightImageForDark(): void
    {
        $body = (string) $this->get('/')->getBody();

        $this->assertMatchesRegularExpression('#<img class="cc-hero__day" src="/themes/chacha/img/chacha-hero-day\.webp"#', $body);
        $this->assertMatchesRegularExpression('#<img class="cc-hero__night" src="/themes/chacha/img/chacha-hero\.webp"#', $body);
        $this->assertSame([900, 900], array_slice((array) getimagesize(FCPATH . 'themes/chacha/img/chacha-hero-day.webp'), 0, 2));

        // head 가 정한 data-bs-theme 값만 보고 한 장을 고른다
        $css = (string) file_get_contents(FCPATH . 'themes/chacha/css/style.css');
        $this->assertStringContainsString('.cc-hero .cc-hero__night { display: none; }', $css);
        $this->assertStringContainsString('[data-bs-theme="dark"] .cc-hero .cc-hero__day { display: none; }', $css);
        $this->assertStringContainsString('[data-bs-theme="dark"] .cc-hero .cc-hero__night { display: block; }', $css);
    }

    public function testMenubarHasHomeAndSearchButNoAdmin(): void
    {
        $body = (string) $this->withSession(['user_id' => 1, 'user_nickname' => '웅파', 'user_role' => 'admin'])
            ->get('/')->getBody();

        $start = strpos($body, '<nav class="cc-menubar"');
        $this->assertIsInt($start);
        $menubar = substr($body, $start, (int) strpos($body, '</nav>', $start) - $start);

        $this->assertStringContainsString('cc-menu-home', $menubar);
        $this->assertStringContainsString('cc-menu-search', $menubar);
        $this->assertStringNotContainsString('href="/admin', $menubar);
        // 관리자 링크는 제호 줄 계정 링크에만 있다
        $this->assertStringContainsString('cc-account-links', $body);
        $this->assertStringContainsString('href="/write"', $body);
    }

    public function testHomeShowsPairIndexAndShelf(): void
    {
        foreach (range(1, 9) as $i) {
            $this->makeSeries("연재 {$i}호", "s{$i}", [$this->insertPost(['title' => "연재글 {$i}"])]);
        }

        $body = (string) $this->get('/')->getBody();

        $this->assertSame(2, substr_count($body, '<article class="cc-pair-card'));
        $this->assertStringContainsString('class="cc-toc"', $body);
        $this->assertSame(8, substr_count($body, '<a class="cc-spine"'));
        $this->assertStringContainsString('href="/series/s9"', $body);
        $this->assertStringNotContainsString('href="/series/s1"', $body);
    }

    public function testHomePairShowsNewestPostsInLeadCategory(): void
    {
        $nap   = (int) (new BoardCategoryModel())->insert(['board_id' => $this->boardId(), 'name' => '낮잠']);
        $other = (int) (new BoardCategoryModel())->insert(['board_id' => $this->boardId(), 'name' => '산책']);
        $this->insertPost(['title' => '낮잠 오래된 글', 'category_id' => $nap]);
        $this->insertPost(['title' => '낮잠 둘째 글', 'category_id' => $nap]);
        $this->insertPost(['title' => '낮잠 첫째 글', 'category_id' => $nap]);
        $this->insertPost(['title' => '산책 글', 'category_id' => $other]);
        $this->insertPost(['title' => '분류 없는 글']);
        $this->insertPost(['title' => '대표 낮잠 글', 'category_id' => $nap]);

        $body = html_entity_decode((string) $this->get('/')->getBody());
        $this->assertSame(1, preg_match('/<div class="cc-pair">(.*?)<\/section>/s', $body, $m));

        $this->assertStringContainsString('낮잠 첫째 글', $m[1]);
        $this->assertStringContainsString('낮잠 둘째 글', $m[1]);
        $this->assertStringNotContainsString('산책 글', $m[1]);
        $this->assertStringNotContainsString('분류 없는 글', $m[1]);
        $this->assertStringNotContainsString('대표 낮잠 글', $m[1]);
    }

    public function testHomePairFillsWithOtherPostsWhenCategoryIsShort(): void
    {
        $nap = (int) (new BoardCategoryModel())->insert(['board_id' => $this->boardId(), 'name' => '낮잠']);
        $this->insertPost(['title' => '분류 없는 글']);
        $this->insertPost(['title' => '낮잠 이전 글', 'category_id' => $nap]);
        $this->insertPost(['title' => '대표 낮잠 글', 'category_id' => $nap]);

        $body = html_entity_decode((string) $this->get('/')->getBody());
        $this->assertSame(1, preg_match('/<div class="cc-pair">(.*?)<\/section>/s', $body, $m));

        $this->assertSame(2, substr_count($m[1], '<article class="cc-pair-card'));
        $this->assertMatchesRegularExpression('/낮잠 이전 글.*분류 없는 글/s', $m[1]);
    }

    public function testHomeLeadShowsNewestPostWithImageAndExcerptOnce(): void
    {
        $this->insertPost(['title' => '예전 글', 'created_at' => '2026-01-01 09:00:00']);
        $this->insertPost([
            'title'      => '가장 새 글',
            'content'    => '<p>차차가 창가에서 낮잠을 잔다.</p><img src="/uploads/editor/nap.jpg" alt="">',
            'created_at' => '2026-02-01 09:00:00',
        ]);

        $body = html_entity_decode((string) $this->get('/')->getBody());

        $this->assertMatchesRegularExpression('/<article class="cc-lead">.*?가장 새 글/s', $body);
        $this->assertStringContainsString('src="/uploads/editor/nap.jpg"', $body);
        $this->assertStringContainsString('차차가 창가에서 낮잠을 잔다.', $body);
        $this->assertSame(1, substr_count($body, '>가장 새 글<'));
    }

    public function testHomeLeadHidesSecretPostImageAndExcerpt(): void
    {
        $this->insertPost([
            'title'     => '비밀 새 글',
            'content'   => '<p>숨길 본문</p><img src="/uploads/editor/secret.jpg" alt="">',
            'is_secret' => 1,
        ]);

        $body = html_entity_decode((string) $this->get('/')->getBody());

        $this->assertStringNotContainsString('비밀 새 글', $body);
        $this->assertStringNotContainsString('secret.jpg', $body);
        $this->assertStringNotContainsString('숨길 본문', $body);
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

        $this->assertStringContainsString('class="cc-comments"', $body);
        $this->assertStringContainsString('잘 읽었습니다', $body);
        $this->assertStringContainsString('href="/board/notice/' . $postId . '#comments"', $body);
        $this->assertStringNotContainsString('숨긴 댓글', $body);
        $this->assertStringNotContainsString('비밀 댓글', $body);
    }

    public function testListShowsCategoriesInMenubarWithPawOnActive(): void
    {
        $categoryId = (int) (new BoardCategoryModel())->insert(['board_id' => $this->boardId(), 'name' => '개발일지']);
        $this->insertPost(['title' => '목록 글', 'category_id' => $categoryId]);
        $this->insertPost(['title' => '공지 글', 'is_notice' => 1]);
        $this->insertPost(['title' => '비밀 목록 글', 'content' => '<p>감춰야 하는 본문</p>', 'is_secret' => 1]);

        $body = html_entity_decode((string) $this->get('/board/notice?category=' . $categoryId)->getBody());

        $start = strpos($body, '<nav class="cc-menubar"');
        $this->assertIsInt($start);
        $menubar = substr($body, $start, (int) strpos($body, '</nav>', $start) - $start);
        $this->assertStringContainsString('cc-cat-group', $menubar);
        $this->assertMatchesRegularExpression('#cc-cat-item active"[^>]*>\s*<svg class="cc-paw-ico"#', $menubar);
        $this->assertSame(1, substr_count($body, 'class="cc-paw-ico"') - substr_count($body, 'cc-notice-row'));
        $this->assertStringContainsString('cc-post-row', $body);
        $this->assertStringNotContainsString('감춰야 하는 본문', $body);
    }

    public function testViewRailHoldsSeriesAndLatestComments(): void
    {
        $first  = $this->insertPost(['title' => '첫 회']);
        $second = $this->insertPost(['title' => '둘째 회', 'content' => '<h2>소제목</h2><p>본문</p>']);
        $this->makeSeries('파는 일', 'sell', [$first, $second]);
        $this->makeSeries('만드는 일', 'make', [$second]);
        (new PostCommentModel())->insert(['post_id' => $first, 'content' => '레일 댓글', 'author_name' => '손님']);

        $body = html_entity_decode((string) $this->get('/board/notice/' . $second)->getBody());

        $this->assertStringContainsString('class="cc-article-layout"', $body);
        $this->assertSame(1, substr_count($body, '<aside class="cc-article-rail"'));
        $this->assertSame(2, substr_count($body, 'cc-series-block'));
        // 모바일에서 그리드 한 칸에 겹치지 않도록 묶음은 하나여야 한다
        $this->assertSame(1, substr_count($body, 'class="cc-series-group"'));
        $this->assertStringContainsString('aria-current="page"', $body);
        $this->assertStringContainsString('cc-latest-block', $body);
        $this->assertStringContainsString('레일 댓글', $body);
        $this->assertStringContainsString('id="cc-toc"', $body);
        // 위·아래 같은 행동줄(공감·공유)
        $this->assertSame(2, substr_count($body, 'class="cc-action-row"'));
        $this->assertStringContainsString('id="comments"', $body);
    }

    public function testViewWithoutSeriesHidesSeriesBlock(): void
    {
        $id = $this->insertPost(['title' => '홀로 글']);

        $body = (string) $this->get('/board/notice/' . $id)->getBody();

        $this->assertStringNotContainsString('cc-series-block', $body);
        $this->assertStringNotContainsString('cc-latest-block', $body);
    }

    public function testViewShowsListLinkAndPrevBeforeNext(): void
    {
        $prev = $this->insertPost(['title' => '앞 글']);
        $id   = $this->insertPost(['title' => '가운데 글']);
        $this->insertPost(['title' => '뒤 글']);

        $body = (string) $this->get('/board/notice/' . $id)->getBody();

        $this->assertStringContainsString('class="cc-list-back"', $body);
        $this->assertMatchesRegularExpression('#class="cc-list-back">\s*<a class="cc-action-btn" href="/board/notice"#', $body);
        $prevAt = strpos($body, 'rel="prev"');
        $nextAt = strpos($body, 'rel="next"');
        $this->assertIsInt($prevAt);
        $this->assertIsInt($nextAt);
        // 이전 글이 왼쪽(먼저), 다음 글이 오른쪽
        $this->assertLessThan($nextAt, $prevAt);
        $this->assertStringContainsString('/board/notice/' . $prev, $body);
    }

    public function testViewShowsOwnerActionsForAdmin(): void
    {
        $id = $this->insertPost(['title' => '수정할 글']);

        $body = (string) $this->withSession(['user_id' => 1, 'user_nickname' => '웅파', 'user_role' => 'admin'])
            ->get('/board/notice/' . $id)->getBody();

        // 제목 아래·본문 끝 행동줄 두 곳에 수정·삭제
        $this->assertSame(2, substr_count($body, 'href="/board/notice/' . $id . '/edit'));
        $this->assertSame(2, substr_count($body, 'action="/board/notice/' . $id . '/delete'));
    }

    public function testListShowsWriteButtonOnlyWhenLoggedIn(): void
    {
        $this->assertStringNotContainsString('href="/board/notice/write"', (string) $this->get('/board/notice')->getBody());

        $body = (string) $this->withSession(['user_id' => 1, 'user_nickname' => '웅파', 'user_role' => 'admin'])
            ->get('/board/notice')->getBody();
        $this->assertStringContainsString('href="/board/notice/write"', $body);
    }

    /**
     * 닫히지 않은 주석이 뒤따르는 @media 시작을 삼키면 모바일 규칙이 데스크톱에 새어 나온다(#802).
     */
    public function testThemeStylesheetsHaveNoUnclosedComments(): void
    {
        foreach (glob(FCPATH . 'themes/*/css/*.css') ?: [] as $file) {
            $css = (string) file_get_contents($file);
            $this->assertDoesNotMatchRegularExpression('#/\*(?:(?!\*/).)*?/\*#s', $css, basename(dirname($file, 2)) . ': 주석 안에 /* 가 다시 열림');

            $stripped = (string) preg_replace('#/\*.*?\*/#s', '', $css);
            $depth    = 0;
            $min      = 0;

            foreach (str_split($stripped) as $ch) {
                $depth += $ch === '{' ? 1 : ($ch === '}' ? -1 : 0);
                $min = min($min, $depth);
            }
            $this->assertSame([0, 0], [$min, $depth], basename(dirname($file, 2)) . ': 중괄호 짝이 맞지 않음');
        }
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
