<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\BoardCategoryModel;
use App\Models\BoardModel;
use App\Models\PostCommentModel;
use App\Models\PostLikeModel;
use App\Models\PostModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use Tests\Support\FeatureTestCase;

/**
 * @internal
 */
final class BoardControllerTest extends FeatureTestCase
{
    private function boardId(string $slug): int
    {
        return (int) (new BoardModel())->getBySlug($slug)['id'];
    }

    private function guestCommentPostId(): int
    {
        return (int) (new PostModel())->insert([
            'board_id'    => $this->boardId('qna'),
            'title'       => '댓글 테스트 글',
            'content'     => '댓글 테스트 본문',
            'author_name' => '작성자',
        ], true);
    }

    /**
     * @return array{question: string, answer: int, issued_at: int}
     */
    private function guestCommentCaptcha(int $answer): array
    {
        return ['question' => '2 + 3 = ?', 'answer' => $answer, 'issued_at' => time()];
    }

    public function testListPageLoads(): void
    {
        $this->get('board/notice')->assertStatus(200);
    }

    public function testUnknownBoardThrowsNotFound(): void
    {
        $this->expectException(PageNotFoundException::class);
        $this->get('board/does-not-exist');
    }

    public function testListSkinDefaultRendersTable(): void
    {
        $result = $this->get('board/free');

        $result->assertStatus(200);
        $result->assertSee('board-table');
    }

    public function testListSkinBlogRendersCardsWithThumbnail(): void
    {
        $boardId = $this->boardId('free');
        (new BoardModel())->update($boardId, ['list_skin' => 'blog']);
        (new PostModel())->insert([
            'board_id'    => $boardId,
            'title'       => '블로그 스킨 글',
            'content'     => '<p>본문</p><img src="/uploads/board/images/2026/09/thumb.jpg">',
            'author_name' => '테스터',
            'ip_address'  => '127.0.0.1',
        ]);

        $result = $this->get('board/free');

        $result->assertStatus(200);
        $result->assertSee('board-list-blog');
        $result->assertSee('/uploads/board/images/2026/09/thumb.jpg');
    }

    public function testListSkinGalleryRendersImageGrid(): void
    {
        $boardId = $this->boardId('free');
        (new BoardModel())->update($boardId, ['list_skin' => 'gallery']);
        (new PostModel())->insert([
            'board_id'    => $boardId,
            'title'       => '갤러리 스킨 글',
            'content'     => '<img src="/uploads/board/images/2026/09/gallery.jpg">',
            'author_name' => '테스터',
            'ip_address'  => '127.0.0.1',
        ]);

        $result = $this->get('board/free');

        $result->assertStatus(200);
        $result->assertSee('board-list-gallery');
        $result->assertSee('/uploads/board/images/2026/09/gallery.jpg');
    }

    public function testGuestCannotOpenAdminOnlyWriteForm(): void
    {
        // notice 게시판은 write_permission = admin
        $result = $this->get('board/notice/write');

        $result->assertRedirectTo('/auth/login');
    }

    public function testGuestCanOpenGuestWriteForm(): void
    {
        // qna 게시판은 write_permission = guest
        $this->get('board/qna/write')->assertStatus(200);
    }

    public function testGuestCanCreatePostOnGuestBoard(): void
    {
        $result = $this->post('board/qna/write', [
            'title'           => '게스트 문의',
            'content'         => '문의 내용입니다.',
            'author_name'     => '비회원',
            'author_password' => '1234',
        ]);

        $result->assertRedirect();
        $this->assertSame(1, (new PostModel())
            ->where('board_id', $this->boardId('qna'))
            ->where('title', '게스트 문의')
            ->countAllResults());
    }

    public function testGuestPostRequiresTitle(): void
    {
        $result = $this->post('board/qna/write', [
            'title'           => '',
            'content'         => '제목 없는 글',
            'author_name'     => '비회원',
            'author_password' => '1234',
        ]);

        $result->assertRedirect();
        $this->assertSame(0, (new PostModel())
            ->where('content', '제목 없는 글')
            ->countAllResults());
    }

