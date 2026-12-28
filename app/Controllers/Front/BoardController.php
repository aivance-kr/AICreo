<?php

namespace App\Controllers\Front;

use App\Controllers\BaseController;
use App\Libraries\CommentSpamFilter;
use App\Libraries\EditorImageUploader;
use App\Libraries\EditorVideoUploader;
use App\Libraries\FileUploader;
use App\Libraries\HtmlSanitizer;
use App\Libraries\OgImageGenerator;
use App\Libraries\Seo\Alternates;
use App\Libraries\Seo\JsonLdBuilder;
use App\Libraries\ThemeView;
use App\Libraries\TranslationManager;
use App\Models\AdminLogModel;
use App\Models\AdModel;
use App\Models\BoardCategoryModel;
use App\Models\BoardModel;
use App\Models\PostCommentModel;
use App\Models\PostFileModel;
use App\Models\PostLikeModel;
use App\Models\PostModel;
use App\Models\PostRevisionModel;
use App\Models\SeriesModel;
use App\Models\SignatureModel;
use App\Models\WebhookDeliveryModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\ResponseInterface;
use Config\I18n;

class BoardController extends BaseController
{
    /**
     * IP 당 시간당 댓글 작성 상한
     */
    private const COMMENT_IP_HOURLY_LIMIT = 20;

    /**
     * 회원당 시간당 본문 동영상 업로드 상한 (서버 용량을 채우는 남용 방지)
     */
    private const VIDEO_HOURLY_LIMIT = 10;

    private readonly BoardModel $boardModel;
    private readonly PostModel $postModel;
    private readonly PostFileModel $fileModel;
    private readonly PostCommentModel $commentModel;
    private readonly BoardCategoryModel $categoryModel;
    private readonly SeriesModel $seriesModel;
    private readonly FileUploader $uploader;

    public function __construct()
    {
        $this->boardModel    = new BoardModel();
        $this->postModel     = new PostModel();
        $this->fileModel     = new PostFileModel();
        $this->commentModel  = new PostCommentModel();
        $this->categoryModel = new BoardCategoryModel();
        $this->seriesModel   = new SeriesModel();
        $this->uploader      = new FileUploader();
    }

    // ─── 목록 ───────────────────────────────────────────────────────────────

    public function index(string $boardSlug): ResponseInterface|string
    {
        $board = $this->boardModel->getBySlug($boardSlug, $this->request->getLocale());
        if (! $board) {
            throw PageNotFoundException::forPageNotFound();
        }

        if (! $this->checkPermission($board['read_permission'])) {
            return redirect()->to('/auth/login')->with('error', lang('Board.loginRequired'));
        }

        $page       = max(1, (int) ($this->request->getGet('page') ?? 1));
        $keyword    = $this->request->getGet('keyword');
        $type       = $this->request->getGet('type') ?? 'title';
        $categories = $this->categoryModel->getByBoard($board['id']);
        $categoryId = (int) ($this->request->getGet('category') ?? 0) ?: null;

        if ($categoryId !== null && ! in_array($categoryId, array_map('intval', array_column($categories, 'id')), true)) {
            $categoryId = null;
        }

        $viewerId = (int) session()->get('user_id') ?: null;

        if ($keyword) {
            $result  = $this->postModel->search($board['id'], $keyword, $type, $page, $board['posts_per_page'], $categoryId, $viewerId);
            $posts   = $result['posts'];
            $total   = $result['total'];
            $notices = [];
        } else {
            $list    = $this->postModel->getList($board['id'], $page, $board['posts_per_page'], $categoryId, $this->request->getLocale(), false, $viewerId);
            $posts   = $list['posts'];
            $notices = $list['notices'];
            $total   = $this->postModel->getTotalCount($board['id'], $categoryId, $this->request->getLocale(), false, $viewerId);
        }

        $totalPages = (int) ceil($total / $board['posts_per_page']);

        // 검색결과·비공개 게시판은 색인 제외, canonical 은 자기 참조(페이지·카테고리 파라미터 포함)
        $canonical   = locale_url('board/' . $board['slug']);
        $canonicalQs = array_filter(['category' => $categoryId, 'page' => $page > 1 ? $page : null]);
        if ($canonicalQs !== []) {
            $canonical .= '?' . http_build_query($canonicalQs);
        }

        return $this->render('board/list', [
            'board'           => $board,
            'posts'           => $posts,
            'notices'         => $notices,
            'currentPage'     => $page,
            'totalPages'      => $totalPages,
            'total'           => $total,
            'keyword'         => $keyword,
            'searchType'      => $type,
            'categories'      => $categories,
            'currentCategory' => $categoryId,
            'listQs'          => $this->listQuery(),
            'page'            => [
                'title'     => $board['name'],
                'canonical' => $canonical,
                'noindex'   => (bool) $keyword || $board['read_permission'] !== 'guest',
            ],
        ]);
    }

    /**
     * 목록에서 따라온 카테고리·페이지 쿼리(`?category=3&page=2`). 없으면 빈 문자열.
     * 글 상세·수정·삭제·좋아요·댓글을 거쳐도 원래 목록 위치로 돌아가도록 링크와 리다이렉트에 붙인다.
     */
    private function listQuery(): string
    {
        $qs = array_filter([
            'category' => max(0, (int) $this->request->getGet('category')),
            'page'     => max(0, (int) $this->request->getGet('page')) > 1 ? (int) $this->request->getGet('page') : 0,
        ]);

        return $qs === [] ? '' : '?' . http_build_query($qs);
    }

