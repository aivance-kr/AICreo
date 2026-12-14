<?php
/**
 * 서가 테마의 한 줄 메뉴바 — 실제 메뉴 트리 + (목록·글 읽기에서만) 게시판 카테고리 + 검색·글쓰기.
 *
 * @var list<array<string, mixed>> $menus
 * @var string $catsHtml   뷰가 'cats' 구역에 채운 카테고리 (없으면 빈 문자열)
 * @var bool   $loggedIn
 * @var string $searchHref
 */
$currentPath = '/' . uri_string();
$isCurrent   = static fn (?string $url): bool => $url !== null && $url !== '' && $url === $currentPath;
$homePath    = (string) parse_url(locale_url(''), PHP_URL_PATH) ?: '/';
$hasHome     = in_array('/', array_column($menus, 'url'), true);
$external    = static fn (array $item): string => ($item['target'] ?? '') === '_blank' ? ' target="_blank" rel="noopener"' : '';
?>
<nav class="vl-nav" aria-label="<?= esc(lang('Site.mainMenu'), 'attr') ?>">
    <div class="vl-nav__scroll">
        <div class="vl-nav__main">
            <?php if (! $hasHome): ?><a class="vl-nav__link<?= trim(uri_string(), '/') === '' ? ' active' : '' ?>" href="<?= esc($homePath, 'attr') ?>"><?= esc(lang('Site.home')) ?></a><?php endif; ?>
            <?php foreach ($menus as $menu): ?>
                <?php
                $children = $menu['children'] ?? [];
                $active   = $isCurrent($menu['url'] ?? null) || array_filter($children, static fn (array $c): bool => $isCurrent($c['url'] ?? null)) !== [];
                ?>
                <?php if ($children === []): ?>
                <a class="vl-nav__link<?= $active ? ' active' : '' ?>" href="<?= esc($menu['url'], 'attr') ?>"<?= $external($menu) ?><?= $active ? ' aria-current="page"' : '' ?>><?= esc($menu['title']) ?></a>
                <?php else: ?>
                <span class="vl-nav__item">
                    <a class="vl-nav__link vl-nav__parent<?= $active ? ' active' : '' ?>" href="<?= esc($menu['url'] ?: '#', 'attr') ?>" aria-haspopup="true" aria-expanded="false"><?= esc($menu['title']) ?></a>
                    <span class="vl-drop" role="group" aria-label="<?= esc($menu['title'], 'attr') ?>">
                        <?php foreach ($children as $child): ?>
                        <a href="<?= esc($child['url'], 'attr') ?>"<?= $external($child) ?><?= $isCurrent($child['url'] ?? null) ? ' aria-current="page"' : '' ?>><?= esc($child['title']) ?><?php if (($child['target'] ?? '') === '_blank'): ?><span class="visually-hidden"> <?= esc(lang('Site.newWindow')) ?></span><?php endif; ?></a>
                        <?php endforeach; ?>
                    </span>
                </span>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
        <?= $catsHtml ?>
    </div>
    <div class="vl-nav__aux">
        <a class="vl-nav__search" href="<?= esc($searchHref, 'attr') ?>"><span class="vl-nav__search-word"><?= esc(lang('Site.velvetSearch')) ?> </span><i class="bi bi-search" aria-hidden="true"></i></a>
        <?php if ($loggedIn): ?>
        <a class="vl-write" href="/write"><i class="bi bi-pencil" aria-hidden="true"></i> <?= esc(lang('Board.writePost')) ?></a>
        <?php endif; ?>
    </div>
</nav>
