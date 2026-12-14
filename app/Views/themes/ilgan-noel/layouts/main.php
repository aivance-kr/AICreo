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
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Noto+Sans+KR:wght@400;500;700&family=Noto+Serif+KR:wght@600;700;900&display=swap">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css"
          integrity="sha384-9ndCyUaIbzAi2FUVXJi0CjmCapSmO7SnpJef0486qhLnuZ2cdeRhO02iuK6FUUVM" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css"
          integrity="sha384-QuGBSgV5Im3DzL2z+8Ko9/hqNy/N0O7zwvXAtfd1MvPKWa/UbeLV65cfm4BV5Wgq" crossorigin="anonymous">
    <link rel="stylesheet" href="<?= asset_url('css/tokens.css') ?>">
    <link rel="stylesheet" href="<?= asset_url('css/sidebar-widgets.css') ?>">
    <link rel="stylesheet" href="<?= asset_url('css/post-content.css') ?>">
    <link rel="stylesheet" href="<?= asset_url('assets/css/about.css') ?>">
    <link rel="stylesheet" href="<?= asset_url('themes/ilgan-noel/css/style.css') ?>">
    <?= $this->renderSection('head') ?>
</head>
<body>

<a class="skip-link" href="#main-content"><?= esc(lang('Site.skipToContent')) ?></a>

<?php
$todayLabel = lang('Site.todayLabel', [date('Y'), lang('Site.month' . date('n')), date('j'), lang('Site.weekday' . date('w'))]);
// 1~2월에 켜 두면 지난해 겨울호다.
$winterYear = (int) date('Y') - ((int) date('n') < 3 ? 1 : 0);
$siteName   = (string) ($settings['site_name'] ?? '');

// 뷰가 채우는 구역. 사이드바를 따로 주지 않은 화면은 광고·많이 읽은 글만 싣는다.
$catsHtml    = trim($this->renderSection('cats'));
$topHtml     = trim($this->renderSection('top'));
$bottomHtml  = trim($this->renderSection('bottom'));
$sidebarHtml = trim($this->renderSection('sidebar'));
if ($sidebarHtml === '') {
    $sidebarHtml = trim(view('themes/ilgan-noel/components/sidebar', ['parts' => ['ad', 'popular']]));
}

$homePath = (string) parse_url(locale_url(''), PHP_URL_PATH);
$homePath = $homePath === '' ? '/' : $homePath;
$hasHome  = in_array('/', array_column($menus, 'url'), true);
$address  = trim((string) ($settings['address'] ?? ''));
$motto    = esc((string) ($settings['site_desc'] ?? ''));
$motto    = str_replace('차차', '<b>차차</b>', $motto); // 시안의 금색 강조
?>
<canvas class="ix-snow" aria-hidden="true"></canvas>
<div class="ix-sheet">
<header class="ix-mast">
        <div class="ix-utility">
            <span class="ix-utility__site"><?= esc((string) parse_url(base_url(), PHP_URL_HOST)) ?></span>
            <span><?= esc($siteName) ?></span>
            <nav class="ix-account" aria-label="<?= esc(lang('Site.profile'), 'attr') ?>">
                <?php if ($authUser['loggedIn']): ?>
                    <span class="ix-account__nick"><?= esc(lang('Site.noelNick', [(string) $authUser['nickname']])) ?></span>
                    <?php if ($authUser['role'] === 'admin'): ?><a href="/admin"><?= esc(lang('Site.admin')) ?></a><?php endif; ?>
                    <a href="/auth/profile"><?= esc(lang('Site.profile')) ?></a>
                    <a href="/auth/logout"><?= esc(lang('Site.logout')) ?></a>
                <?php else: ?>
                    <a href="/auth/login"><?= esc(lang('Site.login')) ?></a>
                <?php endif; ?>
                <a class="ix-write" href="/write"><?= esc(lang('Board.writePost')) ?></a>
            </nav>
        </div>

        <div class="ix-masthead">
            <p class="ix-masthead__side"><?= esc($todayLabel) ?><?php if ($address !== ''): ?><br><?= esc(lang('Site.noelPublishedAt', [$address])) ?><?php endif; ?></p>
            <div class="ix-masthead__center">
                <a class="ix-brand" href="<?= esc($homePath, 'attr') ?>"><?php if (! empty($settings['site_logo'])): ?><img src="/<?= esc($settings['site_logo']) ?>" alt="<?= esc($siteName) ?>"><?php else: ?><?= esc($siteName) ?><?php endif; ?></a>
                <?php if ($motto !== ''): ?><p class="ix-motto"><?= $motto /* 위에서 esc 처리 */ ?></p><?php endif; ?>
            </div>
            <p class="ix-masthead__side ix-masthead__side--right"><strong><?= esc(lang('Site.noelEdition')) ?></strong><br><?= esc(lang('Site.noelSeason', [(string) $winterYear])) ?> · <?= esc(lang('Site.noelBase')) ?></p>
        </div>

        <div class="ix-garland" aria-hidden="true"></div>

        <nav class="ix-menubar" aria-label="<?= esc(lang('Site.mainMenu'), 'attr') ?>">
            <?php if (! $hasHome): ?><a class="ix-menubar__home nav-link" href="<?= esc($homePath, 'attr') ?>"><?= esc(lang('Site.home')) ?></a><?php endif; ?>
            <?= view('themes/default/components/menu_items', ['menus' => $menus, 'navClass' => 'ix-nav']) ?>
            <?= $catsHtml ?>
        </nav>
</header>

<main id="main-content" tabindex="-1" class="il-main ix-main">
    <?php foreach (['success' => 'success', 'warning' => 'warning', 'error' => 'danger'] as $key => $cls): ?>
        <?php if (session()->has($key)): ?>
        <div class="alert alert-<?= $cls ?> alert-dismissible fade show" role="alert">
            <?= esc(session($key)) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="<?= esc(lang('Site.closeAlert'), 'attr') ?>"></button>
        </div>
        <?php endif; ?>
    <?php endforeach; ?>

    <?= $topHtml ?>
    <div class="ix-layout<?= $sidebarHtml !== '' ? ' has-aside' : '' ?>">
        <div class="ix-column">
            <?= $this->renderSection('content') ?>
        </div>
        <?php if ($sidebarHtml !== ''): ?>
        <aside class="ix-aside" aria-label="<?= esc(lang('Site.sidebar'), 'attr') ?>">
            <?= $sidebarHtml ?>
        </aside>
        <?php endif; ?>
    </div>
    <?= $bottomHtml ?>
</main>

<?= view('themes/ilgan-noel/components/noel_footer') ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js" defer
        integrity="sha384-geWF76RCwLtnZ8qwWowPQNguL3RmwHVBC9FhGdlKrxdiJJigb/j/68SIy3Te4Bkz" crossorigin="anonymous"></script>
<script src="/themes/default/js/main.js" defer></script>
<?= $this->renderSection('scripts') ?>
<script src="<?= asset_url('themes/ilgan-noel/js/noel.js') ?>" defer></script>
<?= $this->include('themes/default/components/popups') ?>
<script src="/themes/default/js/popup.js" defer></script>
</body>
</html>
