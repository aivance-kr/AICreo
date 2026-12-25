<?php

declare(strict_types=1);

use CodeIgniter\Router\RouteCollection;
use Config\I18n;

/** @var RouteCollection $routes */

// ─── 공개 화면 (기본 언어는 접두어 없이, 그 밖의 사용 언어는 /{코드}/ 아래에 같은 라우트를 등록) ──
$front = static function (RouteCollection $routes): void {
    $routes->get('/', 'Front\HomeController::index');
    $routes->get('feed', 'Front\FeedController::index');
    $routes->get('rss', 'Front\FeedController::index');
    $routes->get('llms.txt', 'Front\LlmsController::index');
    $routes->get('search', 'Front\SearchController::index');
    $routes->get('series', 'Front\SeriesController::index');
    $routes->get('series/(:segment)', 'Front\SeriesController::show/$1');
    $routes->get('archive', 'Front\ArchiveController::index');
    $routes->get('archive/(:num)/(:num)', 'Front\ArchiveController::month/$1/$2');
    $routes->get('tags', 'Front\TagController::index');
    $routes->get('tags/(:segment)', 'Front\TagController::show/$1');
    $routes->get('write', 'Front\BoardController::writeChoose');
    $routes->get('board/(:segment)', 'Front\BoardController::index/$1');
    $routes->get('board/(:segment)/write', 'Front\BoardController::write/$1');
    $routes->post('board/(:segment)/write', 'Front\BoardController::store/$1');
    $routes->get('board/(:segment)/(:num)', 'Front\BoardController::view/$1/$2');
    $routes->post('board/(:segment)/(:num)/like', 'Front\BoardController::like/$1/$2');
    $routes->get('board/(:segment)/(:num)/edit', 'Front\BoardController::edit/$1/$2');
    $routes->post('board/(:segment)/(:num)/edit', 'Front\BoardController::update/$1/$2');
    $routes->post('board/(:segment)/(:num)/delete', 'Front\BoardController::delete/$1/$2');
    $routes->post('board/(:segment)/(:num)/verify', 'Front\BoardController::guestVerify/$1/$2');
    $routes->get('board/file/(:num)/download', 'Front\BoardController::download/$1');
    $routes->post('board/(:segment)/(:num)/comment', 'Front\BoardController::commentStore/$1/$2');
    $routes->post('board/(:segment)/(:num)/comment/(:num)/delete', 'Front\BoardController::commentDelete/$1/$2/$3');
};

$front($routes);

// 다국어를 켠 경우 기본 언어 접두어(/ko/...)도 등록한다 — LocaleFilter 가 접두어 없는 주소로 301 보내려면 라우트가 매칭돼야 한다
$i18n = config(I18n::class);

if ($i18n->prefixedLocales() !== []) {
    foreach ($i18n->locales() as $locale) {
        $routes->group($locale, $front);
    }
}

// ─── 크롤러 진입점 (SEO/GEO) — 반드시 catch-all '(:segment)' 보다 위 ─────────────
$routes->get('sitemap.xml', 'Front\SitemapController::index');
$routes->get('sitemap-(:segment)\\.xml', 'Front\SitemapController::locale/$1');
$routes->get('robots.txt', 'Front\RobotsController::index');
$routes->get('indexnow-key.txt', 'Front\IndexNowController::key');
$routes->get('og/(:num)\\.png', 'Front\OgImageController::post/$1');
$routes->get('preview/(:segment)', 'Front\PreviewController::show/$1');

// ─── 인증 ────────────────────────────────────────────────────────────────────
$routes->get('auth/login', 'Front\AuthController::login');
$routes->post('auth/login', 'Front\AuthController::loginProcess');
$routes->get('auth/2fa', 'Front\TwoFactorController::form');
$routes->post('auth/2fa', 'Front\TwoFactorController::verify');
$routes->post('auth/passkey/options', 'Front\PasskeyController::options');
$routes->post('auth/passkey/verify', 'Front\PasskeyController::verify');
$routes->get('auth/logout', 'Front\AuthController::logout');
$routes->get('auth/register', 'Front\AuthController::register');
$routes->post('auth/register', 'Front\AuthController::registerProcess');
$routes->get('auth/profile', 'Front\AuthController::profile');
$routes->post('auth/profile', 'Front\AuthController::profileUpdate');
$routes->post('auth/withdraw', 'Front\AuthController::withdraw');

