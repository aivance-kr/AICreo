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

<div class="container py-4">
<div class="ix-boardhead">
    <div class="ix-boardhead__name">
        <h1><?= esc($board['name']) ?></h1>
        <?php if ($board['description']): ?><p><?= esc($board['description']) ?></p><?php endif; ?>
    </div>
    <a href="/board/<?= esc($board['slug']) ?>/write<?= $currentCategory ? '?category=' . $currentCategory : '' ?>" class="btn btn-primary btn-sm">
        <i class="bi bi-pencil-square" aria-hidden="true"></i> <?= esc(lang('Board.writePost')) ?>
    </a>
</div>

<!-- 검색 -->
<form class="d-flex flex-wrap gap-2 mb-3" method="get" role="search">
    <?php if ($currentCategory): ?><input type="hidden" name="category" value="<?= $currentCategory ?>"><?php endif; ?>
    <label class="visually-hidden" for="search-type"><?= esc(lang('Board.searchScope')) ?></label>
    <select name="type" id="search-type" class="form-select form-select-sm" style="width:120px">
        <option value="title"   <?= $searchType === 'title'   ? 'selected' : '' ?>><?= esc(lang('Board.title')) ?></option>
        <option value="content" <?= $searchType === 'content' ? 'selected' : '' ?>><?= esc(lang('Board.content')) ?></option>
        <option value="all"     <?= $searchType === 'all'     ? 'selected' : '' ?>><?= esc(lang('Board.titleContent')) ?></option>
        <option value="tag"     <?= $searchType === 'tag'     ? 'selected' : '' ?>><?= esc(lang('Board.tag')) ?></option>
    </select>
    <label class="visually-hidden" for="search-keyword"><?= esc(lang('Board.keyword')) ?></label>
    <input type="text" name="keyword" id="search-keyword" class="form-control form-control-sm flex-grow-1 w-auto" value="<?= esc($keyword ?? '') ?>" placeholder="<?= esc(lang('Board.keyword'), 'attr') ?>">
    <button class="btn btn-outline-secondary btn-sm" type="submit">
        <i class="bi bi-search" aria-hidden="true"></i><span class="visually-hidden"><?= esc(lang('Board.search')) ?></span>
    </button>
    <?php if ($keyword): ?>
        <a href="/board/<?= esc($board['slug']) ?>" class="btn btn-outline-danger btn-sm"><?= esc(lang('Board.reset')) ?></a>
    <?php endif; ?>
</form>

<?php $listSkin = $board['list_skin'] ?? 'list'; ?>

<?php if ($listSkin !== 'gallery'): ?>
<!-- 지면형 기사 행 (표·블로그 스킨 공통) -->
<ul class="ix-rows">
    <?php foreach (array_merge($notices, $posts) as $post): ?>
    <?php
    // 비밀글은 본문에서 뽑는 요약·썸네일을 보이지 않는다.
    $secret = (bool) $post['is_secret'];
    $thumb  = $secret ? null : \App\Models\PostModel::extractThumbnail($post['content'] ?? null);
    ?>
    <li<?= $post['is_notice'] ? ' class="is-notice"' : '' ?>>
        <a href="/board/<?= esc($board['slug']) ?>/<?= $post['id'] ?><?= esc($listQs, 'attr') ?>">
            <span class="ix-rows__body">
                <?php if ($post['is_notice']): ?><span class="ix-pin"><?= esc(lang('Board.notice')) ?></span><?php endif; ?>
                <?php if (! empty($post['category_name'])): ?><span class="ix-kicker"><?= esc($post['category_name']) ?></span><?php endif; ?>
                <span class="ix-rows__title"><?= esc($post['title']) ?><?php if ($secret): ?> <i class="bi bi-lock-fill small" aria-hidden="true"></i><span class="visually-hidden"><?= esc(lang('Board.secret')) ?></span><?php endif; ?></span>
                <?php if (! $secret): ?><span class="ix-rows__excerpt"><?= esc(post_excerpt($post['content'], 100)) ?></span><?php endif; ?>
                <span class="ix-meta"><?= esc($post['user_nickname'] ?? mask_name($post['author_name'])) ?> · <?= esc(str_replace('-', '.', substr((string) $post['created_at'], 0, 10))) ?> · <?= esc(lang('Board.comments')) ?> <?= number_format((int) $post['comment_count']) ?> · <?= esc(lang('Board.views')) ?> <?= number_format($post['views']) ?></span>
            </span>
            <?php if ($thumb): ?><span class="ix-rows__thumb"><img src="<?= esc(content_thumb_url($thumb), 'attr') ?>" alt="" loading="lazy"></span><?php endif; ?>
        </a>
    </li>
    <?php endforeach; ?>
</ul>
<?php if (empty($notices) && empty($posts)): ?>
<p class="il-empty text-center"><?= esc(lang('Board.noPosts')) ?></p>
<?php endif; ?>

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

<?php endif; ?>

<!-- 페이지네이션 -->
<?php
$extraQs = ($keyword ? '&keyword=' . urlencode($keyword) . '&type=' . urlencode((string) $searchType) : '')
    . ($currentCategory ? '&category=' . $currentCategory : '');
?>
<?php if ($totalPages > 1): ?>
<nav class="d-flex justify-content-center mt-3" aria-label="<?= esc(lang('Board.pageList'), 'attr') ?>">
    <ul class="pagination pagination-sm">
        <?php
        // 현재 페이지가 속한 10개 단위 블록만 노출
        $blockSize = 10;
        $startPage = intdiv($currentPage - 1, $blockSize) * $blockSize + 1;
        $endPage   = min($startPage + $blockSize - 1, $totalPages);
        ?>
        <?php if ($startPage > 1): ?>
            <li class="page-item">
                <a class="page-link" href="?page=<?= $startPage - 1 ?><?= esc($extraQs, 'attr') ?>" aria-label="<?= esc(lang('Board.prevBlock'), 'attr') ?>">&laquo;</a>
            </li>
        <?php endif; ?>
        <?php for ($p = $startPage; $p <= $endPage; $p++): ?>
            <li class="page-item <?= $p === $currentPage ? 'active' : '' ?>">
                <a class="page-link" href="?page=<?= $p ?><?= esc($extraQs, 'attr') ?>"
                   <?= $p === $currentPage ? 'aria-current="page"' : '' ?>><span class="visually-hidden"><?= esc(lang('Board.page')) ?> </span><?= $p ?></a>
            </li>
        <?php endfor; ?>
        <?php if ($endPage < $totalPages): ?>
            <li class="page-item">
                <a class="page-link" href="?page=<?= $endPage + 1 ?><?= esc($extraQs, 'attr') ?>" aria-label="<?= esc(lang('Board.nextBlock'), 'attr') ?>">&raquo;</a>
            </li>
        <?php endif; ?>
    </ul>
</nav>
<?php endif; ?>

</div>

<?= $this->endSection() ?>

<?= $this->section('cats') ?>
<?= view('themes/ilgan-noel/components/category_nav', ['board' => $board, 'categories' => $categories, 'activeCategory' => $currentCategory]) ?>
<?= $this->endSection() ?>
