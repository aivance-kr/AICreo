<?php
/**
 * 시안의 3단 푸터: 구독+고양이 한 줄 / 게시판 / 안내.
 *
 * @var array<string, mixed>       $settings
 * @var list<array<string, mixed>> $menus
 */
$siteName = (string) ($settings['site_name'] ?? '');
$boards   = [];
$guides   = [];

foreach ($menus as $menu) {
    foreach (array_merge([$menu], $menu['children'] ?? []) as $item) {
        $url = (string) ($item['url'] ?? '');
        if (str_starts_with($url, '/board/')) {
            $boards[$url] = $item;
        } elseif ($url !== '' && $url !== '#' && $url !== '/') {
            $guides[$url] = $item;
        }
    }
}
$sns = [];

foreach (['instagram' => 'snsInstagram', 'youtube' => 'snsYoutube', 'blog' => 'snsBlog', 'kakao' => 'snsKakao'] as $key => $label) {
    if (! empty($settings[$key])) {
        $sns[] = ['url' => (string) $settings[$key], 'label' => lang('Site.' . $label)];
    }
}
$contact = array_filter([$settings['email'] ?? '', $settings['phone'] ?? '']);
?>
<footer class="ix-footer">
    <div class="ix-footer-grid">
        <div>
            <h2><?= esc(lang('Site.noelNewsTitle', [$siteName])) ?></h2>
            <p><?= esc(lang('Site.noelNewsBody')) ?></p>
            <?php if (($settings['show_footer_newsletter'] ?? '1') === '1'): ?>
            <div class="ix-newsletter position-relative">
                <?= view('themes/default/components/newsletter_form', ['inputId' => 'footer-newsletter-email', 'dark' => false]) ?>
            </div>
            <?php endif; ?>
            <p class="ix-chacha">
                <?= view('themes/ilgan-noel/components/paw') ?>
                <span><?= esc(lang('Site.noelCatLine')) ?></span>
            </p>
        </div>
        <?php if ($boards !== []): ?>
        <nav aria-label="<?= esc(lang('Site.noelBoards'), 'attr') ?>">
            <h2><?= esc(lang('Site.noelBoards')) ?></h2>
            <ul>
                <?php foreach ($boards as $url => $item): ?>
                <li><a href="<?= esc($url) ?>"><?= esc($item['title']) ?><span aria-hidden="true">→</span></a></li>
                <?php endforeach; ?>
            </ul>
        </nav>
        <?php endif; ?>
        <nav aria-label="<?= esc(lang('Site.footerMenu'), 'attr') ?>">
            <h2><?= esc(lang('Site.noelGuide', [$siteName])) ?></h2>
            <ul>
                <?php foreach ($guides as $url => $item): ?>
                <li><a href="<?= esc($url) ?>"<?= ($item['target'] ?? '') === '_blank' ? ' target="_blank" rel="noopener"' : '' ?>><?= esc($item['title']) ?><span aria-hidden="true">→</span></a></li>
                <?php endforeach; ?>
                <li><a href="<?= esc(locale_url('rss'), 'attr') ?>"><?= esc(lang('Site.rssSubscribe')) ?><span aria-hidden="true">→</span></a></li>
                <?php foreach ($sns as $item): ?>
                <li><a href="<?= esc($item['url']) ?>" target="_blank" rel="noopener"><?= esc($item['label']) ?><span aria-hidden="true">↗</span></a></li>
                <?php endforeach; ?>
            </ul>
        </nav>
    </div>
    <div class="ix-copyright">
        <span><?= esc($settings['copyright'] ?? '') ?></span>
        <?php if ($contact !== []): ?><span><?= esc(implode(' · ', $contact)) ?></span><?php endif; ?>
        <?php if (! empty($settings['business_num'])): ?><span><?= esc(lang('Site.businessNum')) ?> <?= esc($settings['business_num']) ?></span><?php endif; ?>
        <span><?= esc(lang('Site.noelFooterNote')) ?></span>
    </div>
    <?= widget_slot('footer') ?>
</footer>
