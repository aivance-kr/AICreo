<!DOCTYPE html>
<html lang="<?= esc(html_lang()) ?>" data-bs-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="light dark">
    <script>
    // 시안대로 낮(라이트)이 기본. 방문자가 고른 값만 기억한다 (첫 화면이 깜빡이지 않게 head 에서 바로 적용).
    try { if (localStorage.getItem('cc-theme') === 'dark') { document.documentElement.setAttribute('data-bs-theme', 'dark'); } } catch (e) {}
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
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Noto+Serif+KR:wght@600;700;900&display=swap">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/gh/orioncactus/pretendard@v1.3.9/dist/web/variable/pretendardvariable-dynamic-subset.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css"
          integrity="sha384-9ndCyUaIbzAi2FUVXJi0CjmCapSmO7SnpJef0486qhLnuZ2cdeRhO02iuK6FUUVM" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css"
          integrity="sha384-QuGBSgV5Im3DzL2z+8Ko9/hqNy/N0O7zwvXAtfd1MvPKWa/UbeLV65cfm4BV5Wgq" crossorigin="anonymous">
    <link rel="stylesheet" href="<?= asset_url('css/tokens.css') ?>">
    <link rel="stylesheet" href="<?= asset_url('css/post-content.css') ?>">
    <link rel="stylesheet" href="<?= asset_url('assets/css/about.css') ?>">
    <link rel="stylesheet" href="<?= asset_url('themes/chacha/css/style.css') ?>">
    <?= $this->renderSection('head') ?>
</head>
<body>

<a class="skip-link" href="#main-content"><?= esc(lang('Site.skipToContent')) ?></a>

<!-- 발바닥 심볼 — 모티브 장치(발자국 궤적·꼬리 구분선·활성 카테고리·공지)에만 쓴다 -->
<svg width="0" height="0" style="position:absolute" aria-hidden="true" focusable="false">
    <symbol id="cc-paw" viewBox="0 0 100 100">
        <ellipse cx="50" cy="70" rx="25" ry="19"/>
        <ellipse cx="19" cy="47" rx="10.5" ry="14.5" transform="rotate(-20 19 47)"/>
        <ellipse cx="39" cy="33" rx="11" ry="15.5" transform="rotate(-6 39 33)"/>
        <ellipse cx="61" cy="33" rx="11" ry="15.5" transform="rotate(6 61 33)"/>
        <ellipse cx="81" cy="47" rx="10.5" ry="14.5" transform="rotate(20 81 47)"/>
    </symbol>
</svg>