    /**
     * 읽기 권한이 있는 게시글을 불러온다. 없거나 숨김이면 404, 권한이 없으면 리다이렉트 응답을 돌려준다.
     *
     * @return array{board: array<string, mixed>, post: array<string, mixed>}|ResponseInterface
     */
    private function loadReadablePost(string $boardSlug, int $postId): array|ResponseInterface
    {
        $post  = $this->postModel->getDetail($postId);
        $board = $this->boardModel->getBySlug($boardSlug, $post['locale'] ?? null);

        if (! $board || ! $post || $post['board_id'] !== $board['id']) {
            throw PageNotFoundException::forPageNotFound();
        }

        $denied = $this->denyUnreadable($board, $post);
        if ($denied !== null) {
            return $denied;
        }

        return ['board' => $board, 'post' => $post];
    }

    /**
     * 현재 사용자가 글을 읽을 수 있으면 null. 숨김 글이면 404, 권한이 없으면 리다이렉트 응답을 돌려준다.
     * 글 보기와 첨부 다운로드가 같은 기준을 쓴다.
     *
     * @param array<string, mixed> $board
     * @param array<string, mixed> $post
     */
    private function denyUnreadable(array $board, array $post): ?ResponseInterface
    {
        if (! $post['is_active'] && $this->getUserRole() !== 'admin') {
            throw PageNotFoundException::forPageNotFound();
        }

        if (! $this->checkPermission($board['read_permission'])) {
            return redirect()->to('/auth/login')->with('error', lang('Board.loginRequired'));
        }

        // 비밀글 처리
        if ($post['is_secret'] && ! $this->canAccessSecret($post)) {
            return redirect()->back()->with('error', lang('Board.secretPost'));
        }

        return null;
    }

    // ─── 좋아요 ─────────────────────────────────────────────────────────────

    public function like(string $boardSlug, int $postId): ResponseInterface
    {
        $loaded = $this->loadReadablePost($boardSlug, $postId);
        if ($loaded instanceof ResponseInterface) {
            return $loaded;
        }

        (new PostLikeModel())->toggle($postId, $this->visitorKey());

        return redirect()->to("/board/{$boardSlug}/{$postId}" . $this->listQuery() . '#post-like');
    }

    /**
     * 회원은 user_id, 비회원은 IP 해시로 방문자를 구분한다 (중복 좋아요·조회수 중복 방지).
     */
    private function visitorKey(): string
    {
        $userId = session()->get('user_id');

        return $userId ? 'u:' . $userId : 'ip:' . hash_hmac('sha256', $this->request->getIPAddress(), (string) config('Encryption')->key);
    }

    // ─── 상세 ───────────────────────────────────────────────────────────────

