<!DOCTYPE html>
<html lang="<?= esc(html_lang()) ?>" data-bs-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="light dark">
    <script>
    // 기기 설정을 따라 라이트/다크를 고른다 (첫 화면이 깜빡이지 않게 head 에서 바로 적용).
    if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) {
        document.documentElement.setAttribute('data-bs-theme', 'dark');
    }
    </script>
    <?php
    $seo = new \App\Libraries\SeoHelper($settings);
    echo $seo->render($page ?? null);
    echo $seo->gaScript();
    echo $seo->headScript();

    // JSON-LD (GEO): 전 페이지 공통 Organization·WebSite + 페이지별 그래프
    $ld     = new \App\Libraries\Seo\JsonLdBuilder();
    $graphs = [$ld->organization($settings), $ld->website($settings)];
    foreach (($jsonLd ?? []) as $node) {
        $graphs[] = $node;
    }
    echo $ld->render($graphs);
    ?>
    <?php if (! empty($settings['favicon'])): ?>
    <link rel="icon" href="/<?= esc($settings['favicon']) ?>">
    <?php else: ?>
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
    <?php endif; ?>
    <link rel="preconnect" href="https://cdn.jsdelivr.net">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Noto+Serif+KR:wght@400;500;600;700;900&family=IBM+Plex+Mono:wght@400;500&display=swap">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/gh/orioncactus/pretendard@v1.3.9/dist/web/variable/pretendardvariable-dynamic-subset.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css"
          integrity="sha384-9ndCyUaIbzAi2FUVXJi0CjmCapSmO7SnpJef0486qhLnuZ2cdeRhO02iuK6FUUVM" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css"
          integrity="sha384-QuGBSgV5Im3DzL2z+8Ko9/hqNy/N0O7zwvXAtfd1MvPKWa/UbeLV65cfm4BV5Wgq" crossorigin="anonymous">
    <link rel="stylesheet" href="<?= asset_url('css/tokens.css') ?>">
    <link rel="stylesheet" href="<?= asset_url('css/post-content.css') ?>">
    <link rel="stylesheet" href="<?= asset_url('assets/css/about.css') ?>">
    <link rel="stylesheet" href="<?= asset_url('themes/nocturne/css/style.css') ?>">
    <?= $this->renderSection('head') ?>
</head>
<body>

<a class="skip-link" href="#main-content"><?= esc(lang('Site.skipToContent')) ?></a>

<?php
$siteName = (string) ($settings['site_name'] ?? '');
$siteDesc = (string) ($settings['site_desc'] ?? '');
$homePath = (string) parse_url(locale_url(''), PHP_URL_PATH) ?: '/';
$isHome   = in_array(trim(uri_string(), '/'), ['', service('request')->getLocale()], true);
// 제호 끝에 브라스 점 하나 — 시안의 제호 강조
$brandHead = $siteName;
$brandTail = '.';
// 시안 제호 위 키커: "2026년 12월 14일 월요일 · 도메인"
$weekdays = ['일', '월', '화', '수', '목', '금', '토'];
$kicker   = service('request')->getLocale() === 'ko'
    ? date('Y년 n월 j일') . ' ' . $weekdays[(int) date('w')] . '요일'
    : date('F j, Y · l');
