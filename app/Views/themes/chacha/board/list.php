<?= $this->extend('layouts/main') ?>

<?= $this->section('head') ?>
<?php $baseUrl = base_url('board/' . $board['slug']); ?>
<?php if ($currentPage > 1): ?>
<link rel="prev" href="<?= esc($baseUrl . ($currentPage - 1 > 1 ? '?page=' . ($currentPage - 1) : ''), 'attr') ?>">
<?php endif; ?>
<?php if ($currentPage < $totalPages): ?>
<link rel="next" href="<?= esc($baseUrl . '?page=' . ($currentPage + 1), 'attr') ?>">
<?php endif; ?>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php
$listSkin     = $board['list_skin'] ?? 'list';
$rows         = array_merge($notices, $posts);
$seriesTitles = (new \App\Models\SeriesModel())->titlesForPosts(array_map(static fn (array $p): int => (int) $p['id'], $rows));
$boardUrl     = '/board/' . $board['slug'];
// 시안 날짜 표기: 2026년 12월 28일 (DB 연결이 KST 로 돌려줌)
$longDate     = static fn (string $at): string => date('Y년 n월 j일', (int) strtotime($at));
?>

<div class="cc-board-head" id="cc-search">
    <div>
        <h1 class="cc-board-title"><?= esc($board['name']) ?></h1>
        <?php if ($board['description']): ?><p class="cc-board-desc"><?= esc($board['description']) ?></p><?php endif; ?>
    </div>
    <form class="cc-board-tools" method="get" role="search">
        <?php if ($currentCategory): ?><input type="hidden" name="category" value="<?= $currentCategory ?>"><?php endif; ?>
        <label class="visually-hidden" for="search-type"><?= esc(lang('Board.searchScope')) ?></label>
        <select name="type" id="search-type">
            <option value="all"     <?= $searchType === 'all' || $searchType === null || $searchType === '' ? 'selected' : '' ?>><?= esc(lang('Board.titleContent')) ?></option>
            <option value="title"   <?= $searchType === 'title'   ? 'selected' : '' ?>><?= esc(lang('Board.title')) ?></option>
            <option value="content" <?= $searchType === 'content' ? 'selected' : '' ?>><?= esc(lang('Board.content')) ?></option>
            <option value="tag"     <?= $searchType === 'tag'     ? 'selected' : '' ?>><?= esc(lang('Board.tag')) ?></option>
        </select>
        <label class="visually-hidden" for="search-keyword"><?= esc(lang('Board.keyword')) ?></label>
        <input type="search" name="keyword" id="search-keyword" value="<?= esc($keyword ?? '') ?>" placeholder="<?= esc(lang('Site.chachaBoardSearch'), 'attr') ?>">
        <?php if ($keyword): ?><a class="cc-board-reset" href="<?= esc($boardUrl, 'attr') ?>"><?= esc(lang('Board.reset')) ?></a><?php endif; ?>
        <button class="cc-btn" type="submit"><?= esc(lang('Board.search')) ?></button>
        <?php if (session()->get('user_id')): ?><a class="cc-btn cc-btn--primary" href="<?= esc($boardUrl, 'attr') ?>/write<?= $currentCategory ? '?category=' . $currentCategory : '' ?>"><?= esc(lang('Board.writePost')) ?></a><?php endif; ?>
    </form>
</div>

<?php if ($rows === []): ?>
<div class="cc-listempty">
    <p class="cc-listempty__title"><?= esc(lang('Site.chachaEmptyTitle')) ?></p>
    <p><?= esc(lang('Site.chachaEmptyBody')) ?></p>
    <a class="cc-btn" href="<?= esc($boardUrl, 'attr') ?>"><?= esc(lang('Site.chachaShowAll')) ?></a>
</div>
<?php elseif ($listSkin === 'gallery'): ?>
<!-- 갤러리형 -->
<div class="board-list-gallery row row-cols-2 row-cols-md-3 row-cols-lg-4 g-3">
    <?php foreach ($rows as $post): ?>
    <?php $thumb = $post['is_secret'] ? null : \App\Models\PostModel::extractThumbnail($post['content'] ?? null); ?>
    <div class="col">
        <a href="<?= esc($boardUrl, 'attr') ?>/<?= $post['id'] ?><?= esc($listQs, 'attr') ?>" class="cc-gallery-item">
            <span class="cc-thumb cc-thumb--gallery"><?php if ($thumb): ?><img src="<?= esc(content_thumb_url($thumb), 'attr') ?>" alt="" loading="lazy"><?php else: ?><i class="bi bi-image" aria-hidden="true"></i><?php endif; ?></span>
            <span class="cc-gallery-item__t"><?php if ($post['is_notice']): ?><span class="cc-notice-tag"><?= esc(lang('Board.notice')) ?></span> <?php endif; ?><?= esc($post['title']) ?></span>
            <span class="cc-meta"><?= esc(lang('Board.likes')) ?> <?= number_format((int) $post['like_count']) ?> · <?= esc(lang('Board.comments')) ?> <?= number_format((int) $post['comment_count']) ?></span>
        </a>
    </div>
    <?php endforeach; ?>
