<?php

declare(strict_types=1);

namespace App\Controllers\Front;

use App\Controllers\BaseController;
use App\Libraries\Seo\Alternates;
use App\Libraries\Seo\HomeIntro;
use App\Libraries\Seo\JsonLdBuilder;
use App\Libraries\ThemeView;
use App\Models\AdModel;
use App\Models\BannerModel;
use App\Models\BoardModel;
use App\Models\PageModel;
use App\Models\PostCommentModel;
use App\Models\PostModel;
use App\Models\SeriesModel;

class HomeController extends BaseController
{
    public function index(): string
    {
        // 홈에 최신 공지 3개 노출
        $boardModel = new BoardModel();
        $postModel  = new PostModel();

        $isBlogTheme = ThemeView::isBlogTheme($this->viewData['settings']['active_theme'] ?? 'default');
        $latestPosts = [];
        if (! $isBlogTheme && ($noticeBoard = $boardModel->getBySlug('notice'))) {
            $latestPosts = $postModel
                ->where('board_id', $noticeBoard['id'])
                ->where('is_active', 1)
                ->orderBy('id', 'DESC')
                ->findAll(3);
        }

        $blogPostLimit   = min(100, max(1, (int) ($this->viewData['settings']['blog_home_post_limit'] ?? 10)));
        $latestBlogPosts = $isBlogTheme ? $postModel->getLatestPublic($blogPostLimit, $this->request->getLocale()) : [];

        // 대표 글(최신 1편)과 같은 분류의 최근 공개 글 — 차차 테마 "함께 읽을 글"에 쓴다. 분류가 없거나 꺼져 있으면 빈 배열.
        $lead              = $latestBlogPosts[0] ?? null;
        $leadCategoryPosts = ($lead !== null && $lead['category_id'] !== null && ($lead['category_name'] ?? null) !== null)
            ? $postModel->getLatestPublic(2, $this->request->getLocale(), (int) $lead['category_id'], (int) $lead['id'])
            : [];

        // 블로그형 테마의 홈에 공급하는 공개 시리즈 (최근 글 순). 가공·개수 제한은 테마가 한다.
        $homeSeries = $isBlogTheme ? (new SeriesModel())->listPublic() : [];

        // 블로그형 테마의 홈에 공급하는 최신 공개 댓글 (비밀글·비공개 게시판 제외).
        $recentComments = $isBlogTheme ? model(PostCommentModel::class)->getRecentPublic(5, $this->request->getLocale()) : [];

        $bannerModel       = new BannerModel();
        $adModel           = new AdModel();
        $homePage          = (new PageModel())->getBySlug('home', $this->request->getLocale());
        $showLatestNotices = ($this->viewData['settings']['home_show_latest_notices'] ?? '1') === '1';

        $settings = $this->viewData['settings'] ?? [];
        $ld       = new JsonLdBuilder();
        $homeUrl  = locale_url('');

        // 기본 소개 화면일 때만 제품(SoftwareApplication)·FAQ JSON-LD 와 정답형 메타 설명을 쓴다.
        $introDesc = ($settings['site_desc'] ?? '') ?: HomeIntro::DESCRIPTION;
        $jsonLd    = $homePage === null
            ? [
                $ld->softwareApplication($settings['site_name'] ?? 'AICreo', HomeIntro::DESCRIPTION, $homeUrl, 'https://github.com/aivance-kr/AICreo'),
                $ld->faqPage(HomeIntro::faqs(), $homeUrl),
            ]
            : [];

        return $this->render('pages/home', [
            'jsonLd' => $jsonLd,
            'faqs'   => HomeIntro::faqs(),
            'page'   => [
                'title'          => $homePage['title'] ?? $this->viewData['settings']['site_name'] ?? '',
                'meta_title'     => ($homePage['meta_title'] ?? '') ?: ($homePage['title'] ?? $this->viewData['settings']['site_name'] ?? ''),
                'meta_desc'      => ($homePage['meta_desc'] ?? '') ?: ($homePage === null ? $introDesc : ($settings['site_desc'] ?? '')),
                'canonical'      => $homeUrl,
                'alternates'     => Alternates::forPath(''),
                'content'        => $homePage['content'] ?? '',
                'is_custom_home' => $homePage !== null,
            ],
            'latestPosts'       => $latestPosts,
            'latestBlogPosts'   => $latestBlogPosts,
            'leadCategoryPosts' => $leadCategoryPosts,
            'homeSeries'        => $homeSeries,
            'recentComments'    => $recentComments,
            'showLatestNotices' => $showLatestNotices,
            'mainTopBanners'    => $bannerModel->getActiveByPosition('main_top'),
            'mainBotBanners'    => $bannerModel->getActiveByPosition('main_bottom'),
            'homeTopAds'        => $adModel->getActiveByPosition('home_top'),
            'homeFeedAds'       => $adModel->getActiveByPosition('home_feed'),
            'homeBottomAds'     => $adModel->getActiveByPosition('home_bottom'),
        ]);
    }
}