    public function view(string $boardSlug, int $postId): ResponseInterface|string
    {
        $loaded = $this->loadReadablePost($boardSlug, $postId);
        if ($loaded instanceof ResponseInterface) {
            return $loaded;
        }
        ['board' => $board, 'post' => $post] = $loaded;

        $this->postModel->incrementView($postId, $this->visitorKey());
        $likeModel = new PostLikeModel();

        $files    = $this->fileModel->getByPost($postId);
        $comments = $this->commentModel->getByPost($postId);
        // 목록에서 카테고리를 고른 채 들어온 경우 이전/다음 글도 같은 카테고리 안에서만 찾는다
        $categoryId = (int) ($this->request->getGet('category') ?? 0) ?: null;
        if ($categoryId !== null && ! in_array($categoryId, array_map('intval', array_column($this->categoryModel->getByBoard($board['id']), 'id')), true)) {
            $categoryId = null;
        }
        $prevPost            = $this->postModel->getPrevious($board['id'], $postId, $categoryId, $post['locale']);
        $nextPost            = $this->postModel->getNext($board['id'], $postId, $categoryId, $post['locale']);
        $guestCommentCaptcha = session()->get('user_id') ? null : $this->guestCommentCaptcha($postId);

        // 비밀글·비공개 게시판 글은 색인 제외
        $noindex   = (bool) $post['is_secret'] || $board['read_permission'] !== 'guest';
        $canonical = locale_url('board/' . $board['slug'] . '/' . $post['id'], $post['locale']);

        // 시리즈(연재) 내비게이션 — 하단 글 번호 기준 이전/다음 글과는 별개로 얹는다
        $seriesNavs = $this->seriesModel->navigationsForPost($postId);

        // 공개 글에만 Article + BreadcrumbList JSON-LD 부착 (색인 제외 글은 생략)
        $jsonLd = [];
        if (! $noindex) {
            helper('mask');
            $ld     = new JsonLdBuilder();
            $author = $post['user_nickname'] ?? mask_name($post['author_name'] ?? '');
            $jsonLd = [
                $ld->blogPosting($post, $canonical, (string) $author, $seriesNavs[0]['series'] ?? null),
                $ld->breadcrumb([
                    ['name' => lang('Board.home'), 'url' => base_url('/')],
                    ['name' => $board['name'], 'url' => base_url('board/' . $board['slug'])],
                    ['name' => $post['title'], 'url' => $canonical],
                ]),
            ];
        }

        $adModel = new AdModel();

        // 공개 글은 제목을 얹은 OG 썸네일 사용 (폰트가 없으면 사이트 공통 OG 이미지로 폴백)
        $ogPage = [];
        if (! $noindex && OgImageGenerator::findFont() !== null) {
            $ogVersion = OgImageController::version($post['title'], (string) ($this->viewData['settings']['site_name'] ?? ''));
            $ogPage    = [
                'og_type'         => 'article',
                'og_image'        => 'og/' . $post['id'] . '.png?v=' . $ogVersion,
                'og_image_width'  => OgImageGenerator::WIDTH,
                'og_image_height' => OgImageGenerator::HEIGHT,
            ];
        }

        // 블로그형 테마의 글 읽기 레일(블로그 전체 최신 댓글)
        $recentComments = ThemeView::isBlogTheme($this->viewData['settings']['active_theme'] ?? 'default')
            ? model(PostCommentModel::class)->getRecentPublic(4, $this->request->getLocale())
            : [];

        return $this->render('board/view', [
            'board'               => $board,
            'post'                => $post,
            'files'               => $files,
            'comments'            => $comments,
            'likeCount'           => $likeModel->countByPost($postId),
            'liked'               => $likeModel->hasLiked($postId, $this->visitorKey()),
            'currentCategory'     => $categoryId,
            'listQs'              => $this->listQuery(),
            'prevPost'            => $prevPost,
            'nextPost'            => $nextPost,
            'seriesNavs'          => $seriesNavs,
            'relatedPosts'        => $noindex ? [] : $this->postModel->getRelated($postId),
            'recentComments'      => $recentComments,
            'postTopAds'          => $adModel->getActiveByPosition('post_top'),
            'postBotAds'          => $adModel->getActiveByPosition('post_bottom'),
            'guestCommentCaptcha' => $guestCommentCaptcha,
            'canonicalUrl'        => $canonical,
            'shortUrl'            => base_url((string) $post['id']),
            'kakaoJsKey'          => (string) env('KAKAO_JS_KEY', ''),
            'jsonLd'              => $jsonLd,
            'page'                => [
                'title'        => $post['title'],
                'meta_desc'    => ($post['meta_desc'] ?? '') !== '' ? $post['meta_desc'] : post_excerpt($post['content'], 150),
                'canonical'    => $canonical,
                'locale'       => $post['locale'],
                'noindex'      => $noindex,
                'alternates'   => $noindex ? [] : Alternates::forPost($postId),
                'translatable' => true,
            ] + $ogPage,
        ]);
    }

    // ─── 작성 ───────────────────────────────────────────────────────────────

    /**
     * 게시판을 정하지 않고 들어온 글쓰기 — 읽기·쓰기 권한이 모두 있는 게시판이 하나면 바로 그 글쓰기 화면으로, 여럿이면 고르게 한다.
     */
    public function writeChoose(): ResponseInterface|string
    {
        $boards = array_values(array_filter(
            $this->boardModel->getActiveBoards($this->request->getLocale()),
            fn (array $board): bool => $this->checkPermission($board['read_permission'])
                && $this->checkPermission($board['write_permission']),
        ));

        if ($boards === []) {
            if (! session()->get('user_id')) {
                session()->setTempdata('redirect_url', current_url(), 300);

                return redirect()->to('/auth/login')->with('error', lang('Board.noWritePermission'));
            }

            throw PageNotFoundException::forPageNotFound();
        }

        if (count($boards) === 1) {
            return redirect()->to('/board/' . $boards[0]['slug'] . '/write');
        }

        return $this->render('board/write_choose', ['boards' => $boards]);
    }

    public function write(string $boardSlug): ResponseInterface|string
    {
        $board = $this->boardModel->getBySlug($boardSlug, $this->request->getLocale());
        if (! $board) {
            throw PageNotFoundException::forPageNotFound();
        }

        if (! $this->checkPermission($board['write_permission'])) {
            session()->setTempdata('redirect_url', current_url(), 300);

            return redirect()->to('/auth/login')->with('error', lang('Board.noWritePermission'));
        }

        return $this->render('board/write', [
            'board'              => $board,
            'post'               => null,
            'signature'          => $this->selectedSignature(),
            'categories'         => $this->categoryModel->getByBoard($board['id']),
            'selectedCategoryId' => $this->resolveCategoryId($board['id'], $this->request->getGet('category')),
            'listQs'             => $this->listQuery(),
            'seriesList'         => $this->seriesChoices(),
            'postSeries'         => [],
        ]);
    }

