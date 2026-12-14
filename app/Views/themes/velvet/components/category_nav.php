<?php
/**
 * 메뉴바 안에 이어 붙이는 게시판 카테고리 — 목록·글 읽기 화면에서만 부른다.
 *
 * @var array<string, mixed> $board
 * @var list<array<string, mixed>> $categories
 * @var int|null $activeCategory
 */
if (empty($categories)) {
    return;
}
$boardUrl = '/board/' . $board['slug'];
?>
<span class="vl-cats" role="group" aria-label="<?= esc(lang('Board.categoryLabel'), 'attr') ?>">
    <span class="vl-cats__label" aria-hidden="true"><?= esc(lang('Site.velvetCategory')) ?></span>
    <a href="<?= esc($boardUrl, 'attr') ?>"<?= $activeCategory === null ? ' class="active" aria-current="true"' : '' ?>><?= esc(lang('Board.all')) ?></a>
    <?php foreach ($categories as $cat): ?>
    <a href="<?= esc($boardUrl . '?category=' . $cat['id'], 'attr') ?>"<?= $activeCategory === (int) $cat['id'] ? ' class="active" aria-current="true"' : '' ?>><?= esc($cat['name']) ?></a>
    <?php endforeach; ?>
</span>
