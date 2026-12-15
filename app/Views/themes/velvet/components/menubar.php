<?php
/**
 * 시안의 한 줄 메뉴바 — 홈 원형 버튼 · 메뉴(드롭다운) · (목록·글 읽기에서만) 카테고리 · 오른쪽 끝 검색.
 *
 * @var list<array<string, mixed>> $menus
 * @var string $catsHtml   뷰가 'cats' 구역에 채운 카테고리 (없으면 빈 문자열)
 * @var string $searchHref
 */
$currentPath = '/' . uri_string();
$isCurrent   = static fn (?string $url): bool => $url !== null && $url !== '' && $url === $currentPath;
$homePath    = (string) parse_url(locale_url(''), PHP_URL_PATH) ?: '/';
$onHome      = trim(uri_string(), '/') === '';
$external    = static fn (array $item): string => ($item['target'] ?? '') === '_blank' ? ' target="_blank" rel="noopener"' : '';
?>
<nav class="vl-menu" aria-label="<?= esc(lang('Site.mainMenu'), 'attr') ?>">
    <a class="vl-home-btn" href="<?= esc($homePath, 'attr') ?>" aria-label="<?= esc(lang('Site.home'), 'attr') ?>"<?= $onHome ? ' aria-current="page"' : '' ?>>
        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 3.2 21 11h-2.6v9.2h-4.9v-6h-3v6H5.6V11H3z"/></svg>
    </a>
    <?php foreach ($menus as $menu): ?>
        <?php
        if (($menu['url'] ?? '') === '/') {
            continue;
        }
        $children = $menu['children'] ?? [];
        $active   = $isCurrent($menu['url'] ?? null) || array_filter($children, static fn (array $c): bool => $isCurrent($c['url'] ?? null)) !== [];
        ?>
        <?php if ($children === []): ?>
    <a class="vl-menu-link<?= $active ? ' vl-active' : '' ?>" href="<?= esc($menu['url'], 'attr') ?>"<?= $external($menu) ?><?= $active ? ' aria-current="page"' : '' ?>><?= esc($menu['title']) ?></a>
        <?php else: ?>
    <div class="vl-dd">
        <button type="button" class="<?= $active ? 'vl-active' : '' ?>" aria-expanded="false" aria-haspopup="true"><?= esc($menu['title']) ?> <span class="vl-caret" aria-hidden="true">▾</span></button>
        <div class="vl-dd-panel">
            <?php if (! empty($menu['url']) && $menu['url'] !== '#'): ?><a href="<?= esc($menu['url'], 'attr') ?>"<?= $external($menu) ?>><?= esc($menu['title']) ?></a><?php endif; ?>
            <?php foreach ($children as $child): ?>
            <a href="<?= esc($child['url'], 'attr') ?>"<?= $external($child) ?><?= $isCurrent($child['url'] ?? null) ? ' aria-current="page"' : '' ?>><?= esc($child['title']) ?><?php if (($child['target'] ?? '') === '_blank'): ?><span class="visually-hidden"> <?= esc(lang("Site.newWindow")) ?></span><?php endif; ?></a>
            <?php endforeach; ?>
        </div>
    </div>
        <?php endif; ?>
    <?php endforeach; ?>
    <?= $catsHtml ?>
    <span class="vl-spacer"></span>
    <a class="vl-menu-search" href="<?= esc($searchHref, 'attr') ?>">
        <?= esc(lang('Site.velvetSearch')) ?>
        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="10.5" cy="10.5" r="6.5"/><line x1="15.5" y1="15.5" x2="21" y2="21"/></svg>
    </a>
</nav>