    public function store(string $boardSlug): ResponseInterface|string
    {
        $board = $this->boardModel->getBySlug($boardSlug);
        if (! $board || ! $this->checkPermission($board['write_permission'])) {
            return redirect()->back()->with('error', lang('Board.noPermission'));
        }

        $isGuest = ! session()->get('user_id');

        $rules = ['title' => 'required|max_length[255]', 'content' => 'required'];
        if ($isGuest) {
            $rules['author_name']     = 'required|max_length[50]';
            $rules['author_password'] = 'required|min_length[4]';
        }

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $data = [
            'board_id'    => $board['id'],
            'category_id' => $this->resolveCategoryId($board['id'], $this->request->getPost('category_id')),
            'user_id'     => session()->get('user_id'),
            'title'       => $this->request->getPost('title'),
            'content'     => $this->sanitizeContent($this->request->getPost('content')),
            'author_name' => $isGuest
                            ? $this->request->getPost('author_name')
                            : session()->get('user_nickname'),
            'is_notice'  => $this->getUserRole() === 'admin' ? (int) $this->request->getPost('is_notice') : 0,
            'is_secret'  => (int) $this->request->getPost('is_secret'),
            'ip_address' => $this->request->getIPAddress(),
        ];

        // 예약 발행(운영자 전용) — 미래 시각이면 숨김으로 저장하고 posts:publish-scheduled 가 때가 되면 공개한다
        $publishAt = $this->requestedPublishAt();
        if ($publishAt !== null) {
            $data['publish_at'] = $publishAt;
            $data['is_active']  = 0;
        }

        // 선택된 서명을 글 작성 시점 내용 그대로 복사해 둔다 (이후 서명이 바뀌어도 기존 글은 유지)
        if ($this->request->getPost('use_signature')) {
            $data['signature'] = $this->selectedSignature()['content'] ?? null;
        }

        $data['tags'] = $this->resolveTags($this->request->getPost('tags'), $data['title'], $data['content'], $board, (bool) $data['is_secret']);
        if ($this->getUserRole() === 'admin') {
            $data['meta_desc'] = PostModel::normalizeMetaDesc($this->request->getPost('meta_desc'));
        }

        if ($isGuest) {
            $data['author_password'] = password_hash($this->request->getPost('author_password'), PASSWORD_DEFAULT);
        }

        // 파일 사전 검증 (DB 저장 전)
        $multiFiles = $this->request->getFileMultiple('attachments');
        $hasFiles   = $multiFiles && ($board['allow_file'] || $board['allow_image']);
        if ($hasFiles) {
            $fileErrors = $this->uploader->validateFiles($multiFiles);
            if ($fileErrors !== []) {
                return redirect()->back()->withInput()->with('errors', $fileErrors);
            }
        }

        $postId = $this->postModel->insert($data);
        $this->saveSeries($postId);

        // 파일 저장 (검증 통과 후 디스크 오류 등 예외 대비 롤백)
        if ($hasFiles) {
            $upload = $this->uploader->savePostFiles($postId, $multiFiles);
            if (! empty($upload['errors'])) {
                $this->postModel->delete($postId, true);

                return redirect()->back()->withInput()->with('errors', $upload['errors']);
            }
        }

        $this->logAdminPost('create', $postId, (string) $data['title']);

        // 공개(비밀글 아님 · guest 열람 게시판) 글만 IndexNow 즉시 제출
        if ($publishAt === null && ! $data['is_secret'] && $board['read_permission'] === 'guest') {
            service('indexnow')->submit([base_url("board/{$boardSlug}/{$postId}")]);
        }

        return redirect()->to("/board/{$boardSlug}/{$postId}")->with('success', lang('Board.postCreated'));
    }

    // ─── 수정 ───────────────────────────────────────────────────────────────

    public function edit(string $boardSlug, int $postId): ResponseInterface|string
    {
        $board = $this->boardModel->getBySlug($boardSlug);
        $post  = $this->postModel->getDetail($postId);

        if (! $board || ! $post) {
            throw PageNotFoundException::forPageNotFound();
        }

        $userId = session()->get('user_id');
        $role   = $this->getUserRole();

        if ($role === 'admin' || ($userId && $post['user_id'] === $userId)) {
            // 관리자 또는 본인: 바로 수정 폼
        } elseif (! $userId && $post['author_password']) {
            // 비회원 게시글: 세션 인증 토큰 없으면 비밀번호 재확인
            if (! session()->get('edit_auth_' . $postId)) {
                return redirect()->back()->with('error', lang('Board.passwordRequiredToEdit'));
            }
        } else {
            return redirect()->back()->with('error', lang('Board.noEditPermission'));
        }

        $files = $this->fileModel->getByPost($postId);

        return $this->render('board/write', [
            'board'           => $board,
            'post'            => $post,
            'files'           => $files,
            'categories'      => $this->categoryModel->getByBoard($board['id']),
            'listQs'          => $this->listQuery(),
            'seriesList'      => $this->seriesChoices(),
            'postSeries'      => $this->seriesModel->seriesOfPost($postId),
            'translationRows' => $role === 'admin' && config(I18n::class)->prefixedLocales() !== [] ? (new TranslationManager())->postRows($postId) : [],
        ]);
    }

    // ─── 비회원 비밀번호 인증 → 세션 토큰 발급 ─────────────────────────────────

    public function guestVerify(string $boardSlug, int $postId): ResponseInterface|string
    {
        $post = $this->postModel->find($postId);
        if (! $post || ! $post['author_password']) {
            return redirect()->back()->with('error', lang('Board.badRequest'));
        }

        $inputPw = $this->request->getPost('author_password');
        if (! $inputPw || ! password_verify($inputPw, (string) $post['author_password'])) {
            return redirect()->back()->with('error', lang('Board.wrongPassword'));
        }

        session()->set('edit_auth_' . $postId, true);

        return redirect()->to("/board/{$boardSlug}/{$postId}/edit" . $this->listQuery());
    }