    public function testMemberCanCreatePostOnMemberBoard(): void
    {
        // free 게시판은 write_permission = member
        $result = $this->withSession([
            'user_id'       => 1,
            'user_nickname' => '관리자',
            'user_role'     => 'admin',
        ])->post('board/free/write', [
            'title'   => '회원 글',
            'content' => '회원만 쓸 수 있는 글',
        ]);

        $result->assertRedirect();
        $this->assertSame(1, (new PostModel())
            ->where('board_id', $this->boardId('free'))
            ->where('title', '회원 글')
            ->countAllResults());
    }

    public function testWriteChooseListsWritableBoardsForAdmin(): void
    {
        $body = $this->withSession([
            'user_id'       => 1,
            'user_nickname' => '관리자',
            'user_role'     => 'admin',
        ])->get('write')->getBody();

        $this->assertStringContainsString('/board/notice/write', $body);
        $this->assertStringContainsString('/board/free/write', $body);
    }

    public function testWriteChooseHidesBoardsViewerCannotRead(): void
    {
        (new BoardModel())->update($this->boardId('qna'), ['read_permission' => 'admin', 'write_permission' => 'guest']);

        $body = $this->withSession([
            'user_id'       => 2,
            'user_nickname' => '회원',
            'user_role'     => 'member',
        ])->get('write')->getBody();

        $this->assertStringNotContainsString('/board/qna/write', $body);
    }

    public function testWriteChooseRedirectsGuestToLoginWhenNoWritableBoard(): void
    {
        (new BoardModel())->builder()->update(['write_permission' => 'admin']);

        $this->get('write')->assertRedirectTo('/auth/login');
    }

    public function testWriteFormUploadsPastedImagesBeforeSubmit(): void
    {
        $body = $this->withSession([
            'user_id'       => 1,
            'user_nickname' => '관리자',
            'user_role'     => 'admin',
        ])->get('board/free/write')->getBody();

        $this->assertStringContainsString('automatic_uploads: true', $body);
        $this->assertStringContainsString('await hugerte.activeEditor.uploadImages()', $body);
        $this->assertStringContainsString("fetch('/board/image-upload'", $body);
    }

    public function testWriteFormOffersVideoUploadToMembersOnly(): void
    {
        $body = (string) $this->withSession([
            'user_id'       => 1,
            'user_nickname' => '관리자',
            'user_role'     => 'admin',
        ])->get('board/free/write')->getBody();

        $this->assertStringContainsString('link image videoupload table', $body);
        $this->assertStringContainsString('js/editor-video.js', $body);
    }

    public function testGuestWriteFormHasNoVideoUpload(): void
    {
        $body = (string) $this->get('board/qna/write')->getBody();

        $this->assertStringContainsString('link image table', $body);
        $this->assertStringNotContainsString('js/editor-video.js', $body);
    }

    public function testVideoUploadRequiresLogin(): void
    {
        $result = $this->post('board/video-upload');

        $result->assertStatus(403);
        $this->assertArrayHasKey('csrf_hash', json_decode((string) $result->getJSON(), true));
    }

    public function testVideoUploadWithoutFileReturnsError(): void
    {
        $this->withSession([
            'user_id'       => 1,
            'user_nickname' => '관리자',
            'user_role'     => 'admin',
        ])->post('board/video-upload')->assertStatus(400);
    }

    public function testViewIncrementsViewCount(): void
    {
        $postModel = new PostModel();
        $postId    = (int) $postModel->insert([
            'board_id'    => $this->boardId('qna'),
            'title'       => '조회수 글',
            'content'     => '본문',
            'author_name' => '작성자',
            'is_notice'   => 0,
        ]);

        $this->get("board/qna/{$postId}")->assertStatus(200);

        $this->assertSame(1, (int) $postModel->find($postId)['views']);
    }

    public function testViewLoadsImageViewerForOriginalImages(): void
    {
        $postId = (int) (new PostModel())->insert([
            'board_id'    => $this->boardId('qna'),
            'title'       => '이미지 글',
            'content'     => '<p><img src="/uploads/board/images/2026/11/thumbs/a.png" alt="사진"></p>',
            'author_name' => '작성자',
        ]);

        $body = $this->get("board/qna/{$postId}")->getBody();

        $this->assertStringContainsString('js/post-image-viewer.js', $body);
        $this->assertStringContainsString('/uploads/board/images/2026/11/thumbs/a.png', $body);
    }

