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
?>

<section class="nc-listhead" id="nc-search">
    <span class="nc-cat"><?= esc(lang('Site.seogaBoardKind')) ?></span>
    <h1><?= esc($board['name']) ?></h1>
    <?php if ($board['description']): ?><p><?= esc($board['description']) ?></p><?php endif; ?>
    <form class="nc-listsearch" method="get" role="search">
        <?php if ($currentCategory): ?><input type="hidden" name="category" value="<?= $currentCategory ?>"><?php endif; ?>
        <label class="visually-hidden" for="search-type"><?= esc(lang('Board.searchScope')) ?></label>
        <select name="type" id="search-type">
            <option value="title"   <?= $searchType === 'title'   ? 'selected' : '' ?>><?= esc(lang('Board.title')) ?></option>
            <option value="content" <?= $searchType === 'content' ? 'selected' : '' ?>><?= esc(lang('Board.content')) ?></option>
            <option value="all"     <?= $searchType === 'all' || $searchType === null || $searchType === '' ? 'selected' : '' ?>><?= esc(lang('Board.titleContent')) ?></option>
            <option value="tag"     <?= $searchType === 'tag'     ? 'selected' : '' ?>><?= esc(lang('Board.tag')) ?></option>
        </select>
        <label class="visually-hidden" for="search-keyword"><?= esc(lang('Board.keyword')) ?></label>
        <input type="search" name="keyword" id="search-keyword" value="<?= esc($keyword ?? '') ?>" placeholder="<?= esc(lang('Board.keyword'), 'attr') ?>">
        <?php if ($keyword): ?><a class="nc-listsearch__reset" href="<?= esc($boardUrl, 'attr') ?>"><?= esc(lang('Board.reset')) ?></a><?php endif; ?>
        <button type="submit"><?= esc(lang('Board.search')) ?></button>
    </form>
</section>

<?php if ($rows === []): ?>
<div class="nc-listempty">
    <p class="nc-listempty__title"><?= esc(lang('Site.nocturneEmptyTitle')) ?></p>
    <p><?= esc(lang('Site.seogaEmptyBody')) ?></p>
    <a class="nc-pill" href="<?= esc($boardUrl, 'attr') ?>"><?= esc(lang('Site.seogaShowAll')) ?></a>
</div>
<?php elseif ($listSkin === 'gallery'): ?>
<!-- 갤러리형 -->
<div class="board-list-gallery row row-cols-2 row-cols-md-3 row-cols-lg-4 g-3">
    <?php foreach (array_merge($notices, $posts) as $post): ?>
    <?php $thumb = \App\Models\PostModel::extractThumbnail($post['content'] ?? null); ?>
    <div class="col">
        <a href="/board/<?= esc($board['slug']) ?>/<?= $post['id'] ?><?= esc($listQs, 'attr') ?>" class="text-decoration-none text-dark">
            <div class="ratio ratio-1x1 bg-light rounded mb-2 overflow-hidden">
                <?php if ($thumb): ?>
                <img src="<?= esc(content_thumb_url($thumb), 'attr') ?>" alt="" style="object-fit:cover">
                <?php else: ?>
                <div class="d-flex align-items-center justify-content-center text-muted"><i class="bi bi-image" style="font-size:2rem" aria-hidden="true"></i></div>
                <?php endif; ?>
            </div>
            <div class="small text-truncate"><?php if ($post['is_notice']): ?><span class="badge text-bg-warning"><?= esc(lang('Board.notice')) ?></span> <?php endif; ?><?= esc($post['title']) ?></div>
            <div class="text-muted small"><i class="bi bi-heart" aria-hidden="true"></i> <span class="visually-hidden"><?= esc(lang('Board.likes')) ?></span> <?= number_format((int) $post['like_count']) ?> · <i class="bi bi-chat" aria-hidden="true"></i> <span class="visually-hidden"><?= esc(lang('Board.comments')) ?></span> <?= number_format((int) $post['comment_count']) ?></div>
        </a>
    </div>
    <?php endforeach; ?>
    <?php if (empty($notices) && empty($posts)): ?>
    <p class="text-muted text-center py-5 mb-0"><?= esc(lang('Board.noPosts')) ?></p>
    <?php endif; ?>
