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

<div class="vl-boardbar" id="vl-search">
    <div>
        <div class="vl-boardbar__title">
            <h1><?= esc($board['name']) ?></h1>
            <span><?= esc(lang('Site.velvetBoardKind')) ?></span>
        </div>
        <?php if ($board['description']): ?><p><?= esc($board['description']) ?></p><?php endif; ?>
    </div>
    <form class="vl-listsearch" method="get" role="search">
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
        <?php if ($keyword): ?><a class="vl-listsearch__reset" href="<?= esc($boardUrl, 'attr') ?>"><?= esc(lang('Board.reset')) ?></a><?php endif; ?>
        <button type="submit"><?= esc(lang('Board.search')) ?></button>
    </form>
</div>

<?php if ($rows === []): ?>
<div class="vl-listempty">
    <p class="vl-listempty__title"><?= esc(lang('Site.velvetEmptyTitle')) ?></p>
    <p><?= esc(lang('Site.velvetEmptyBody')) ?></p>
    <a class="vl-pill" href="<?= esc($boardUrl, 'attr') ?>"><?= esc(lang('Site.velvetShowAll')) ?></a>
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
<ol class="vl-rows">
    <?php foreach ($rows as $post): ?>
    <?php
    // 비밀글은 본문에서 뽑는 요약·썸네일을 보이지 않는다.
    $secret = (bool) $post['is_secret'];
    $thumb  = $secret ? null : \App\Models\PostModel::extractThumbnail($post['content'] ?? null);
    $series = $seriesTitles[(int) $post['id']] ?? '';
    ?>
    <li<?= $post['is_notice'] ? ' class="is-notice"' : '' ?>>
        <a href="<?= esc($boardUrl, 'attr') ?>/<?= $post['id'] ?><?= esc($listQs, 'attr') ?>">
            <span class="vl-rows__body">
                <span class="vl-rows__cat">
                    <?php if ($post['is_notice']): ?><span class="vl-chip"><?= esc(lang('Board.notice')) ?></span><span class="vl-rows__pin"><?= esc(lang('Site.velvetPinned')) ?></span><?php endif; ?>
                    <?php if (! empty($post['category_name'])): ?><?= esc($post['category_name']) ?><?php endif; ?>
                    <?php if ($series !== ''): ?><span class="vl-rows__series">· <?= esc($series) ?></span><?php endif; ?>
                </span>
                <span class="vl-rows__title"><?php if ($secret): ?><i class="bi bi-lock" aria-hidden="true"></i><span class="visually-hidden"><?= esc(lang('Board.secret')) ?></span> <?php endif; ?><?= esc($post['title']) ?></span>
                <?php if (! $secret): ?><span class="vl-rows__excerpt"><?= esc(post_excerpt($post['content'], 160)) ?></span><?php endif; ?>
                <span class="vl-meta">
                    <strong><?= esc($post['user_nickname'] ?? mask_name($post['author_name'])) ?></strong>
                    <span><?= esc(substr((string) $post['created_at'], 0, 10)) ?></span>
                    <span><?= esc(lang('Board.views')) ?> <?= number_format($post['views']) ?></span>
                    <span><?= esc(lang('Board.likes')) ?> <?= number_format((int) ($post['like_count'] ?? 0)) ?></span>
                    <span class="vl-meta__comments"><?= esc(lang('Board.comments')) ?> <?= number_format((int) ($post['comment_count'] ?? 0)) ?></span>
                </span>
            </span>
            <?php if ($thumb): ?><span class="vl-rows__thumb"><img src="<?= esc(content_thumb_url($thumb), 'attr') ?>" alt="" loading="lazy"></span><?php endif; ?>
        </a>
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
<nav class="vl-pagination" aria-label="<?= esc(lang('Board.pageList'), 'attr') ?>">
    <?php if ($startPage > 1): ?><a class="vl-pagination__block" href="?page=<?= $startPage - 1 ?><?= esc($extraQs, 'attr') ?>" aria-label="<?= esc(lang('Board.prevBlock'), 'attr') ?>">«</a><?php endif; ?>
    <?php if ($currentPage > 1): ?><a class="vl-pagination__block" href="?page=<?= $currentPage - 1 ?><?= esc($extraQs, 'attr') ?>" rel="prev">‹ <?= esc(lang('Board.prevPage')) ?></a><?php endif; ?>
    <?php for ($p = $startPage; $p <= $endPage; $p++): ?>
    <a href="?page=<?= $p ?><?= esc($extraQs, 'attr') ?>"<?= $p === $currentPage ? ' aria-current="page"' : '' ?>><span class="visually-hidden"><?= esc(lang('Board.page')) ?> </span><?= $p ?></a>
    <?php endfor; ?>
    <?php if ($currentPage < $totalPages): ?><a class="vl-pagination__block" href="?page=<?= $currentPage + 1 ?><?= esc($extraQs, 'attr') ?>" rel="next"><?= esc(lang('Board.nextPage')) ?> ›</a><?php endif; ?>
    <?php if ($endPage < $totalPages): ?><a class="vl-pagination__block" href="?page=<?= $endPage + 1 ?><?= esc($extraQs, 'attr') ?>" aria-label="<?= esc(lang('Board.nextBlock'), 'attr') ?>">»</a><?php endif; ?>
</nav>
<?php endif; ?>

<?php if (session()->get('user_id')): ?>
<div class="vl-listfoot">
    <a class="vl-pill" href="<?= esc($boardUrl, 'attr') ?>/write<?= $currentCategory ? '?category=' . $currentCategory : '' ?>"><i class="bi bi-pencil" aria-hidden="true"></i> <?= esc(lang('Board.writePost')) ?></a>
</div>
<?php endif; ?>

<?= $this->endSection() ?>

<?= $this->section('cats') ?>
<?= view('themes/velvet/components/category_nav', ['board' => $board, 'categories' => $categories, 'activeCategory' => $currentCategory]) ?>
<?= $this->endSection() ?>