    public function testShortUrlRedirectsToPostView(): void
    {
        $postId = (int) (new PostModel())->insert([
            'board_id'    => $this->boardId('qna'),
            'title'       => '짧은 주소 글',
            'content'     => '본문',
            'author_name' => '작성자',
        ]);

        $this->get((string) $postId)->assertRedirectTo("/board/qna/{$postId}");
    }

    public function testShortUrlForSecretPostThrowsNotFound(): void
    {
        $postId = (int) (new PostModel())->insert([
            'board_id'    => $this->boardId('qna'),
            'title'       => '비밀 글',
            'content'     => '본문',
            'author_name' => '작성자',
            'is_secret'   => 1,
        ]);

        $this->expectException(PageNotFoundException::class);
        $this->get((string) $postId);
    }

    public function testShortUrlForMissingPostThrowsNotFound(): void
    {
        $this->expectException(PageNotFoundException::class);
        $this->get('99999999');
    }

    public function testViewShowsShortUrlShareButton(): void
    {
        $postId = (int) (new PostModel())->insert([
            'board_id'    => $this->boardId('qna'),
            'title'       => '공유 글',
            'content'     => '본문',
            'author_name' => '작성자',
        ]);

        $result = $this->get("board/qna/{$postId}");

        $result->assertStatus(200);
        $result->assertSee('share-btn');
    }

    public function testViewShareButtonsUseCanonicalUrl(): void
    {
        $postId = (int) (new PostModel())->insert([
            'board_id'    => $this->boardId('qna'),
            'title'       => '공유 글',
            'content'     => '본문',
            'author_name' => '작성자',
        ]);
        $canonical = base_url("board/qna/{$postId}");

        $result = $this->get("board/qna/{$postId}");

        // 링크 복사는 짧은 주소, SNS 공유는 canonical
        $result->assertSee('id="share-btn" data-url="' . base_url((string) $postId) . '"');
        $result->assertSee('twitter.com/intent/tweet?url=' . rawurlencode($canonical));
        $result->assertSee('facebook.com/sharer/sharer.php?u=' . rawurlencode($canonical));
        $result->assertDontSee('data-kakao-share');
    }

    public function testViewShowsKakaoShareOnlyWhenJsKeyConfigured(): void
    {
        $postId = (int) (new PostModel())->insert([
            'board_id'    => $this->boardId('qna'),
            'title'       => '공유 글',
            'content'     => '본문',
            'author_name' => '작성자',
        ]);

        putenv('KAKAO_JS_KEY=test-js-key');

        try {
            $result = $this->get("board/qna/{$postId}");
        } finally {
            putenv('KAKAO_JS_KEY');
        }

        $result->assertSee('data-kakao-share');
        $result->assertSee('data-kakao-key="test-js-key"');
    }

    public function testViewIncludesReadingProgressAndTocScript(): void
    {
        $postId = (int) (new PostModel())->insert([
            'board_id'    => $this->boardId('qna'),
            'title'       => '목차 글',
            'content'     => '<h2>첫째</h2><p>본문</p><h2>둘째</h2><p>본문</p>',
            'author_name' => '작성자',
        ]);

        $body = $this->get("board/qna/{$postId}")->getBody();

        $this->assertStringContainsString('class="post-progress"', $body);
        $this->assertStringContainsString('js/post-toc.js', $body);
    }

    public function testLikeTogglesAndViewShowsCount(): void
    {
        $postId = (int) (new PostModel())->insert([
            'board_id'    => $this->boardId('qna'),
            'title'       => '좋아요 글',
            'content'     => '본문',
            'author_name' => '작성자',
        ]);

        $this->post("board/qna/{$postId}/like")->assertRedirect();
        $this->assertSame(1, (new PostLikeModel())->countByPost($postId));
        $this->assertStringContainsString('aria-pressed="true"', $this->get("board/qna/{$postId}")->getBody());

        $this->post("board/qna/{$postId}/like");
        $this->assertSame(0, (new PostLikeModel())->countByPost($postId));
    }