$kicker .= ' · ' . (string) parse_url(base_url(), PHP_URL_HOST);
// 뷰가 채우는 카테고리 구역은 메뉴바를 그리기 전에 받아 둔다.
$catsHtml   = trim($this->renderSection('cats'));
$searchHref = (string) parse_url(locale_url('search'), PHP_URL_PATH);
?>
<div class="nc-wrap">
    <?php ob_start(); ?>
    <nav class="nc-account" aria-label="<?= esc(lang('Site.profile'), 'attr') ?>">
        <?php if ($authUser['loggedIn']): ?>
            <span class="nc-account__nick"><?= esc($authUser['nickname']) ?></span>
            <?php if ($authUser['role'] === 'admin'): ?><a href="/admin"><?= esc(lang('Site.admin')) ?></a><?php endif; ?>
            <a href="/auth/profile"><?= esc(lang('Site.profile')) ?></a>
            <a href="/auth/logout"><?= esc(lang('Site.logout')) ?></a>
        <?php else: ?>
            <a href="/auth/login"><?= esc(lang('Site.login')) ?></a>
        <?php endif; ?>
    </nav>
    <?php $account = ob_get_clean(); ?>

    <?php if ($isHome): ?>
    <header class="nc-masthead">
        <div class="nc-masthead__brand">
            <p class="nc-masthead__date"><?= esc($kicker) ?></p>
            <h1><a href="<?= esc($homePath, 'attr') ?>"><?php if (! empty($settings['site_logo'])): ?><img src="/<?= esc($settings['site_logo']) ?>" alt="<?= esc($siteName) ?>"><?php else: ?><?= esc($brandHead) ?><span><?= esc($brandTail) ?></span><?php endif; ?></a></h1>
            <?php if ($siteDesc !== ''): ?><p class="nc-mast-sub"><b><?= esc($siteDesc) ?></b></p><?php endif; ?>
        </div>
        <div class="nc-masthead__side">
            <?= view('themes/nocturne/components/keys') ?>
            <?= $account ?>
        </div>
    </header>
    <?php else: ?>
    <header class="nc-top">
        <a class="nc-top__brand" href="<?= esc($homePath, 'attr') ?>"><?= esc($brandHead) ?><span><?= esc($brandTail) ?></span></a>
        <?php if ($siteDesc !== ''): ?><span class="nc-top__tag"><?= esc($siteDesc) ?></span><?php endif; ?>
        <?= $account ?>
    </header>
    <?php endif; ?>

    <?= view('themes/nocturne/components/menubar', ['menus' => $menus, 'catsHtml' => $catsHtml, 'loggedIn' => $authUser['loggedIn'], 'searchHref' => $searchHref]) ?>

    <main id="main-content" tabindex="-1" class="nocturne-main">
        <?php foreach (['success' => 'success', 'warning' => 'warning', 'error' => 'danger'] as $key => $cls): ?>
            <?php if (session()->has($key)): ?>
            <div class="alert alert-<?= $cls ?> alert-dismissible fade show mt-3" role="alert">
                <?= esc(session($key)) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="<?= esc(lang('Site.closeAlert'), 'attr') ?>"></button>
            </div>
            <?php endif; ?>
        <?php endforeach; ?>

        <?= $this->renderSection('content') ?>
    </main>

    <footer class="nc-footer">
        <div class="nc-footer__grid">
            <div>
                <p class="nc-footer__brand"><?= esc($brandHead) ?><span><?= esc($brandTail) ?></span></p>
                <?php if ($siteDesc !== ''): ?><p class="nc-footer__desc"><?= esc($siteDesc) ?></p><?php endif; ?>
            </div>
            <div class="nc-footer__col">
                <h4><?= esc(lang('Site.nocturneNewsletter')) ?></h4>
                <?php if (($settings['show_footer_newsletter'] ?? '1') === '1'): ?>
                <div class="site-footer__newsletter position-relative">
                    <?= view('themes/default/components/newsletter_form', ['inputId' => 'footer-newsletter-email', 'note' => lang('Site.nocturneNewsletterNote')]) ?>
                </div>
                <?php endif; ?>
                <?= view('themes/default/components/site_footer_info', ['showNewsletter' => false, 'showRss' => false, 'settings' => $settings]) ?>
            </div>
            <nav class="nc-footer__col nc-footer__nav" aria-label="<?= esc(lang('Site.footerMenu'), 'attr') ?>">
                <h4><?= esc(lang('Site.nocturneBrowse')) ?></h4>
                <ul class="nc-foot-links">
                    <li><a href="<?= esc(locale_url('series'), 'attr') ?>"><?= esc(lang('Site.nocturneSeries')) ?></a></li>
                    <?php foreach ($menus as $menu): ?>
                    <?php if (rtrim((string) parse_url($menu['url'], PHP_URL_PATH), '/') === '/about'): ?>
                    <li><a href="<?= esc($menu['url'], 'attr') ?>"><?= esc(lang('Site.nocturneAbout')) ?></a></li>
                    <?php break; endif; ?>
                    <?php endforeach; ?>
                    <li><a href="<?= esc(locale_url('rss'), 'attr') ?>"><?= esc(lang('Site.nocturneRssFeed')) ?></a></li>
                    <li><a href="<?= esc($searchHref, 'attr') ?>"><?= esc(lang('Site.seogaSearch')) ?></a></li>
                </ul>
            </nav>
        </div>
        <div class="nc-footer__base">
            <span><?= esc($settings['copyright'] ?? '') ?><?php if (! empty($settings['business_num'])): ?> · <?= esc(lang('Site.businessNum')) ?> <?= esc($settings['business_num']) ?><?php endif; ?></span>
            <span><?= esc(lang('Site.nocturneThemeLabel')) ?></span>
        </div>
    </footer>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js" defer
        integrity="sha384-geWF76RCwLtnZ8qwWowPQNguL3RmwHVBC9FhGdlKrxdiJJigb/j/68SIy3Te4Bkz" crossorigin="anonymous"></script>
<script src="/themes/default/js/main.js" defer></script>
<?= $this->renderSection('scripts') ?>
<script src="<?= asset_url('themes/nocturne/js/nocturne.js') ?>" defer></script>
<?= $this->include('themes/default/components/popups') ?>
<script src="/themes/default/js/popup.js" defer></script>
</body>
</html>
