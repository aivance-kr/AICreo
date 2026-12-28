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
<?php $paw = '<svg class="cc-paw-ico" aria-hidden="true" focusable="false"><use href="#cc-paw" fill="currentColor"/></svg>'; ?>
<span class="cc-cat-group" role="group" aria-label="<?= esc(lang('Board.categoryLabel'), 'attr') ?>">
    <span class="cc-sep" aria-hidden="true"></span>
    <a class="cc-cat-item<?= $activeCategory === null ? ' active' : '' ?>" href="<?= esc($boardUrl, 'attr') ?>"<?= $activeCategory === null ? ' aria-current="true"' : '' ?>><?= $activeCategory === null ? $paw : '' ?><?= esc(lang('Board.all')) ?></a>
    <?php foreach ($categories as $cat): ?>
    <?php $on = $activeCategory === (int) $cat['id']; ?>
    <a class="cc-cat-item<?= $on ? ' active' : '' ?>" href="<?= esc($boardUrl . '?category=' . $cat['id'], 'attr') ?>"<?= $on ? ' aria-current="true"' : '' ?>><?= $on ? $paw : '' ?><?= esc($cat['name']) ?></a>
    <?php endforeach; ?>
</span>