    public function testLikeOnHiddenPostIsNotFound(): void
    {
        $postId = (int) (new PostModel())->insert([
            'board_id'    => $this->boardId('qna'),
            'title'       => '숨김 글',
            'content'     => '본문',
            'author_name' => '작성자',
            'is_active'   => 0,
        ]);

        $this->expectException(PageNotFoundException::class);
        $this->post("board/qna/{$postId}/like");
    }

    public function testViewUsesDedicatedContentLayoutClass(): void
    {
        $postModel = new PostModel();
        $postId    = (int) $postModel->insert([
            'board_id'    => $this->boardId('qna'),
            'title'       => '본문 표시 글',
            'content'     => "첫 번째 줄\n<img src=\"/uploads/example.jpg\" alt=\"예시\">\n마지막 줄",
            'author_name' => '작성자',
            'is_notice'   => 0,
        ]);

        $body = $this->get("board/qna/{$postId}")->getBody();

        $this->assertStringContainsString('class="post-content board-post-content"', $body);
        $this->assertStringContainsString('<img src="/uploads/example.jpg"', $body);
    }

    public function testGuestCommentFormShowsSpamPreventionFields(): void
    {
        $postId = $this->guestCommentPostId();

        $body = $this->get("board/qna/{$postId}")->getBody();

        $this->assertStringContainsString('comment-captcha-answer', $body);
        $this->assertStringContainsString('name="website"', $body);
    }

    public function testGuestCommentRequiresCorrectCaptcha(): void
    {
        $postId = $this->guestCommentPostId();

        $result = $this->withSession([
            'guest_comment_captcha_' . $postId => $this->guestCommentCaptcha(5),
        ])->post("board/qna/{$postId}/comment", [
            'author_name'     => '비회원',
            'author_password' => '1234',
            'content'         => '캡차가 틀린 댓글',
            'captcha_answer'  => '4',
        ]);

        $result->assertRedirect();
        $this->assertSame(0, (new PostCommentModel())->where('post_id', $postId)->countAllResults());
    }

    public function testGuestCommentRejectsHoneypotSubmission(): void
    {
        $postId = $this->guestCommentPostId();

        $result = $this->withSession([
            'guest_comment_captcha_' . $postId => $this->guestCommentCaptcha(5),
        ])->post("board/qna/{$postId}/comment", [
            'author_name'     => '비회원',
            'author_password' => '1234',
            'content'         => '봇이 쓴 댓글',
            'captcha_answer'  => '5',
            'website'         => 'https://spam.example',
        ]);

        $result->assertRedirect();
        $this->assertSame(0, (new PostCommentModel())->where('post_id', $postId)->countAllResults());
    }

    public function testGuestCommentStoresWithCorrectCaptcha(): void
    {
        $postId = $this->guestCommentPostId();

        $result = $this->withSession([
            'guest_comment_captcha_' . $postId => $this->guestCommentCaptcha(5),
        ])->post("board/qna/{$postId}/comment", [
            'author_name'     => '비회원',
            'author_password' => '1234',
            'content'         => '캡차를 통과한 댓글',
            'captcha_answer'  => '5',
        ]);

        $result->assertRedirect();
        $this->assertSame(1, (new PostCommentModel())->where('post_id', $postId)->countAllResults());
    }

    public function testGuestCommentAllowedWhenBoardWriteRequiresMember(): void
    {
        $postId = $this->guestCommentPostId();
        (new BoardModel())->update($this->boardId('qna'), ['write_permission' => 'member']);

        $this->withSession([
            'guest_comment_captcha_' . $postId => $this->guestCommentCaptcha(5),
        ])->post("board/qna/{$postId}/comment", [
            'author_name'     => '비회원',
            'author_password' => '1234',
            'content'         => '글쓰기 member 게시판 비회원 댓글',
            'captcha_answer'  => '5',
        ]);

        $this->assertSame(1, (new PostCommentModel())->where('post_id', $postId)->countAllResults());
    }