<?php
$siteName = (string) ($settings['site_name'] ?? '');
$siteDesc = (string) ($settings['site_desc'] ?? '');
$siteHost = (string) parse_url(base_url(), PHP_URL_HOST);
$homePath = (string) parse_url(locale_url(''), PHP_URL_PATH) ?: '/';
$isHome   = in_array(trim(uri_string(), '/'), ['', service('request')->getLocale()], true);
$weekdays = ['일', '월', '화', '수', '목', '금', '토'];
// 뷰가 채우는 카테고리 구역은 메뉴바를 그리기 전에 받아 둔다(홈은 비어 있음).
$catsHtml = trim($this->renderSection('cats'));
?>
<div class="cc-sheet">
    <!-- 배경 발자국 궤적: 대각선으로 몇 개만 -->
    <div class="cc-paw-trail" aria-hidden="true">
        <?php foreach ([['340px', 'left:2%', '-24deg', '.1s'], ['430px', 'left:9%', '-18deg', '.35s'], ['520px', 'left:16%', '-26deg', '.6s'], ['1180px', 'right:5%', '20deg', '.2s'], ['1270px', 'right:12%', '14deg', '.45s'], ['1360px', 'right:19%', '22deg', '.7s']] as [$top, $side, $rot, $delay]): ?>
        <svg style="top:<?= $top ?>;<?= $side ?>;--r:<?= $rot ?>;animation-delay:<?= $delay ?>"><use href="#cc-paw" fill="currentColor"/></svg>
        <?php endforeach; ?>
    </div>

    <header class="cc-header">
        <div class="cc-masthead-row">
            <time class="cc-v-date" datetime="<?= esc(date('Y-m-d'), 'attr') ?>"><?= esc(date('Y년 n월 j일') . ' ' . $weekdays[(int) date('w')] . '요일') ?></time>
            <a class="cc-brand" href="<?= esc($homePath, 'attr') ?>">
                <span class="cc-window-mark" aria-hidden="true"><i></i><i></i><i></i><i></i></span>
                <div>
                    <?php if ($isHome): ?><h1 class="cc-masthead"><?= esc($siteName) ?></h1><?php else: ?><div class="cc-masthead"><?= esc($siteName) ?></div><?php endif; ?>
                    <div class="cc-masthead-sub"><?= esc(lang('Site.chachaMastSub', [strtoupper($siteHost)])) ?></div>
                </div>
            </a>
            <div class="cc-hero">
                <?php // 낮·밤 그림은 data-bs-theme 에 따라 CSS 가 한 장만 보여 준다. 밤 그림은 lazy 라 낮에는 내려받지 않는다. ?>
                <img class="cc-hero__day" src="/themes/chacha/img/chacha-hero-day.webp" alt="<?= esc(lang('Site.chachaHeroAlt'), 'attr') ?>" width="900" height="900" decoding="async" fetchpriority="high">
                <img class="cc-hero__night" src="/themes/chacha/img/chacha-hero.webp" alt="<?= esc(lang('Site.chachaHeroAlt'), 'attr') ?>" width="900" height="900" loading="lazy" decoding="async" fetchpriority="high">
            </div>
            <div class="cc-account">
                <?php if ($siteDesc !== ''): ?><p class="cc-tagline"><?= esc($siteDesc) ?></p><?php endif; ?>
                <nav class="cc-account-links" aria-label="<?= esc(lang('Site.chachaAccount'), 'attr') ?>">
                    <?php if ($authUser['loggedIn']): ?>
                    <a href="/write"><?= esc(lang('Site.chachaWrite')) ?></a>
                    <span class="cc-nick"><?= esc($authUser['nickname']) ?></span>
                    <?php if ($authUser['role'] === 'admin'): ?><a href="/admin"><?= esc(lang('Site.admin')) ?></a><?php endif; ?>
                    <a href="/auth/profile"><?= esc(lang('Site.profile')) ?></a>
                    <a href="/auth/logout"><?= esc(lang('Site.logout')) ?></a>
                    <?php else: ?>
                    <a href="/auth/login"><?= esc(lang('Site.login')) ?></a>
                    <?php endif; ?>
                    <button type="button" class="cc-theme-toggle" id="cc-theme-toggle" aria-pressed="false" data-label-dark="<?= esc(lang('Site.chachaToDark'), 'attr') ?>" data-label-light="<?= esc(lang('Site.chachaToLight'), 'attr') ?>"><span class="cc-theme-toggle__dot" aria-hidden="true"></span><span class="cc-theme-toggle__label"><?= esc(lang('Site.chachaToDark')) ?></span></button>
                </nav>
            </div>
        </div>

        <?= view('themes/chacha/components/menubar', ['menus' => $menus, 'catsHtml' => $catsHtml, 'homePath' => $homePath, 'isHome' => $isHome, 'searchHref' => (string) parse_url(locale_url('search'), PHP_URL_PATH)]) ?>
    </header>

    <main id="main-content" tabindex="-1" class="chacha-main">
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

    <footer class="cc-site-footer">
        <div class="cc-foot-grid">
            <?php if (($settings['show_footer_newsletter'] ?? '1') === '1'): ?>
            <div class="cc-foot-news">
                <h2><?= esc(lang('Site.chachaNewsTitle')) ?></h2>
                <p><?= esc(lang('Site.chachaNewsLead')) ?></p>
                <form class="cc-news-form" method="post" action="<?= esc(site_url('newsletter/subscribe'), 'attr') ?>">
                    <?= csrf_field() ?>
                    <input type="email" name="email" id="cc-news-email" placeholder="<?= esc(lang('Site.emailAddress'), 'attr') ?>" aria-label="<?= esc(lang('Site.emailAddress'), 'attr') ?>" required maxlength="190" autocomplete="email">
                    <div style="position:absolute;left:-9999px" aria-hidden="true">
                        <input type="text" name="<?= esc(\App\Controllers\Front\NewsletterController::HONEYPOT_FIELD, 'attr') ?>" id="cc-news-hp" value="" tabindex="-1" autocomplete="off">
                    </div>
                    <button type="submit" class="cc-btn cc-btn--primary"><?= esc(lang('Site.chachaSubscribe')) ?></button>
                </form>
                <p class="cc-news-note"><?= esc(\App\Libraries\NewsletterMailer::privacyNotice()) ?></p>
            </div>
            <?php endif; ?>
            <nav class="cc-foot-links" aria-label="<?= esc(lang('Site.footerMenu'), 'attr') ?>">
                <a href="<?= esc($homePath, 'attr') ?>"><?= esc(lang('Site.home')) ?></a>
                <?php foreach ($menus as $menu): ?>
                <?php if (($menu['url'] ?? '') === '/' || ($menu['url'] ?? '') === '') { continue; } ?>
                <a href="<?= esc($menu['url'], 'attr') ?>"<?= ($menu['target'] ?? '') === '_blank' ? ' target="_blank" rel="noopener"' : '' ?>><?= esc($menu['title']) ?></a>
                <?php endforeach; ?>
                <a href="<?= esc(locale_url('rss'), 'attr') ?>">RSS</a>
                <?php if (! empty($archiveCounts)): ?><a href="/archive"><?= esc(lang('Site.chachaArchive')) ?></a><?php endif; ?>
            </nav>
            <div class="cc-foot-cat">
                <img src="/themes/chacha/img/chacha-face.webp" alt="<?= esc(lang('Site.chachaFaceAlt'), 'attr') ?>" width="64" height="64" loading="lazy" decoding="async">
                <div class="cc-fc-name"><?= esc(lang('Site.chachaName')) ?></div>
            </div>
        </div>
        <div class="cc-foot-base">
            <span><?= esc($siteName) ?> · <?= esc($siteHost) ?><?php if (! empty($settings['business_num'])): ?> · <?= esc(lang('Site.businessNum')) ?> <?= esc($settings['business_num']) ?><?php endif; ?></span>
            <?php if ($siteDesc !== ''): ?><span><?= esc($siteDesc) ?></span><?php endif; ?>
            <span class="cc-theme-label">THEME · chacha — <?= esc(lang('Site.chachaThemeName')) ?></span>
        </div>
        <?= widget_slot('footer') ?>
    </footer>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js" defer
        integrity="sha384-geWF76RCwLtnZ8qwWowPQNguL3RmwHVBC9FhGdlKrxdiJJigb/j/68SIy3Te4Bkz" crossorigin="anonymous"></script>
<script src="/themes/default/js/main.js" defer></script>
<?= $this->renderSection('scripts') ?>
<script src="<?= asset_url('themes/chacha/js/chacha.js') ?>" defer></script>
<?= $this->include('themes/default/components/popups') ?>
<script src="/themes/default/js/popup.js" defer></script>
</body>
</html>