// ─── 내 플러그인 (회원) ───────────────────────────────────────────────────────
// entitlement 필터를 걸지 않는다 — EntitlementFilter 가 미보유 사용자를 이리로 보낸다 (걸면 무한 리다이렉트)
$routes->group('my', ['filter' => 'auth:member'], static function ($routes): void {
    $routes->get('plugins', 'My\PluginController::index');
    $routes->post('plugins/(:segment)/cancel', 'My\PluginController::cancelSubscription/$1');
    $routes->post('plugins/(:segment)/activate', 'My\PluginController::activate/$1');
});

// ─── 소셜 로그인 ──────────────────────────────────────────────────────────────
$routes->get('auth/social/(:segment)', 'Front\SocialAuthController::redirect/$1');
$routes->get('auth/social/(:segment)/callback', 'Front\SocialAuthController::callback/$1');

// ─── 에디터 이미지 업로드 ─────────────────────────────────────────────────────
$routes->post('board/image-upload', 'Front\BoardController::imageUpload');
$routes->post('board/video-upload', 'Front\BoardController::videoUpload');
$routes->post('board/series-suggest', 'Front\BoardController::seriesSuggest');
$routes->post('board/ai-suggest', 'Front\BoardController::aiSuggest');

// ─── 문의폼 ───────────────────────────────────────────────────────────────────
$routes->post('inquiry/submit', 'Front\PageController::inquirySubmit');

// ─── 뉴스레터 구독 ────────────────────────────────────────────────────────────
$routes->post('newsletter/subscribe', 'Front\NewsletterController::subscribe');
$routes->get('newsletter/confirm/(:segment)', 'Front\NewsletterController::confirm/$1');
$routes->match(['get', 'post'], 'newsletter/unsubscribe/(:segment)', 'Front\NewsletterController::unsubscribe/$1');

