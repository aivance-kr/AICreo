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
// 뷰가 채우는 카테고리 구역은 메뉴바를 그리기 전에 받아 둔다.
$catsHtml   = trim($this->renderSection('cats'));
$searchHref = (string) parse_url(locale_url('search'), PHP_URL_PATH);
?>
<div class="vl-wrap">
    <header>
        <div class="vl-masthead">
            <div class="vl-mast-left">
                <p class="vl-v-date"><time datetime="<?= esc(date('Y-m-d')) ?>"><?= esc(date('Y.m.d')) ?></time></p>
                <span class="vl-v-rule" aria-hidden="true"></span>
                <a class="vl-brand" href="<?= esc($homePath, 'attr') ?>" aria-label="<?= esc($siteName . ' ' . lang('Site.home'), 'attr') ?>">
                    <svg class="vl-logo-mark" viewBox="0 0 90 90" aria-hidden="true" focusable="false">
                        <rect x="3" y="3" width="84" height="84" fill="none" stroke="currentColor" stroke-width="6"/>
                        <line x1="52" y1="3" x2="52" y2="87" stroke="currentColor" stroke-width="5"/>
                        <line x1="3" y1="38" x2="87" y2="38" stroke="currentColor" stroke-width="5"/>
                        <rect class="vl-accent" x="60" y="10" width="20" height="20"/>
                    </svg>
                    <?php if ($isHome): ?><h1><?= esc($siteName) ?></h1><?php else: ?><div class="vl-site-title"><?= esc($siteName) ?></div><?php endif; ?>
                    <span class="vl-vinyl" aria-hidden="true"></span>
                </a>
            </div>
            <div class="vl-mast-right">
                <?php if ($siteDesc !== ''): ?><p class="vl-archive-line"><?= esc($siteDesc) ?></p><?php endif; ?>
                <nav class="vl-utility" aria-label="<?= esc(lang('Site.profile'), 'attr') ?>">
                    <?php if ($authUser['loggedIn']): ?>
                        <a class="vl-write" href="/write"><?= esc(lang('Board.writePost')) ?></a>
                        <span class="vl-nick"><?= esc($authUser['nickname']) ?></span>
                        <?php if ($authUser['role'] === 'admin'): ?><a href="/admin"><?= esc(lang('Site.admin')) ?></a><?php endif; ?>
                        <a href="/auth/profile"><?= esc(lang('Site.profile')) ?></a>
                        <a href="/auth/logout"><?= esc(lang('Site.logout')) ?></a>
                    <?php else: ?>
                        <a href="/auth/login"><?= esc(lang('Site.login')) ?></a>
                    <?php endif; ?>
                </nav>
            </div>
        </div>
        <?= view('themes/velvet/components/menubar', ['menus' => $menus, 'catsHtml' => $catsHtml, 'searchHref' => $searchHref]) ?>
        <div class="vl-eq" aria-hidden="true"><?php foreach ([5,9,6,13,8,4,11,7,14,6,10,5,12,8,3,9,13,6,11,7,4,10,14,8,5,12,7,9,3,11,6,13,8,5,10,14,7,4,12,9,6,11,8,3,13,10,5,7] as $h): ?><span style="height:<?= $h ?>px"></span><?php endforeach; ?></div>
    </header>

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
</div>

<footer class="vl-footer">
    <div class="vl-footer-in">
        <?php if (($settings['show_footer_newsletter'] ?? '1') === '1'): ?>
        <div class="vl-newsletter">
            <div>
                <h3><?= esc(lang('Site.velvetNewsletterName', [$siteName])) ?></h3>
                <p><?= esc(lang('Site.velvetNewsletterLead')) ?></p>
            </div>
            <form method="post" action="<?= esc(site_url('newsletter/subscribe'), 'attr') ?>">
                <?= csrf_field() ?>
                <input type="email" id="vl-nl-email" name="email" placeholder="<?= esc(lang('Site.emailAddress'), 'attr') ?>" aria-label="<?= esc(lang('Site.newsletterTitle'), 'attr') ?>" required maxlength="190" autocomplete="email">
                <div style="position:absolute;left:-9999px" aria-hidden="true">
                    <input type="text" id="vl-nl-hp" name="<?= esc(\App\Controllers\Front\NewsletterController::HONEYPOT_FIELD, 'attr') ?>" value="" tabindex="-1" autocomplete="off">
                </div>
                <button type="submit"><?= esc(lang('Site.velvetSubscribe')) ?></button>
            </form>
        </div>
        <p class="vl-news-msg"><?= esc(\App\Libraries\NewsletterMailer::privacyNotice()) ?></p>
        <?php endif; ?>
        <nav class="vl-footer-links" aria-label="<?= esc(lang('Site.footerMenu'), 'attr') ?>">
            <a href="<?= esc($homePath, 'attr') ?>"><?= esc(lang('Site.home')) ?></a>
            <?php foreach ($menus as $menu): ?>
                <?php if (($menu['url'] ?? '') === '/' || ($menu['url'] ?? '') === '') { continue; } ?>
            <a href="<?= esc($menu['url'], 'attr') ?>"<?= ($menu['target'] ?? '') === '_blank' ? ' target="_blank" rel="noopener"' : '' ?>><?= esc($menu['title']) ?></a>
            <?php endforeach; ?>
            <a href="<?= esc(locale_url('rss'), 'attr') ?>"><?= esc(lang('Site.rssSubscribe')) ?></a>
            <?php if (! empty($archiveCounts)): ?><a href="/archive"><?= esc(lang('Site.velvetArchive')) ?></a><?php endif; ?>
        </nav>
        <div class="vl-foot-bottom">
            <img class="vl-chacha" src="/themes/velvet/img/chacha-velvet.webp" alt="<?= esc(lang('Site.velvetChachaAlt'), 'attr') ?>" width="64" height="64" loading="lazy" decoding="async">
            <p class="vl-copyright">&copy; <?= date('Y') ?> <?= esc($siteName) ?> · <?= esc((string) parse_url(base_url(), PHP_URL_HOST)) ?> — <span class="vl-italic-accent"><?= esc(lang('Site.velvetTagline')) ?></span><?php if (! empty($settings['business_num'])): ?> · <?= esc(lang('Site.businessNum')) ?> <?= esc($settings['business_num']) ?><?php endif; ?></p>
        </div>
        <?= widget_slot('footer') ?>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js" defer
        integrity="sha384-geWF76RCwLtnZ8qwWowPQNguL3RmwHVBC9FhGdlKrxdiJJigb/j/68SIy3Te4Bkz" crossorigin="anonymous"></script>
<script src="/themes/default/js/main.js" defer></script>
<?= $this->renderSection('scripts') ?>
<script src="<?= asset_url('themes/velvet/js/velvet.js') ?>" defer></script>
<?= $this->include('themes/default/components/popups') ?>
<script src="/themes/default/js/popup.js" defer></script>
</body>
</html>
