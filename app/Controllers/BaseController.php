<?php

namespace App\Controllers;

use App\Libraries\ThemeView;
use App\Libraries\TwoFactor;
use App\Models\AdModel;
use App\Models\BannerModel;
use App\Models\BoardCategoryModel;
use App\Models\BoardModel;
use App\Models\InquiryModel;
use App\Models\MenuModel;
use App\Models\PopupModel;
use App\Models\PostModel;
use App\Models\SettingModel;
use App\Models\UserModel;
use CodeIgniter\Controller;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Demo;
use Psr\Log\LoggerInterface;

class BaseController extends Controller
{
    /**
     * 비밀번호만 통과하고 2단계 인증을 기다리는 로그인의 세션 키
     */
    protected const array PENDING_LOGIN_KEYS = ['twofa_user_id', 'twofa_started', 'twofa_session_version'];

    /**
     * @var array<string, mixed>
     */
    protected array $viewData = [];

    public function initController(
        RequestInterface $request,
        ResponseInterface $response,
        LoggerInterface $logger,
    ): void {
        parent::initController($request, $response, $logger);

        // 전역 사이트 설정 (캐시됨)
        $settings = (new SettingModel())->getAllAsMap();

        // 전역 네비게이션 메뉴 (캐시됨)
        $menus = (new MenuModel())->getTree($this->request->getLocale());

        $boardCategories = [];
        $isBlogTheme     = ThemeView::isBlogTheme($settings['active_theme'] ?? 'default');
        if ($isBlogTheme) {
            $categoryModel = new BoardCategoryModel();

            foreach ((new BoardModel())->getActiveBoards() as $board) {
                $boardCategories[$board['slug']] = $categoryModel->getByBoard((int) $board['id']);
            }
        }

        // 로그인 정보
        $authUser = [
            'id'       => session()->get('user_id'),
            'nickname' => session()->get('user_nickname'),
            'role'     => session()->get('user_role') ?? 'guest',
            'loggedIn' => (bool) session()->get('user_id'),
        ];

        // 관리자용: 미읽음 문의 수
        $unreadInquiries = 0;
        if ($authUser['role'] === 'admin') {
            $unreadInquiries = (new InquiryModel())->getUnreadCount();
        }

        $isAdmin = str_starts_with(uri_string(), 'admin');

        $subLeftBanners = $isAdmin
            ? []
            : (new BannerModel())->getActiveByPosition('sub_left');

        $activePopups = $isAdmin
            ? []
            : (new PopupModel())->getActiveForPage(uri_string());

        // 사이드바 광고 — 블로그형 테마의 콘텐츠 페이지에만. 로그인·글쓰기·수정 같은
        // 게시자 콘텐츠가 없는 화면에는 광고를 싣지 않는다(애드센스 정책).
        $adSafe     = ! $isAdmin && preg_match('#^auth(/|$)|(^|/)(write|edit|password|delete)(/|$)#', uri_string()) !== 1;
        $sidebarAds = ($isBlogTheme && $adSafe) ? (new AdModel())->getActiveByPosition('sidebar') : [];

        // 사이드바 "많이 본 글" — 블로그형 테마에서만. 기간은 ?popular=all|7d|30d (기본 7d)
        $popularRaw    = $this->request->getGet('popular');
        $popularPeriod = is_string($popularRaw) ? $popularRaw : ''; // ?popular[]=x 배열 값은 무시
        $popularPeriod = isset(PostModel::POPULAR_PERIODS[$popularPeriod]) ? $popularPeriod : '7d';
        $popularPosts  = ($isBlogTheme && ! $isAdmin) ? (new PostModel())->getPopularCached($popularPeriod, 5, $this->request->getLocale()) : [];

        // 사이드바 아카이브 — 블로그형 테마에서만 (연·월별 공개 글 수, 캐시됨)
        $archiveCounts = ($isBlogTheme && ! $isAdmin) ? (new PostModel())->getArchiveCounts($this->request->getLocale()) : [];

        // 사이드바 태그 클라우드 — 블로그형 테마에서만, 상위 15개
        $tagCloud = ($isBlogTheme && ! $isAdmin) ? (new PostModel())->getTagCloud(15, $this->request->getLocale()) : [];

        // jsonLd 기본값을 항상 [] 로 명시 (Config\View::$saveData=true 공유 렌더러 누출 방지)
        $this->viewData = ['isDemo' => config(Demo::class)->enabled, 'settings' => $settings, 'menus' => $menus, 'boardCategories' => $boardCategories, 'authUser' => $authUser, 'unreadInquiries' => $unreadInquiries, 'subLeftBanners' => $subLeftBanners, 'activePopups' => $activePopups, 'sidebarAds' => $sidebarAds, 'popularPosts' => $popularPosts, 'popularPeriod' => $popularPeriod, 'archiveCounts' => $archiveCounts, 'tagCloud' => $tagCloud, 'jsonLd' => []];
    }

    /**
     * 인증(비밀번호·소셜)을 통과한 사용자의 로그인을 마무리한다.
     * 2단계 인증을 켠 관리자는 세션을 만들지 않고 코드 입력 단계로 보낸다.
     *
     * @param array<string, mixed> $user
     */
    protected function finishLogin(array $user): ResponseInterface
    {
        if ($user['role'] === 'admin' && TwoFactor::isEnabled($user)) {
            session()->regenerate(true);
            session()->set([
                'twofa_user_id'         => (int) $user['id'],
                'twofa_started'         => time(),
                'twofa_session_version' => (int) ($user['session_version'] ?? 0),
            ]);

            return redirect()->to('/auth/2fa');
        }

        return $this->startSession($user);
    }

    /**
     * 로그인 세션을 만든다. 2단계 인증까지 끝난 뒤(또는 필요 없는 사용자)에만 호출한다.
     *
     * @param array<string, mixed> $user
     */
    protected function startSession(array $user): ResponseInterface
    {
        return redirect()->to($this->openSession($user));
    }

    /**
     * 세션을 만들고 로그인 후 이동할 주소를 돌려준다(JSON 응답을 쓰는 패스키 로그인도 함께 쓴다).
     *
     * @param array<string, mixed> $user
     */
    protected function openSession(array $user): string
    {
        session()->regenerate(true);
        session()->set([
            'user_id'         => $user['id'],
            'user_nickname'   => $user['nickname'],
            'user_role'       => $user['role'],
            'session_version' => (int) ($user['session_version'] ?? 0),
        ]);

        (new UserModel())->updateLastLogin((int) $user['id']);

        return session()->getTempdata('redirect_url') ?? '/';
    }

    protected function getUserRole(): string
    {
        return session()->get('user_role') ?? 'guest';
    }

    /**
     * guest | member | admin 권한 체크
     */
    protected function checkPermission(string $required): bool
    {
        $role = $this->getUserRole();

        return match ($required) {
            'guest'  => true,
            'member' => in_array($role, ['member', 'admin'], true),
            'admin'  => $role === 'admin',
            default  => false,
        };
    }

    /**
     * @param array<string, mixed> $data
     */
    protected function render(string $view, array $data = []): string
    {
        return view($view, array_merge($this->viewData, $data));
    }
}