// ─── 관리자 ──────────────────────────────────────────────────────────────────
$routes->group('admin', ['filter' => 'auth:admin'], static function ($routes): void {
    // 대시보드
    $routes->get('', 'Admin\DashboardController::index');
    $routes->get('dashboard', 'Admin\DashboardController::index');

    // 2단계 인증(TOTP)
    $routes->get('security', 'Admin\SecurityController::index');
    $routes->post('security/enable', 'Admin\SecurityController::enable');
    $routes->post('security/disable', 'Admin\SecurityController::disable');
    $routes->post('security/recovery', 'Admin\SecurityController::recovery');

    // 패스키(WebAuthn)
    $routes->post('security/passkeys/options', 'Admin\SecurityController::passkeyOptions');
    $routes->post('security/passkeys', 'Admin\SecurityController::passkeyRegister');
    $routes->post('security/passkeys/(:num)/delete', 'Admin\SecurityController::passkeyDelete/$1');

    // 도움말
    $routes->get('help', 'Admin\HelpController::index');

    // 페이지 관리
    $routes->get('pages', 'Admin\PageManagerController::index');
    $routes->get('pages/create', 'Admin\PageManagerController::create');
    $routes->post('pages/create', 'Admin\PageManagerController::store');
    $routes->get('pages/(:num)/edit', 'Admin\PageManagerController::edit/$1');
    $routes->post('pages/(:num)/edit', 'Admin\PageManagerController::update/$1');
    $routes->post('pages/(:num)/delete', 'Admin\PageManagerController::delete/$1');
    $routes->post('pages/(:num)/translate/(:segment)', 'Admin\PageManagerController::translate/$1/$2');

    // 게시판 관리
    $routes->get('boards', 'Admin\BoardManagerController::index');
    $routes->get('boards/create', 'Admin\BoardManagerController::create');
    $routes->post('boards/create', 'Admin\BoardManagerController::store');
    $routes->get('boards/(:num)/edit', 'Admin\BoardManagerController::edit/$1');
    $routes->post('boards/(:num)/edit', 'Admin\BoardManagerController::update/$1');
    $routes->get('boards/(:num)/posts', 'Admin\BoardManagerController::posts/$1');
    $routes->post('posts/(:num)/delete', 'Admin\BoardManagerController::deletePost/$1');

    // 글 수정 이력
    $routes->get('posts/(:num)/revisions', 'Admin\PostRevisionController::index/$1');
    $routes->get('posts/(:num)/revisions/(:num)', 'Admin\PostRevisionController::show/$1/$2');
    $routes->post('posts/(:num)/revisions/(:num)/restore', 'Admin\PostRevisionController::restore/$1/$2');
    $routes->get('posts/(:num)/preview-links', 'Admin\PostPreviewController::index/$1');
    $routes->post('posts/(:num)/preview-links', 'Admin\PostPreviewController::store/$1');
    $routes->post('posts/(:num)/preview-links/(:num)/revoke', 'Admin\PostPreviewController::revoke/$1/$2');

    // 게시판 카테고리 관리 (게시판마다 별도 관리)
    $routes->get('boards/(:num)/categories', 'Admin\BoardManagerController::categories/$1');
    $routes->post('boards/(:num)/categories', 'Admin\BoardManagerController::storeCategory/$1');
    $routes->post('boards/(:num)/categories/reorder', 'Admin\BoardManagerController::reorderCategories/$1');
    $routes->post('boards/(:num)/categories/(:num)/edit', 'Admin\BoardManagerController::updateCategory/$1/$2');
    $routes->post('boards/(:num)/categories/(:num)/delete', 'Admin\BoardManagerController::deleteCategory/$1/$2');

    // 메뉴 관리
    $routes->get('menus', 'Admin\MenuController::index');
    $routes->post('menus', 'Admin\MenuController::store');
    $routes->post('menus/reorder', 'Admin\MenuController::reorder');
    $routes->post('menus/(:num)/edit', 'Admin\MenuController::update/$1');
    $routes->post('menus/(:num)/delete', 'Admin\MenuController::delete/$1');

    // 미디어 라이브러리
    $routes->get('media', 'Admin\MediaController::index');
    $routes->get('media/list', 'Admin\MediaController::pickerList');
    $routes->post('media/upload', 'Admin\MediaController::upload');
    $routes->post('media/board/delete', 'Admin\MediaController::deleteBoard');
    $routes->post('media/(:num)/alt', 'Admin\MediaController::updateAlt/$1');
    $routes->post('media/(:num)/delete', 'Admin\MediaController::delete/$1');

    // 백업 관리
    $routes->get('backup', 'Admin\BackupController::index');
    $routes->post('backup/create', 'Admin\BackupController::create');
    $routes->get('backup/(:segment)', 'Admin\BackupController::download/$1');
    $routes->post('backup/restore', 'Admin\BackupController::restore');
    $routes->post('backup/restore-server', 'Admin\BackupController::restoreFromServer');

    // 사이트 설정
    $routes->get('settings', 'Admin\SettingController::index');
    // 글 서명 (settings/(:segment) 보다 먼저 와야 한다)
    $routes->get('settings/signatures', 'Admin\SignatureController::index');
    $routes->post('settings/signatures', 'Admin\SignatureController::store');
    $routes->post('settings/signatures/(:num)', 'Admin\SignatureController::update/$1');
    $routes->post('settings/signatures/(:num)/select', 'Admin\SignatureController::select/$1');
    $routes->post('settings/signatures/(:num)/delete', 'Admin\SignatureController::delete/$1');
    $routes->get('settings/(:segment)', 'Admin\SettingController::index/$1');
    $routes->post('settings/theme/upload', 'Admin\SettingController::uploadTheme');
    $routes->post('settings/(:segment)', 'Admin\SettingController::update/$1');

    // 전체 게시물 관리
    $routes->get('posts', 'Admin\PostController::index');
    $routes->post('posts/bulk-move', 'Admin\PostController::bulkMove');
    $routes->post('posts/bulk-category', 'Admin\PostController::bulkCategory');
    $routes->post('posts/(:num)/toggle', 'Admin\PostController::toggle/$1');
    $routes->post('posts/(:num)/translate/(:segment)', 'Admin\PostController::translate/$1/$2');
    $routes->post('posts/(:num)/delete', 'Admin\PostController::delete/$1');

    // 전체 댓글 관리
    $routes->get('comments', 'Admin\CommentController::index');
    $routes->post('comments/(:num)/toggle', 'Admin\CommentController::toggle/$1');
    $routes->post('comments/(:num)/approve', 'Admin\CommentController::approve/$1');
    $routes->post('comments/(:num)/delete', 'Admin\CommentController::delete/$1');

    // 휴지통
    $routes->get('trash', 'Admin\TrashController::index');
    $routes->post('trash/(:segment)/(:num)/restore', 'Admin\TrashController::restore/$1/$2');
    $routes->post('trash/(:segment)/(:num)/delete', 'Admin\TrashController::purge/$1/$2');

    // 접속 통계
    $routes->get('stats', 'Admin\StatsController::index');
    $routes->get('stats/posts', 'Admin\StatsController::posts');
    $routes->get('stats/paths', 'Admin\StatsController::paths');
    $routes->get('stats/day/(:segment)', 'Admin\StatsController::day/$1');
    $routes->post('stats/block-ip', 'Admin\StatsController::blockIp');

    // 차단 IP 목록
    $routes->get('blocked-ips', 'Admin\BlockedIpController::index');
    $routes->post('blocked-ips/(:num)/delete', 'Admin\BlockedIpController::delete/$1');
    $routes->get('logs', 'Admin\AdminLogController::index');

    // 리다이렉트 관리
    $routes->get('redirects', 'Admin\RedirectController::index');
    $routes->post('redirects', 'Admin\RedirectController::store');
    $routes->post('redirects/(:num)', 'Admin\RedirectController::update/$1');
    $routes->post('redirects/(:num)/toggle', 'Admin\RedirectController::toggle/$1');
    $routes->post('redirects/(:num)/delete', 'Admin\RedirectController::delete/$1');

    // 플러그인
    $routes->get('plugins', 'Admin\PluginController::index');
    $routes->post('plugins/sync', 'Admin\PluginController::sync');
    $routes->post('plugins/upload', 'Admin\PluginController::upload');
    $routes->get('plugins/(:segment)/readme', 'Admin\PluginController::readme/$1');
    $routes->get('plugins/(:segment)/settings', 'Admin\PluginController::settings/$1');
    $routes->post('plugins/(:segment)/settings', 'Admin\PluginController::saveSettings/$1');
    $routes->post('plugins/(:segment)/activate', 'Admin\PluginController::activate/$1');
    $routes->post('plugins/(:segment)/deactivate', 'Admin\PluginController::deactivate/$1');
    $routes->post('plugins/(:segment)/uninstall', 'Admin\PluginController::uninstall/$1');

    // 회원 관리
    $routes->get('users', 'Admin\UserController::index');
    $routes->get('users/(:num)/edit', 'Admin\UserController::edit/$1');
    $routes->post('users/(:num)/edit', 'Admin\UserController::update/$1');
    $routes->post('users/(:num)/delete', 'Admin\UserController::delete/$1');

    // 문의 수신함
    $routes->get('inquiries', 'Admin\InquiryController::index');
    $routes->get('inquiries/(:num)', 'Admin\InquiryController::view/$1');
    $routes->post('inquiries/(:num)/delete', 'Admin\InquiryController::delete/$1');
    $routes->get('inquiries/export', 'Admin\InquiryController::export');
    $routes->get('inquiries/(:num)/file/(:num)', 'Admin\InquiryController::file/$1/$2');

    // 문의 폼 빌더 (추가 항목)
    $routes->get('inquiry-fields', 'Admin\InquiryFieldController::index');
    $routes->post('inquiry-fields', 'Admin\InquiryFieldController::store');
    $routes->post('inquiry-fields/(:num)', 'Admin\InquiryFieldController::update/$1');
    $routes->post('inquiry-fields/(:num)/(up|down)', 'Admin\InquiryFieldController::move/$1/$2');
    $routes->post('inquiry-fields/(:num)/toggle', 'Admin\InquiryFieldController::toggle/$1');
    $routes->post('inquiry-fields/(:num)/delete', 'Admin\InquiryFieldController::delete/$1');

    // 배너 관리
    $routes->get('banners', 'Admin\BannerController::index');
    $routes->get('banners/create', 'Admin\BannerController::create');
    $routes->post('banners/create', 'Admin\BannerController::store');
    $routes->get('banners/(:num)/edit', 'Admin\BannerController::edit/$1');
    $routes->post('banners/(:num)/edit', 'Admin\BannerController::update/$1');
    $routes->post('banners/(:num)/delete', 'Admin\BannerController::delete/$1');

    // 팝업 관리
    $routes->get('popups', 'Admin\PopupController::index');
    $routes->get('popups/create', 'Admin\PopupController::create');
    $routes->post('popups/create', 'Admin\PopupController::store');
    $routes->get('popups/(:num)/edit', 'Admin\PopupController::edit/$1');
    $routes->post('popups/(:num)/edit', 'Admin\PopupController::update/$1');
    $routes->post('popups/(:num)/delete', 'Admin\PopupController::delete/$1');

    // 뉴스레터 구독자
    $routes->get('subscribers', 'Admin\SubscriberController::index');
    $routes->get('subscribers/export', 'Admin\SubscriberController::export');
    $routes->post('subscribers/(:num)/delete', 'Admin\SubscriberController::delete/$1');
    $routes->post('subscribers/(:num)/status', 'Admin\SubscriberController::status/$1');
    $routes->post('subscribers/(:num)/resend', 'Admin\SubscriberController::resend/$1');

    // 시리즈(연재) 관리
    $routes->get('series', 'Admin\SeriesController::index');
    $routes->post('series', 'Admin\SeriesController::store');
    $routes->post('series/(:num)', 'Admin\SeriesController::update/$1');
    $routes->post('series/(:num)/posts', 'Admin\SeriesController::addPosts/$1');
    $routes->post('series/(:num)/posts/order', 'Admin\SeriesController::reorderPosts/$1');
    $routes->post('series/(:num)/posts/(:num)/remove', 'Admin\SeriesController::removePost/$1/$2');
    $routes->post('series/(:num)/delete', 'Admin\SeriesController::delete/$1');

    // 광고 관리
    $routes->get('ads', 'Admin\AdController::index');
    $routes->get('ads/create', 'Admin\AdController::create');
    $routes->post('ads/create', 'Admin\AdController::store');
    $routes->get('ads/(:num)/edit', 'Admin\AdController::edit/$1');
    $routes->post('ads/(:num)/edit', 'Admin\AdController::update/$1');
    $routes->post('ads/(:num)/delete', 'Admin\AdController::delete/$1');
});

// ─── 플러그인 라우트 (활성 플러그인의 Routes.php 수집) ─────────────────────────
// 아래 동적 페이지 catch-all 두 개('{locale}/(:segment)', '(:segment)') 보다 반드시 위.
service('pluginManager')->loadRoutes($routes);

// ─── 동적 페이지 (반드시 마지막에 위치) ──────────────────────────────────────────
foreach ($i18n->prefixedLocales() !== [] ? $i18n->locales() : [] as $locale) {
    $routes->get($locale . '/(:segment)', 'Front\PageController::show/$1');
}
$routes->get('(:segment)', 'Front\PageController::show/$1');