    public function testGuestCommentWaitsForApproval(): void
    {
        $postId = $this->guestCommentPostId();

        $this->withSession([
            'guest_comment_captcha_' . $postId => $this->guestCommentCaptcha(5),
        ])->post("board/qna/{$postId}/comment", [
            'author_name'     => '비회원',
            'author_password' => '1234',
            'content'         => '평범한 비회원 댓글',
            'captcha_answer'  => '5',
        ])->assertSessionHas('success', lang('Board.commentPending'));

        $comment = (new PostCommentModel())->where('post_id', $postId)->first();
        $this->assertNotNull($comment);
        $this->assertSame(1, (int) $comment['is_pending']);
        $this->assertSame(0, (int) $comment['is_active']);
        $this->assertSame([], (new PostCommentModel())->getByPost($postId));

        (new PostCommentModel())->approve((int) $comment['id']);
        $this->assertCount(1, (new PostCommentModel())->getByPost($postId));
    }

    public function testMemberCommentIsPublishedImmediately(): void
    {
        $postId = $this->guestCommentPostId();

        $this->withSession([
            'user_id'       => 2,
            'user_nickname' => '회원',
            'user_role'     => 'member',
        ])->post("board/qna/{$postId}/comment", [
            'content' => '회원 댓글',
        ])->assertSessionHas('success', lang('Board.commentPosted'));

        $comments = (new PostCommentModel())->getByPost($postId);
        $this->assertCount(1, $comments);
        $this->assertSame(0, (int) $comments[0]['is_pending']);
    }

    public function testCommentRejectedWhenIpHourlyLimitExceeded(): void
    {
        $postId = $this->guestCommentPostId();
        cache()->save('comment_ip_hour_' . hash('sha256', '0.0.0.0'), 20, 3600);

        $this->withSession([
            'guest_comment_captcha_' . $postId => $this->guestCommentCaptcha(5),
        ])->post("board/qna/{$postId}/comment", [
            'author_name'     => '비회원',
            'author_password' => '1234',
            'content'         => '평범한 댓글',
            'captcha_answer'  => '5',
        ]);

        $this->assertSame(0, (new PostCommentModel())->where('post_id', $postId)->countAllResults());
    }