</div>
<?php else: ?>
<ol class="nc-rows">
    <?php foreach ($rows as $post): ?>
    <?php
    // 비밀글은 본문에서 뽑는 요약·썸네일을 보이지 않는다.
    $secret = (bool) $post['is_secret'];
    $thumb  = $secret ? null : \App\Models\PostModel::extractThumbnail($post['content'] ?? null);
    $series = $seriesTitles[(int) $post['id']] ?? '';
    $tag    = (string) ($post['category_name'] ?? '');
    ?>
    <li class="nc-row<?= $post['is_notice'] ? ' is-notice' : '' ?>">
        <time class="nc-row__date" datetime="<?= esc(substr((string) $post['created_at'], 0, 10), 'attr') ?>"><?= esc(str_replace('-', '.', substr((string) $post['created_at'], 0, 10))) ?></time>
        <div class="nc-row__main">
            <div class="nc-row__text">
                <h3><a href="<?= esc($boardUrl, 'attr') ?>/<?= $post['id'] ?><?= esc($listQs, 'attr') ?>"><?php if ($post['is_notice']): ?><span class="nc-chip"><?= esc(lang('Board.notice')) ?></span> <?php endif; ?><?php if ($secret): ?><i class="bi bi-lock" aria-hidden="true"></i><span class="visually-hidden"><?= esc(lang('Board.secret')) ?></span> <?php endif; ?><?= esc($post['title']) ?></a></h3>
                <?php if (! $secret): ?><p><?= esc(post_excerpt($post['content'], 160)) ?></p><?php endif; ?>
                <?php if ($series !== ''): ?><p class="nc-row__series"><?= esc(lang('Site.seogaSeriesKicker')) ?> · <?= esc($series) ?></p><?php endif; ?>
            </div>
            <?php if ($thumb): ?><span class="nc-rows__thumb"><img src="<?= esc(content_thumb_url($thumb), 'attr') ?>" alt="" loading="lazy"></span><?php endif; ?>
        </div>
        <?php if ($tag !== ''): ?><span class="nc-row__tag"><?= esc($tag) ?></span><?php else: ?><span></span><?php endif; ?>
    </li>
    <?php endforeach; ?>
</ol>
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
<nav class="nc-pagination" aria-label="<?= esc(lang('Board.pageList'), 'attr') ?>">
    <?php if ($startPage > 1): ?><a class="nc-pagination__block" href="?page=<?= $startPage - 1 ?><?= esc($extraQs, 'attr') ?>" aria-label="<?= esc(lang('Board.prevBlock'), 'attr') ?>">«</a><?php endif; ?>
    <?php if ($currentPage > 1): ?><a class="nc-pagination__block" href="?page=<?= $currentPage - 1 ?><?= esc($extraQs, 'attr') ?>" rel="prev">‹ <?= esc(lang('Board.prevPage')) ?></a><?php endif; ?>
    <?php for ($p = $startPage; $p <= $endPage; $p++): ?>
    <a href="?page=<?= $p ?><?= esc($extraQs, 'attr') ?>"<?= $p === $currentPage ? ' aria-current="page"' : '' ?>><span class="visually-hidden"><?= esc(lang('Board.page')) ?> </span><?= $p ?></a>
    <?php endfor; ?>
    <?php if ($currentPage < $totalPages): ?><a class="nc-pagination__block" href="?page=<?= $currentPage + 1 ?><?= esc($extraQs, 'attr') ?>" rel="next"><?= esc(lang('Board.nextPage')) ?> ›</a><?php endif; ?>
    <?php if ($endPage < $totalPages): ?><a class="nc-pagination__block" href="?page=<?= $endPage + 1 ?><?= esc($extraQs, 'attr') ?>" aria-label="<?= esc(lang('Board.nextBlock'), 'attr') ?>">»</a><?php endif; ?>
</nav>
<?php endif; ?>

<?php if (session()->get('user_id')): ?>
<div class="nc-listfoot">
    <a class="nc-pill" href="<?= esc($boardUrl, 'attr') ?>/write<?= $currentCategory ? '?category=' . $currentCategory : '' ?>"><i class="bi bi-pencil" aria-hidden="true"></i> <?= esc(lang('Board.writePost')) ?></a>
</div>
<?php endif; ?>

<?= $this->endSection() ?>

<?= $this->section('cats') ?>
<?= view('themes/nocturne/components/category_nav', ['board' => $board, 'categories' => $categories, 'activeCategory' => $currentCategory]) ?>
<?= $this->endSection() ?>
