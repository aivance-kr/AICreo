<?php
/**
 * 차차의 낮잠 메뉴바 — 한 줄: 둥근 홈 버튼 · 실제 메뉴 트리(▾ 드롭다운) · (목록·글 읽기에서만) 카테고리 · 빈 공간 · 검색.
 * 관리자 링크는 메뉴바에 두지 않는다(계정 링크에만).
 *
 * @var list<array<string, mixed>> $menus
 * @var string $catsHtml   뷰가 'cats' 구역에 채운 카테고리 (홈은 빈 문자열)
 * @var string $homePath
 * @var bool   $isHome
 * @var string $searchHref
 */
$currentPath = '/' . uri_string();
$isCurrent   = static fn (?string $url): bool => $url !== null && $url !== '' && $url === $currentPath;
$external    = static fn (array $item): string => ($item['target'] ?? '') === '_blank' ? ' target="_blank" rel="noopener"' : '';
$skip        = static fn (array $item): bool => in_array($item['url'] ?? '', ['/', ''], true) && ($item['children'] ?? []) === []
    || str_starts_with((string) ($item['url'] ?? ''), '/admin');
?>
<nav class="cc-menubar" aria-label="<?= esc(lang('Site.mainMenu'), 'attr') ?>">
    <a class="cc-menu-item cc-menu-home" href="<?= esc($homePath, 'attr') ?>" aria-label="<?= esc(lang('Site.home'), 'attr') ?>"<?= $isHome ? ' aria-current="page"' : '' ?>>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M3 11.5 12 4l9 7.5"/><path d="M6 10v9h12v-9"/></svg>
    </a>
    <?php foreach ($menus as $menu): ?>
        <?php if ($skip($menu)) { continue; } ?>
        <?php
        $children = array_values(array_filter($menu['children'] ?? [], static fn (array $c): bool => ! str_starts_with((string) ($c['url'] ?? ''), '/admin')));
        $active   = $isCurrent($menu['url'] ?? null) || array_filter($children, static fn (array $c): bool => $isCurrent($c['url'] ?? null)) !== [];
        ?>
        <?php if ($children === []): ?>
        <a class="cc-menu-item<?= $active ? ' active' : '' ?>" href="<?= esc($menu['url'], 'attr') ?>"<?= $external($menu) ?><?= $active ? ' aria-current="page"' : '' ?>><?= esc($menu['title']) ?></a>
        <?php else: ?>
        <span class="cc-nav__item">
            <a class="cc-menu-item cc-nav__parent<?= $active ? ' active' : '' ?>" href="<?= esc($menu['url'] ?: '#', 'attr') ?>" aria-haspopup="true" aria-expanded="false"><?= esc($menu['title']) ?><span class="cc-caret" aria-hidden="true">▾</span></a>
            <span class="cc-drop" role="group" aria-label="<?= esc($menu['title'], 'attr') ?>">
                <?php foreach ($children as $child): ?>
                <a href="<?= esc($child['url'], 'attr') ?>"<?= $external($child) ?><?= $isCurrent($child['url'] ?? null) ? ' aria-current="page"' : '' ?>><?= esc($child['title']) ?><?php if (($child['target'] ?? '') === '_blank'): ?><span class="visually-hidden"> <?= esc(lang('Site.newWindow')) ?></span><?php endif; ?></a>
                <?php endforeach; ?>
            </span>
        </span>
        <?php endif; ?>
    <?php endforeach; ?>
    <?= $catsHtml ?>
    <span class="cc-menu-spacer"></span>
    <a class="cc-menu-item cc-menu-search" href="<?= esc($searchHref, 'attr') ?>"><?= esc(lang('Site.chachaSearch')) ?>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true" focusable="false"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.8-3.8"/></svg>
    </a>
</nav>