    public function update(string $boardSlug, int $postId): ResponseInterface|string
    {
        $board = $this->boardModel->getBySlug($boardSlug);
        $post  = $this->postModel->find($postId);

        if (! $board || ! $post || (int) $post['board_id'] !== (int) $board['id'] || ! $this->canEditPost($post)) {
            return redirect()->back()->with('error', lang('Board.noPermission'));
        }

        // 파일 사전 검증 (수정 저장 전)
        $multiFiles = $this->request->getFileMultiple('attachments');
        if ($multiFiles) {
            $fileErrors = $this->uploader->validateFiles($multiFiles);
            if ($fileErrors !== []) {
                return redirect()->back()->withInput()->with('errors', $fileErrors);
            }
        }

        $title   = (string) $this->request->getPost('title');
        $content = $this->sanitizeContent($this->request->getPost('content'));

        $changes = [
            'category_id' => $this->resolveCategoryId($board['id'], $this->request->getPost('category_id')),
            'title'       => $title,
            'content'     => $content,
            'tags'        => $this->resolveTags($this->request->getPost('tags'), $title, $content, $board, (bool) $this->request->getPost('is_secret')),
            'is_notice'   => $this->getUserRole() === 'admin' ? (int) $this->request->getPost('is_notice') : $post['is_notice'],
            'is_secret'   => (int) $this->request->getPost('is_secret'),
        ];

        if ($this->getUserRole() === 'admin') {
            $changes['meta_desc'] = PostModel::normalizeMetaDesc($this->request->getPost('meta_desc'));
        }

        // 예약 입력(운영자 전용): 미래 시각이면 숨김 예약, 비우거나 지난 시각이면 예약 글은 즉시 공개
        if ($this->getUserRole() === 'admin') {
            $publishAt = $this->requestedPublishAt();
            if ($publishAt !== null) {
                $changes['publish_at'] = $publishAt;
                $changes['is_active']  = 0;
            } elseif ($post['publish_at'] !== null) {
                $changes['publish_at'] = null;
                $changes['is_active']  = 1;
            }
        }

        // 덮어쓰기 전 상태를 수정 이력으로 남긴다
        if (PostRevisionModel::changed($post, $changes)) {
            (new PostRevisionModel())->record($post, (int) session()->get('user_id') ?: null);
        }

        $this->postModel->update($postId, $changes);
        $this->saveSeries($postId);
        $this->logAdminPost('update', $postId, (string) $changes['title']);

        // 파일 추가 업로드
        if ($multiFiles) {
            $upload = $this->uploader->savePostFiles($postId, $multiFiles);
            if (! empty($upload['errors'])) {
                return redirect()->back()->with('errors', $upload['errors']);
            }
        }

        // 선택 파일 삭제
        $deleteFileIds = $this->request->getPost('delete_files') ?? [];

        foreach ($deleteFileIds as $fileId) {
            $file = $this->fileModel->find((int) $fileId);
            if ($file && $file['post_id'] === $postId) {
                $this->uploader->deleteFile($file);
            }
        }

        session()->remove('edit_auth_' . $postId);

        return redirect()->to("/board/{$boardSlug}/{$postId}" . $this->listQuery())->with('success', lang('Board.postUpdated'));
    }

    // ─── 삭제 ───────────────────────────────────────────────────────────────

    public function delete(string $boardSlug, int $postId): ResponseInterface|string
    {
        $board = $this->boardModel->getBySlug($boardSlug);
        $post  = $this->postModel->find($postId);

        if (! $board || ! $post || ! $this->canEditPost($post)) {
            return redirect()->back()->with('error', lang('Board.noPermission'));
        }

        $this->postModel->delete($postId);
        $this->logAdminPost('delete', $postId, (string) $post['title']);
        session()->remove('edit_auth_' . $postId);

        return redirect()->to("/board/{$boardSlug}" . $this->listQuery())->with('success', lang('Board.postDeleted'));
    }

    /**
     * 운영자가 쓴 글·고친 글·지운 글만 관리자 활동 로그에 남긴다.
     */
    private function logAdminPost(string $action, int $postId, string $title): void
    {
        if ($this->getUserRole() === 'admin') {
            model(AdminLogModel::class)->record($action, 'post', $postId, $title);
        }
    }

    // ─── 파일 다운로드 ───────────────────────────────────────────────────────