</div>
<?php else: ?>
<?php foreach ($notices as $post): ?>
<div class="cc-notice-row">
    <svg class="cc-paw-ico" aria-hidden="true" focusable="false"><use href="#cc-paw"/></svg>
    <span class="cc-notice-tag"><?= esc(lang('Board.notice')) ?></span>
    <a href="<?= esc($boardUrl, 'attr') ?>/<?= $post['id'] ?><?= esc($listQs, 'attr') ?>"><?php if ($post['is_secret']): ?><i class="bi bi-lock" aria-hidden="true"></i><span class="visually-hidden"><?= esc(lang('Board.secret')) ?></span> <?php endif; ?><?= esc($post['title']) ?></a>
    <time class="cc-meta" datetime="<?= esc($post['created_at'], 'attr') ?>"><?= esc($longDate((string) $post['created_at'])) ?></time>
</div>
<?php endforeach; ?>
<div class="cc-post-rows">
    <?php foreach ($posts as $post): ?>
    <?php
    // 비밀글은 본문에서 뽑는 요약·썸네일을 보이지 않는다.
    $secret = (bool) $post['is_secret'];
    $thumb  = $secret ? null : \App\Models\PostModel::extractThumbnail($post['content'] ?? null);
    $series = $seriesTitles[(int) $post['id']] ?? '';
    $href   = $boardUrl . '/' . $post['id'] . $listQs;
    ?>
    <article class="cc-post-row<?= $thumb ? '' : ' cc-post-row--text' ?>">
        <?php if ($thumb): ?><a class="cc-thumb" href="<?= esc($href, 'attr') ?>" aria-hidden="true" tabindex="-1"><img src="<?= esc(content_thumb_url($thumb), 'attr') ?>" alt="" loading="lazy"></a><?php endif; ?>
        <div>
            <?php $kicker = trim((string) ($post['category_name'] ?? '') . ($series !== '' ? ' · ' . $series : ''), ' ·'); ?>
            <?php if ($kicker !== ''): ?><div class="cc-kicker"><?= esc($kicker) ?></div><?php endif; ?>
            <h3><a href="<?= esc($href, 'attr') ?>"><?php if ($secret): ?><i class="bi bi-lock" aria-hidden="true"></i><span class="visually-hidden"><?= esc(lang('Board.secret')) ?></span> <?php endif; ?><?= esc($post['title']) ?></a></h3>
            <?php if (! $secret): ?><p><?= esc(post_excerpt($post['content'], 120)) ?></p><?php endif; ?>
            <div class="cc-row-meta cc-meta">
                <time datetime="<?= esc($post['created_at'], 'attr') ?>"><?= esc($longDate((string) $post['created_at'])) ?></time>
                <span><?= esc(lang('Site.chachaLikes')) ?> <?= number_format((int) ($post['like_count'] ?? 0)) ?></span>
                <span><?= esc(lang('Board.views')) ?> <?= number_format((int) $post['views']) ?></span>
            </div>
        </div>
        <div class="cc-cmt-count"><div class="n"><?= number_format((int) ($post['comment_count'] ?? 0)) ?></div><div class="l"><?= esc(lang('Board.comments')) ?></div></div>
    </article>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php
$extraQs = ($keyword ? '&keyword=' . urlencode($keyword) . '&type=' . urlencode((string) $searchType) : '')
    . ($currentCategory ? '&category=' . $currentCategory : '');
?>
<?php if ($totalPages > 1): ?>
<?php
// 현재 페이지가 속한 10개 단위 블록만 노출
$blockSize = 10;
$startPage = intdiv($currentPage - 1, $blockSize) * $blockSize + 1;
$endPage   = min($startPage + $blockSize - 1, $totalPages);
?>
<nav class="cc-pagination" aria-label="<?= esc(lang('Board.pageList'), 'attr') ?>">
    <?php if ($startPage > 1): ?><a class="cc-pagination__block" href="?page=<?= $startPage - 1 ?><?= esc($extraQs, 'attr') ?>" aria-label="<?= esc(lang('Board.prevBlock'), 'attr') ?>">«</a><?php endif; ?>
    <?php if ($currentPage > 1): ?><a class="cc-pagination__block" href="?page=<?= $currentPage - 1 ?><?= esc($extraQs, 'attr') ?>" rel="prev" aria-label="<?= esc(lang('Board.prevPage'), 'attr') ?>">‹</a><?php endif; ?>
    <?php for ($p = $startPage; $p <= $endPage; $p++): ?>
    <a href="?page=<?= $p ?><?= esc($extraQs, 'attr') ?>"<?= $p === $currentPage ? ' aria-current="page"' : '' ?>><span class="visually-hidden"><?= esc(lang('Board.page')) ?> </span><?= $p ?></a>
    <?php endfor; ?>
    <?php if ($currentPage < $totalPages): ?><a class="cc-pagination__block" href="?page=<?= $currentPage + 1 ?><?= esc($extraQs, 'attr') ?>" rel="next" aria-label="<?= esc(lang('Board.nextPage'), 'attr') ?>">›</a><?php endif; ?>
    <?php if ($endPage < $totalPages): ?><a class="cc-pagination__block" href="?page=<?= $endPage + 1 ?><?= esc($extraQs, 'attr') ?>" aria-label="<?= esc(lang('Board.nextBlock'), 'attr') ?>">»</a><?php endif; ?>
</nav>
<?php endif; ?>

<?= $this->endSection() ?>

<?= $this->section('cats') ?>
<?= view('themes/chacha/components/category_nav', ['board' => $board, 'categories' => $categories, 'activeCategory' => $currentCategory]) ?>
<?= $this->endSection() ?>