    public function testViewShowsPreviousAndNextPostLinks(): void
    {
        $postModel = new PostModel();
        $boardId   = $this->boardId('qna');

        $prevId = (int) $postModel->insert(['board_id' => $boardId, 'title' => '이전 글입니다', 'content' => '본문', 'is_notice' => 0]);
        $postId = (int) $postModel->insert(['board_id' => $boardId, 'title' => '현재 글입니다', 'content' => '본문', 'is_notice' => 0]);
        $nextId = (int) $postModel->insert(['board_id' => $boardId, 'title' => '다음 글입니다', 'content' => '본문', 'is_notice' => 0]);

        $body = html_entity_decode((string) $this->get("board/qna/{$postId}")->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $this->assertStringContainsString("/board/qna/{$prevId}", $body);
        $this->assertStringContainsString('이전 글입니다', $body);
        $this->assertStringContainsString("/board/qna/{$nextId}", $body);
        $this->assertStringContainsString('다음 글입니다', $body);
    }

    public function testViewPrevNextStaysInSelectedCategory(): void
    {
        $postModel = new PostModel();
        $boardId   = $this->boardId('free');
        $catModel  = new BoardCategoryModel();
        $catA      = (int) $catModel->insert(['board_id' => $boardId, 'slug' => 'cat-a', 'name' => '가'], true);
        $catB      = (int) $catModel->insert(['board_id' => $boardId, 'slug' => 'cat-b', 'name' => '나'], true);

        $base   = ['board_id' => $boardId, 'content' => '본문', 'is_notice' => 0];
        $prevA  = (int) $postModel->insert($base + ['title' => '가 이전글', 'category_id' => $catA]);
        $otherB = (int) $postModel->insert($base + ['title' => '나 끼어든글', 'category_id' => $catB]);
        $postA  = (int) $postModel->insert($base + ['title' => '가 현재글', 'category_id' => $catA]);
        $nextA  = (int) $postModel->insert($base + ['title' => '가 다음글', 'category_id' => $catA]);

        $filtered = html_entity_decode((string) $this->get("board/free/{$postA}?category={$catA}")->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $this->assertStringContainsString("/board/free/{$prevA}?category={$catA}", $filtered);
        $this->assertStringContainsString("/board/free/{$nextA}?category={$catA}", $filtered);

        $beforeNext = html_entity_decode((string) $this->get("board/free/{$prevA}?category={$catA}")->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $this->assertStringContainsString("/board/free/{$postA}?category={$catA}", $beforeNext);
        $this->assertStringNotContainsString("/board/free/{$otherB}", $beforeNext);

        $all = html_entity_decode((string) $this->get("board/free/{$postA}")->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $this->assertStringContainsString("/board/free/{$otherB}", $all);
    }

    public function testViewKeepsCategoryAndPageInListEditAndFormLinks(): void
    {
        $boardId = $this->boardId('free');
        $catId   = (int) (new BoardCategoryModel())->insert(['board_id' => $boardId, 'slug' => 'cat-q', 'name' => '큐'], true);
        $postId  = (int) (new PostModel())->insert(['board_id' => $boardId, 'title' => '유지 글', 'content' => '본문', 'is_notice' => 0, 'category_id' => $catId]);

        $html = html_entity_decode((string) $this->get("board/free/{$postId}?category={$catId}&page=3")->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $qs   = "?category={$catId}&page=3";

        $this->assertStringContainsString('href="/board/free' . $qs . '"', $html);
        $this->assertStringContainsString("/board/free/{$postId}/comment{$qs}", $html);
        $this->assertStringContainsString("/board/free/{$postId}/like{$qs}", $html);
    }

    public function testViewHidesPrevNextBlockWhenNoAdjacentPosts(): void
    {
        $postModel = new PostModel();
        $postId    = (int) $postModel->insert([
            'board_id' => $this->boardId('qna'),
            'title'    => '유일한 글',
            'content'  => '본문',
        ]);

        $body = html_entity_decode((string) $this->get("board/qna/{$postId}")->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $this->assertStringNotContainsString('이전글', $body);
        $this->assertStringNotContainsString('다음글', $body);
    }

    public function testListShowsCategorySidebarWhenBoardHasCategories(): void
    {
        $boardId    = $this->boardId('free');
        $categoryId = (int) (new BoardCategoryModel())->insert(['board_id' => $boardId, 'slug' => 'daily', 'name' => '일상'], true);

        $body = $this->get('board/free')->getBody();

        $this->assertStringContainsString("board/free?category={$categoryId}", $body);
    }

    public function testCategoryFilteredListPreselectsCategoryInWriteForm(): void
    {
        $boardId    = $this->boardId('free');
        $categoryId = (int) (new BoardCategoryModel())->insert(['board_id' => $boardId, 'slug' => 'daily', 'name' => '일상'], true);

        $listBody = $this->get("board/free?category={$categoryId}")->getBody();
        $this->assertStringContainsString("/board/free/write?category={$categoryId}", $listBody);

        $writeBody = $this->withSession([
            'user_id'       => 1,
            'user_nickname' => '관리자',
            'user_role'     => 'admin',
        ])->get("board/free/write?category={$categoryId}")->getBody();

        $this->assertStringContainsString("value=\"{$categoryId}\" selected", $writeBody);
    }

    public function testWriteFormExposesAutosaveKeyAndScript(): void
    {
        $body = $this->withSession([
            'user_id'       => 1,
            'user_nickname' => '관리자',
            'user_role'     => 'admin',
        ])->get('board/free/write')->getBody();

        $this->assertStringContainsString('data-autosave-key="post-draft:free:new"', $body);
        $this->assertStringContainsString('js/post-autosave.js', $body);
        $this->assertStringContainsString('id="autosave-notice"', $body);
    }

    public function testCategoryFilterNarrowsPostList(): void
    {
        $boardId    = $this->boardId('free');
        $categoryId = (int) (new BoardCategoryModel())->insert(['board_id' => $boardId, 'slug' => 'daily', 'name' => '일상'], true);

        $postModel = new PostModel();
        $matchId   = (int) $postModel->insert(['board_id' => $boardId, 'category_id' => $categoryId, 'title' => '일상 글', 'content' => '내용', 'author_name' => '작성자'], true);
        $otherId   = (int) $postModel->insert(['board_id' => $boardId, 'category_id' => null, 'title' => '기타 글', 'content' => '내용', 'author_name' => '작성자'], true);

        $body = $this->get("board/free?category={$categoryId}")->getBody();

        $this->assertStringContainsString("/board/free/{$matchId}?category={$categoryId}\"", $body);
        $this->assertStringNotContainsString("/board/free/{$otherId}", $body);
    }
}