    public function download(int $fileId): ResponseInterface|string
    {
        $file = $this->fileModel->find($fileId);
        if (! $file) {
            return redirect()->back()->with('error', lang('Board.fileNotFound'));
        }

        // 휴지통 글은 소프트 삭제 필터로, 사용 안 함 게시판은 is_active 로 걸러 글 보기와 같게 404 로 답한다
        $post  = $this->postModel->getDetail((int) $file['post_id']);
        $board = $post === null ? null : $this->boardModel->where('is_active', 1)->find((int) $post['board_id']);
        if ($post === null || $board === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        $denied = $this->denyUnreadable($board, $post);
        if ($denied !== null) {
            return $denied;
        }

        $fullPath = FCPATH . $file['file_path'];
        if (! file_exists($fullPath)) {
            return redirect()->back()->with('error', lang('Board.fileMissing'));
        }

        $this->fileModel->incrementDownload($fileId);

        return $this->response
            ->download($fullPath, null)
            ->setFileName($file['original_name']);
    }

    // ─── 댓글 ───────────────────────────────────────────────────────────────

    public function commentStore(string $boardSlug, int $postId): ResponseInterface|string
    {
        // 댓글은 글쓰기 권한이 아니라 읽기 권한을 따른다 (글쓰기 member 게시판도 비회원 댓글 허용)
        $loaded = $this->loadReadablePost($boardSlug, $postId);
        if ($loaded instanceof ResponseInterface) {
            return $loaded;
        }

        $isGuest = ! session()->get('user_id');
        $rules   = ['content' => 'required|max_length[2000]'];
        if ($isGuest) {
            $rules['author_name']     = 'required';
            $rules['author_password'] = 'required|min_length[4]';
        }

        if (! $this->validate($rules)) {
            return redirect()->back()->with('errors', $this->validator->getErrors());
        }

        if ($isGuest && (string) $this->request->getPost('website') !== '') {
            return redirect()->back()->with('error', lang('Board.commentRejected'));
        }

        if ($isGuest && cache()->get($this->guestCommentRateLimitKey()) !== null) {
            return redirect()->back()->with('error', lang('Board.guestCommentRate'));
        }

        if ($isGuest && ! $this->isValidGuestCommentCaptcha($postId, (string) $this->request->getPost('captcha_answer'))) {
            $this->refreshGuestCommentCaptcha($postId);

            return redirect()->back()->with('error', lang('Board.captchaMismatch'));
        }

        if ($this->isCommentIpOverLimit()) {
            return redirect()->back()->with('error', lang('Board.commentTooFrequent'));
        }

        // 비회원 댓글이 스팸으로 의심되면 공개하지 않고 승인 대기로 둔다
        $pending = $isGuest && (new CommentSpamFilter())->isSuspicious((string) $this->request->getPost('content'));

        $commentId = (int) $this->commentModel->insert([
            'post_id'         => $postId,
            'is_active'       => $pending ? 0 : 1,
            'is_pending'      => $pending ? 1 : 0,
            'user_id'         => session()->get('user_id'),
            'content'         => $this->request->getPost('content'),
            'author_name'     => $isGuest ? $this->request->getPost('author_name') : session()->get('user_nickname'),
            'author_password' => $isGuest ? password_hash($this->request->getPost('author_password'), PASSWORD_DEFAULT) : null,
            'ip_address'      => $this->request->getIPAddress(),
        ]);

        $authorName = (string) ($isGuest ? $this->request->getPost('author_name') : session()->get('user_nickname'));
        model(WebhookDeliveryModel::class)->enqueue(
            'comment',
            sprintf('%s: %s', $authorName, mb_substr(trim(strip_tags((string) $this->request->getPost('content'))), 0, 100)),
            ['id' => $commentId, 'post_id' => $postId, 'author' => $authorName, 'pending' => $pending, 'url' => base_url("board/{$boardSlug}/{$postId}")],
        );

        if ($isGuest) {
            cache()->save($this->guestCommentRateLimitKey(), true, 60);
            session()->remove($this->guestCommentCaptchaKey($postId));
        }

        $message = $pending ? lang('Board.commentPending') : lang('Board.commentPosted');

        return redirect()->to("/board/{$boardSlug}/{$postId}" . $this->listQuery() . '#comments')->with('success', $message);
    }

    /**
     * IP 당 시간당 댓글 작성 횟수를 세어 상한 초과 여부를 돌려준다.
     */
    private function isCommentIpOverLimit(): bool
    {
        $key   = 'comment_ip_hour_' . hash('sha256', $this->request->getIPAddress());
        $count = (int) cache()->get($key);
        if ($count >= self::COMMENT_IP_HOURLY_LIMIT) {
            return true;
        }

        cache()->save($key, $count + 1, 3600);

        return false;
    }

    /**
     * @return array{question: string, answer: int, issued_at: int}
     */
    private function guestCommentCaptcha(int $postId): array
    {
        $captcha = session()->get($this->guestCommentCaptchaKey($postId));

        if (! is_array($captcha)
            || ! isset($captcha['question'], $captcha['answer'], $captcha['issued_at'])
            || ! is_string($captcha['question'])
            || ! is_int($captcha['answer'])
            || ! is_int($captcha['issued_at'])
            || $captcha['issued_at'] < time() - 600) {
            return $this->refreshGuestCommentCaptcha($postId);
        }

        return $captcha;
    }

    private function isValidGuestCommentCaptcha(int $postId, string $answer): bool
    {
        $captcha = $this->guestCommentCaptcha($postId);

        return $answer !== '' && hash_equals((string) $captcha['answer'], $answer);
    }

    /**
     * @return array{question: string, answer: int, issued_at: int}
     */
    private function refreshGuestCommentCaptcha(int $postId): array
    {
        $left    = random_int(1, 9);
        $right   = random_int(1, 9);
        $captcha = [
            'question'  => "{$left} + {$right} = ?",
            'answer'    => $left + $right,
            'issued_at' => time(),
        ];

        session()->set($this->guestCommentCaptchaKey($postId), $captcha);

        return $captcha;
    }

    private function guestCommentCaptchaKey(int $postId): string
    {
        return 'guest_comment_captcha_' . $postId;
    }

    private function guestCommentRateLimitKey(): string
    {
        return 'guest_comment_rate_' . hash('sha256', $this->request->getIPAddress());
    }

    public function commentDelete(string $boardSlug, int $postId, int $commentId): ResponseInterface|string
    {
        $comment = $this->commentModel->find($commentId);
        if (! $comment) {
            return redirect()->back()->with('error', lang('Board.commentNotFound'));
        }

        $role   = $this->getUserRole();
        $userId = session()->get('user_id');

        $canDelete = $role === 'admin'
            || ($userId && $comment['user_id'] === $userId);

        if (! $canDelete) {
            return redirect()->back()->with('error', lang('Board.noDeletePermission'));
        }

        $this->commentModel->delete($commentId);

        return redirect()->to("/board/{$boardSlug}/{$postId}" . $this->listQuery() . '#comments');
    }

    // ─── 에디터 이미지 업로드 ───────────────────────────────────────────────

    public function imageUpload(): ResponseInterface|string
    {
        if (! session()->get('user_id')) {
            return $this->response->setJSON(['error' => lang('Board.loginRequired')])->setStatusCode(403);
        }

        $file = $this->request->getFile('file');
        if (! $file || ! $file->isValid()) {
            return $this->response->setJSON(['error' => lang('Board.fileNotFound')])->setStatusCode(400);
        }

        // 본문에는 썸네일을 넣고, 원본은 글 보기에서 클릭하면 레이어로 보인다 (public/js/post-image-viewer.js)
        $result = (new EditorImageUploader())->upload($file);
        if (! $result['success']) {
            return $this->response->setJSON(['error' => $result['error']])->setStatusCode(400);
        }

        return $this->response->setJSON(['location' => base_url($result['path'])]);
    }

    // ─── 에디터 동영상 업로드 ───────────────────────────────────────────────

    /**
     * 본문에 넣을 mp4 를 올린다(로그인 회원). 이미지 업로드와 달리 CSRF 토큰을 확인하고 새 토큰을 돌려준다.
     */
    public function videoUpload(): ResponseInterface
    {
        $userId = (int) session()->get('user_id');
        if ($userId === 0) {
            return $this->videoUploadError(lang('Board.loginRequired'), 403);
        }

        $file = $this->request->getFile('file');
        if ($file !== null && in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            return $this->videoUploadError(lang('Board.fileSizeLimit'), 400);
        }
        if ($file === null || ! $file->isValid()) {
            return $this->videoUploadError(lang('Board.fileNotFound'), 400);
        }

        $key   = 'video_upload_hour_' . $userId;
        $count = (int) cache()->get($key);
        if ($count >= self::VIDEO_HOURLY_LIMIT) {
            return $this->videoUploadError(lang('Board.videoHourlyLimit', [self::VIDEO_HOURLY_LIMIT]), 429);
        }

        $result = (new EditorVideoUploader())->upload($file);
        if (! $result['success']) {
            return $this->videoUploadError($result['error'], 400);
        }
        cache()->save($key, $count + 1, 3600);

        return $this->response->setJSON(['location' => base_url($result['path']), 'csrf_hash' => csrf_hash()]);
    }

    private function videoUploadError(string $message, int $status): ResponseInterface
    {
        return $this->response->setStatusCode($status)->setJSON(['error' => $message, 'csrf_hash' => csrf_hash()]);
    }

    // ─── 시리즈 AI 추천 ─────────────────────────────────────────────────────

    /**
     * 글쓰기·수정 화면의 "AI 추천" 버튼 — 지금 쓰는 제목·본문과 어울리는 시리즈 번호를 돌려준다(운영자 전용).
     * 저장은 하지 않고 체크 후보만 알려주며, 최종 선택은 운영자가 한다.
     */
    public function seriesSuggest(): ResponseInterface
    {
        if ($this->getUserRole() !== 'admin') {
            return $this->response->setStatusCode(403)->setJSON(['success' => false, 'message' => lang('Board.noPermission'), 'csrf_hash' => csrf_hash()]);
        }

        $groq = service('groqSeries');
        if (! $groq->isEnabled()) {
            return $this->response->setJSON(['success' => false, 'message' => lang('Board.aiSeriesNoKey'), 'csrf_hash' => csrf_hash()]);
        }

        $ids = $groq->suggest(
            (string) $this->request->getPost('title'),
            (string) $this->request->getPost('content'),
            $this->seriesModel->suggestionCandidates(),
        );

        return $this->response->setJSON(['success' => true, 'ids' => $ids, 'csrf_hash' => csrf_hash()]);
    }

    // ─── 글 AI 제안 ─────────────────────────────────────────────────────────

    /**
     * 글쓰기·수정 화면의 "AI 제안" 버튼 — 지금 쓰는 제목·본문으로 요약(메타 설명)·태그·제목 후보를 돌려준다(운영자 전용).
     * 저장은 하지 않고 후보만 알려주며, 반영은 운영자가 확정할 때 폼 저장으로 한다.
     */
    public function aiSuggest(): ResponseInterface
    {
        if ($this->getUserRole() !== 'admin') {
            return $this->response->setStatusCode(403)->setJSON(['success' => false, 'message' => lang('Board.noPermission'), 'csrf_hash' => csrf_hash()]);
        }

        $groq = service('groqPostAssist');
        if (! $groq->isEnabled()) {
            return $this->response->setJSON(['success' => false, 'message' => lang('Board.aiPostNoKey'), 'csrf_hash' => csrf_hash()]);
        }

        $suggestion = $groq->suggest((string) $this->request->getPost('title'), (string) $this->request->getPost('content'));
        if ($suggestion === null) {
            return $this->response->setJSON(['success' => false, 'message' => lang('Board.aiPostFailed'), 'csrf_hash' => csrf_hash()]);
        }

        return $this->response->setJSON(['success' => true, 'suggestion' => $suggestion, 'csrf_hash' => csrf_hash()]);
    }

    // ─── 내부 헬퍼 ──────────────────────────────────────────────────────────

    /**
     * 운영자가 입력한 예약 발행 시각(미래일 때만 유효). 운영자가 아니거나 입력이 없으면 null.
     */
    private function requestedPublishAt(): ?string
    {
        if ($this->getUserRole() !== 'admin') {
            return null;
        }

        return PostModel::normalizePublishAt($this->request->getPost('publish_at'));
    }

    /**
     * 입력한 태그를 정리해 돌려주고, 비어 있으면 제목·본문에서 Groq 로 자동 추출한다.
     * 외부 전송이므로 공개글(비밀글 아님 · guest 열람 게시판)을 로그인 사용자가 쓸 때만 호출한다
     * (비회원 쓰기의 비용 증폭 방지). 추출 실패·미사용이면 null.
     *
     * @param array<string, mixed> $board
     */
    private function resolveTags(?string $input, string $title, string $content, array $board, bool $isSecret): ?string
    {
        $tags = PostModel::normalizeTags($input);
        if ($tags !== null || $isSecret || $board['read_permission'] !== 'guest' || ! session()->get('user_id')) {
            return $tags;
        }

        return PostModel::normalizeTags(implode(',', service('groqTags')->extract($title, $content)));
    }

    /**
     * 글쓰기 화면의 시리즈 선택지 — 시리즈는 운영자만 지정하므로 운영자가 아니면 빈 목록.
     *
     * @return list<array<string, mixed>>
     */
    private function seriesChoices(): array
    {
        return $this->getUserRole() === 'admin' ? $this->seriesModel->orderBy('title')->findAll() : [];
    }

    /**
     * 글쓰기 폼의 시리즈 선택(series_ids[] 체크 + series_order[시리즈번호])을 저장한다 — 운영자 요청에서만.
     * 시리즈 영역이 폼에 있었음을 알리는 series_form 이 없으면 기존 소속을 건드리지 않는다.
     */
    private function saveSeries(int $postId): void
    {
        if ($this->getUserRole() !== 'admin' || ! $this->request->getPost('series_form')) {
            return;
        }

        $orders = (array) $this->request->getPost('series_order');
        $wanted = [];

        foreach ((array) $this->request->getPost('series_ids') as $seriesId) {
            $order                   = (int) ($orders[(int) $seriesId] ?? 0);
            $wanted[(int) $seriesId] = $order > 0 ? $order : null;
        }

        $this->seriesModel->syncPostSeries($postId, $wanted);
    }

    /**
     * 게시글 저장용 category_id 정규화 — 해당 게시판 소속의 활성 카테고리가 아니면 null.
     */
    private function resolveCategoryId(int $boardId, ?string $rawCategoryId): ?int
    {
        $categoryId = (int) $rawCategoryId;
        if ($categoryId <= 0) {
            return null;
        }

        $category = $this->categoryModel
            ->where('board_id', $boardId)
            ->where('is_active', 1)
            ->find($categoryId);

        return $category ? $categoryId : null;
    }

    /**
     * @param array<string, mixed> $post
     */
    private function canEditPost(array $post): bool
    {
        $role   = $this->getUserRole();
        $userId = session()->get('user_id');

        if ($role === 'admin') {
            return true;
        }
        if ($userId && $post['user_id'] === $userId) {
            return true;
        }

        // 비회원: 세션 인증 토큰 또는 POST 비밀번호 검증
        if (! $userId && $post['author_password']) {
            if (session()->get('edit_auth_' . $post['id'])) {
                return true;
            }
            $inputPw = $this->request->getPost('author_password');

            return $inputPw && password_verify($inputPw, (string) $post['author_password']);
        }

        return false;
    }

    /**
     * @param array<string, mixed> $post
     */
    private function canAccessSecret(array $post): bool
    {
        $role   = $this->getUserRole();
        $userId = session()->get('user_id');

        return $role === 'admin' || ($userId && $post['user_id'] === $userId);
    }

    /**
     * 로그인한 운영자의 선택 서명 (운영자가 아니거나 없으면 null)
     *
     * @return array<string, mixed>|null
     */
    private function selectedSignature(): ?array
    {
        if ($this->getUserRole() !== 'admin') {
            return null;
        }

        return (new SignatureModel())->selectedByUser((int) session()->get('user_id'));
    }

    /**
     * 에디터 HTML 을 허용목록 기반으로 정화한다
     */
    private function sanitizeContent(?string $html): string
    {
        return HtmlSanitizer::clean($html);
    }
}
