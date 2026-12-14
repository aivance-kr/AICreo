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
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Noto+Serif+KR:wght@600;700;900&family=Playfair+Display:ital,wght@1,500;1,700&display=swap">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/gh/orioncactus/pretendard@v1.3.9/dist/web/variable/pretendardvariable-dynamic-subset.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css"
          integrity="sha384-9ndCyUaIbzAi2FUVXJi0CjmCapSmO7SnpJef0486qhLnuZ2cdeRhO02iuK6FUUVM" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css"
          integrity="sha384-QuGBSgV5Im3DzL2z+8Ko9/hqNy/N0O7zwvXAtfd1MvPKWa/UbeLV65cfm4BV5Wgq" crossorigin="anonymous">
    <link rel="stylesheet" href="<?= asset_url('css/tokens.css') ?>">
    <link rel="stylesheet" href="<?= asset_url('css/post-content.css') ?>">
    <link rel="stylesheet" href="<?= asset_url('assets/css/about.css') ?>">
    <link rel="stylesheet" href="<?= asset_url('themes/velvet/css/style.css') ?>">
    <?= $this->renderSection('head') ?>
</head>
<body>

<a class="skip-link" href="#main-content"><?= esc(lang('Site.skipToContent')) ?></a>

<?php
$siteName = (string) ($settings['site_name'] ?? '');
$siteDesc = (string) ($settings['site_desc'] ?? '');
$homePath = (string) parse_url(locale_url(''), PHP_URL_PATH) ?: '/';
$isHome   = in_array(trim(uri_string(), '/'), ['', service('request')->getLocale()], true);
// 마지막 글자만 잉크그린으로 — 시안의 제호 강조
$brandHead = mb_substr($siteName, 0, -1);
$brandTail = mb_substr($siteName, -1);
// 뷰가 채우는 카테고리 구역은 메뉴바를 그리기 전에 받아 둔다.
$catsHtml   = trim($this->renderSection('cats'));
$searchHref = $isHome && ($settings['show_home_search'] ?? '1') === '1' ? '#vl-search' : (string) parse_url(locale_url('search'), PHP_URL_PATH);
?>
<div class="vl-wrap">
    <?php ob_start(); ?>
    <nav class="vl-account" aria-label="<?= esc(lang('Site.profile'), 'attr') ?>">
        <?php if ($authUser['loggedIn']): ?>
            <span class="vl-account__nick"><?= esc($authUser['nickname']) ?></span>
            <?php if ($authUser['role'] === 'admin'): ?><a href="/admin"><?= esc(lang('Site.admin')) ?></a><?php endif; ?>
            <a href="/auth/profile"><?= esc(lang('Site.profile')) ?></a>
            <a href="/auth/logout"><?= esc(lang('Site.logout')) ?></a>
        <?php else: ?>
            <a href="/auth/login"><?= esc(lang('Site.login')) ?></a>
        <?php endif; ?>
    </nav>
    <?php $account = ob_get_clean(); ?>

    <?php if ($isHome): ?>
    <header class="vl-masthead">
        <div class="vl-masthead__brand">
            <span class="vl-masthead__date"><?= esc(date('Y.m.d')) ?></span>
            <h1><a href="<?= esc($homePath, 'attr') ?>"><?php if (! empty($settings['site_logo'])): ?><img src="/<?= esc($settings['site_logo']) ?>" alt="<?= esc($siteName) ?>"><?php else: ?><?= esc($brandHead) ?><span><?= esc($brandTail) ?></span><?php endif; ?></a></h1>
            <span class="vl-vinyl" aria-hidden="true"></span>
        </div>
        <div class="vl-masthead__side">
            <?php if ($siteDesc !== ''): ?><p class="vl-tagline"><?= esc($siteDesc) ?></p><?php endif; ?>
            <?= $account ?>
        </div>
    </header>
    <?php else: ?>
    <header class="vl-top">
        <a class="vl-top__brand" href="<?= esc($homePath, 'attr') ?>"><?= esc($brandHead) ?><span><?= esc($brandTail) ?></span></a>
        <?php if ($siteDesc !== ''): ?><span class="vl-top__tag"><?= esc($siteDesc) ?></span><?php endif; ?>
        <?= $account ?>
    </header>
    <?php endif; ?>

    <?= view('themes/velvet/components/menubar', ['menus' => $menus, 'catsHtml' => $catsHtml, 'loggedIn' => $authUser['loggedIn'], 'searchHref' => $searchHref]) ?>
    <div class="vl-eq" aria-hidden="true"></div>

    <main id="main-content" tabindex="-1" class="velvet-main">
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

    <footer class="vl-footer">
        <div class="vl-footer__grid">
            <div>
                <p class="vl-footer__brand"><?= esc($brandHead) ?><span><?= esc($brandTail) ?></span></p>
                <?php if ($siteDesc !== ''): ?><p class="vl-footer__desc"><?= esc($siteDesc) ?></p><?php endif; ?>
                <a class="vl-rss" href="<?= esc(locale_url('rss'), 'attr') ?>"><i class="bi bi-rss-fill" aria-hidden="true"></i> <?= esc(lang('Site.rssSubscribe')) ?></a>
            </div>
            <?= $this->include('themes/default/components/site_footer_info') ?>
            <nav class="vl-footer__nav" aria-label="<?= esc(lang('Site.footerMenu'), 'attr') ?>">
                <?php foreach ($menus as $menu): ?>
                <a href="<?= esc($menu['url'], 'attr') ?>"<?= $menu['target'] === '_blank' ? ' target="_blank" rel="noopener"' : '' ?>><?= esc($menu['title']) ?><?php if ($menu['target'] === '_blank'): ?><span class="visually-hidden"> <?= esc(lang('Site.newWindow')) ?></span><?php endif; ?></a>
                <?php endforeach; ?>
                <?php if (! empty($archiveCounts)): ?><a href="/archive"><?= esc(lang('Site.velvetArchive')) ?></a><?php endif; ?>
            </nav>
        </div>
        <p class="vl-chacha">
            <svg width="26" height="16" viewBox="0 0 26 16" aria-hidden="true" focusable="false"><path d="M3 13c1-4 5-6 9-6 3 0 5 1 7 3l2-3c.4-.6 1.4-.3 1.4.5L22 12c0 1-1 2-3 2H6c-2 0-3.4-.6-3-1Z" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round"/></svg>
            <span><?= esc(lang('Site.velvetCatLine')) ?></span>
        </p>
    </footer>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js" defer
        integrity="sha384-geWF76RCwLtnZ8qwWowPQNguL3RmwHVBC9FhGdlKrxdiJJigb/j/68SIy3Te4Bkz" crossorigin="anonymous"></script>
<script src="/themes/default/js/main.js" defer></script>
<?= $this->renderSection('scripts') ?>
<script src="<?= asset_url('themes/velvet/js/velvet.js') ?>" defer></script>
<?= $this->include('themes/default/components/popups') ?>
<script src="/themes/default/js/popup.js" defer></script>
</body>
</html>
