<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>

<div class="post-progress" role="progressbar" aria-label="<?= esc(lang('Board.readProgress'), 'attr') ?>" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"><span class="post-progress__bar"></span></div>

<?php
$userId  = session()->get('user_id');
$role    = session()->get('user_role') ?? 'guest';
$canEdit = $role === 'admin' || ($userId && $post['user_id'] == $userId);
$postBase = '/board/' . esc($board['slug']) . '/' . $post['id'];
$preview  = $preview ?? false; // 미리보기 공유 링크: 읽기 전용
ob_start();
?>
<a href="/board/<?= esc($board['slug']) ?><?= esc($listQs, 'attr') ?>" class="btn btn-sm btn-outline-secondary" title="<?= esc(lang('Board.backToList', [$board['name']]), 'attr') ?>"><?= esc(lang('Board.list')) ?></a>
<?php if (! $preview): ?>
<a href="<?= '/board/' . esc($board['slug']) ?>/write" class="btn btn-sm btn-outline-secondary"><?= esc(lang('Board.writePost')) ?></a>
<?php if ($canEdit): ?>
    <a href="<?= $postBase ?>/edit<?= esc($listQs, 'attr') ?>" class="btn btn-sm btn-outline-secondary"><?= esc(lang('Board.edit')) ?></a>
    <form method="post" action="<?= $postBase ?>/delete<?= esc($listQs, 'attr') ?>"
          onsubmit="return confirm('<?= esc(lang('Board.confirmDeletePost'), 'js') ?>')">
        <?= csrf_field() ?>
        <button class="btn btn-sm btn-outline-danger"><?= esc(lang('Board.delete')) ?></button>
    </form>
<?php elseif (! $userId && $post['author_password']): ?>
    <!-- 비회원 수정/삭제: 비밀번호 입력 모달 -->
    <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#guestModal" data-action="edit"><?= esc(lang('Board.edit')) ?></button>
    <button class="btn btn-sm btn-outline-danger"    data-bs-toggle="modal" data-bs-target="#guestModal" data-action="delete"><?= esc(lang('Board.delete')) ?></button>
<?php endif; ?>
<span class="ix-actions__spacer"></span>
<button type="button" class="btn btn-sm btn-outline-secondary" data-noel-copy="<?= esc($shortUrl, 'attr') ?>" data-done="<?= esc(lang('Board.copied'), 'attr') ?>"><?= esc(lang('Site.noelCopy')) ?></button>
<button type="button" class="btn btn-sm btn-outline-secondary" data-noel-share="<?= esc($canonicalUrl, 'attr') ?>" data-title="<?= esc($post['title'], 'attr') ?>" data-done="<?= esc(lang('Board.copied'), 'attr') ?>"><?= esc(lang('Site.noelShare')) ?></button>
<?php endif; ?>
<?php $postActions = ob_get_clean(); ?>

<?= $this->section('top') ?>
    <!-- 1) 제목 블록: 시리즈 키커 + 제목 + 요약 + 메타 -->
    <header class="ix-article-head">
        <?php foreach ($seriesNavs as $seriesNav): ?>
        <a class="ix-series-kicker" href="/series/<?= esc($seriesNav['series']['slug'], 'attr') ?>"><?= esc(lang('Board.series')) ?> · <?= esc($seriesNav['series']['title']) ?></a>
        <?php endforeach; ?>
        <h1 class="ix-title"><?= esc($post['title']) ?></h1>
        <?php if (! empty($post['meta_desc'])): ?><p class="ix-head__summary"><?= esc($post['meta_desc']) ?></p><?php endif; ?>
        <p class="ix-dots">
            <b><?= esc($post['user_nickname'] ?? mask_name($post['author_name'])) ?></b>
            <time datetime="<?= esc(substr((string) $post['created_at'], 0, 10), 'attr') ?>"><?= esc(str_replace('-', '.', substr((string) $post['created_at'], 0, 16))) ?></time>
            <?php if (! empty($post['category_name'])): ?><span><?= esc($post['category_name']) ?></span><?php endif; ?>
            <span><?= esc(lang('Board.views')) ?> <?= number_format($post['views']) ?></span>
            <?php if (! $preview): ?><a href="#comments"><?= esc(lang('Board.comments')) ?> <?= count($comments) ?></a><?php endif; ?>
        </p>
    </header>

    <div class="ix-actions"><?= $postActions ?></div>

<?= $this->endSection() ?>

<article class="post">
    <!-- 3) 본문 -->
    <div class="post-body">
        <!-- 본문 상단 광고 -->
        <?= view('components/ad_slot', ['ads' => $postTopAds]) ?>

        <div class="post-content board-post-content">
            <?= post_content_html($post['content']) ?>
        </div>

        <?php if (! empty($post['signature'])): ?>
        <div class="post-signature post-content board-post-content mt-4 pt-3 border-top">
            <?= post_content_html($post['signature']) ?>
        </div>
        <?php endif; ?>

        <?php $images = array_filter($files, fn($f) => $f['is_image']); ?>
        <?php $attachments = array_filter($files, fn($f) => !$f['is_image']); ?>
        <?php if ($images || $attachments): ?>
        <div class="post-files" aria-label="<?= esc(lang('Board.attachments'), 'attr') ?>">
            <!-- 이미지 첨부 -->
            <?php if ($images): ?>
            <div class="row g-2">
                <?php foreach ($images as $img): ?>
                <div class="col-auto">
                    <a href="/<?= esc($img['file_path']) ?>" target="_blank" rel="noopener">
                        <img loading="lazy" src="<?= esc(thumb_url($img['file_path'])) ?>" alt="<?= esc($img['original_name']) ?>"
                             class="img-thumbnail" style="max-height:200px;">
                        <span class="visually-hidden"><?= esc(lang('Board.viewOriginal')) ?></span>
                    </a>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <!-- 파일 첨부 -->
            <?php if ($attachments): ?>
            <div class="ix-attach">
                <span><?= esc(lang('Site.noelAttach')) ?></span>
                <?php foreach ($attachments as $file): ?>
                <a href="/board/file/<?= $file['id'] ?>/download"><?= esc($file['original_name']) ?> (<?= round($file['file_size'] / 1024) ?>KB · ↓<?= $file['download_count'] ?>)</a>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>


        <?php $postTags = \App\Models\PostModel::splitTags($post['tags'] ?? null); ?>
        <?php if ($postTags !== []): ?>
        <div class="ix-tags ix-post-tags">
            <span class="visually-hidden"><?= esc(lang('Board.tag')) ?></span>
            <?php foreach ($postTags as $tag): ?><a href="/board/<?= esc($board['slug']) ?>?type=tag&amp;keyword=<?= urlencode($tag) ?>" ><?= esc($tag) ?></a> <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>

    <!-- 공감(좋아요) -->
    <?php if (! $preview): ?>
    <form id="post-like" method="post" action="<?= $postBase ?>/like<?= esc($listQs, 'attr') ?>" class="ix-like">
        <?= csrf_field() ?>
        <button type="submit" aria-pressed="<?= $liked ? 'true' : 'false' ?>"><span aria-hidden="true">♥</span> <?= esc(lang('Board.likes')) ?> <span><?= number_format($likeCount) ?></span></button>
    </form>
    <?= widget_slot('post_actions', ['post_id' => (int) $post['id']]) ?>
    <?php endif; ?>

    <!-- 본문 하단 광고 -->
    <?= view('components/ad_slot', ['ads' => $postBotAds]) ?>

    <div class="ix-actions ix-actions--bottom"><?= $postActions ?></div>
</article>

<?php
// 이전/다음 글의 날짜와 관련 글 카드의 분류·날짜.
$extraIds = array_column(array_merge($relatedPosts ?? [], array_filter([$prevPost, $nextPost])), 'id');
$extra    = [];

if ($extraIds !== []) {
    foreach ((new \App\Models\PostModel())
        ->select('posts.id, posts.created_at, board_categories.name AS category_name, boards.name AS board_name')
        ->join('boards', 'boards.id = posts.board_id', 'inner')
        ->join('board_categories', 'board_categories.id = posts.category_id', 'left')
        ->whereIn('posts.id', $extraIds)
        ->findAll() as $row) {
        $extra[(int) $row['id']] = $row;
    }
}
?>

<?php if ($prevPost || $nextPost): ?>
<nav class="ix-prevnext" aria-label="<?= esc(lang('Board.prevNextPost'), 'attr') ?>">
    <?php foreach ([['nextPost', $nextPost], ['prevPost', $prevPost]] as [$key, $item]): ?>
    <?php if ($item): ?>
    <a href="/board/<?= esc($board['slug']) ?>/<?= $item['id'] ?><?= esc($listQs, 'attr') ?>">
        <span class="ix-prevnext__dir"><?= esc(lang('Board.' . $key)) ?></span>
        <span class="ix-prevnext__title"><?= esc($item['title']) ?></span>
        <span class="ix-prevnext__when"><?= esc(str_replace('-', '.', substr((string) ($extra[(int) $item['id']]['created_at'] ?? ''), 5, 5))) ?></span>
    </a>
    <?php endif; ?>
    <?php endforeach; ?>
</nav>
<?php endif; ?>

<?php if (! empty($relatedPosts)): ?>
<section aria-labelledby="related-posts-title">
    <div class="ix-section-head"><h2 id="related-posts-title"><?= esc(lang('Site.noelRelated')) ?></h2><span class="ix-en" aria-hidden="true">RELATED</span></div>
    <div class="ix-related">
        <?php foreach (array_slice($relatedPosts, 0, 3) as $related): ?>
        <?php $meta = $extra[(int) $related['id']] ?? []; ?>
        <article>
            <span class="ix-cat"><?= esc($meta['category_name'] ?? $meta['board_name'] ?? '') ?></span>
            <h3><a href="/board/<?= esc($related['board_slug'], 'attr') ?>/<?= (int) $related['id'] ?>"><?= esc($related['title']) ?></a></h3>
            <p class="ix-meta"><?= esc(str_replace('-', '.', substr((string) ($meta['created_at'] ?? ''), 0, 10))) ?></p>
        </article>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>

<?php if (! $preview): ?>
<section id="comments" aria-labelledby="comments-title">
    <div class="ix-section-head"><h2 id="comments-title"><?= esc(lang('Board.comments')) ?> <?= count($comments) ?></h2><span class="ix-en" aria-hidden="true">COMMENTS</span></div>
    <?php if ($comments === []): ?>
    <p class="ix-meta ix-comment"><?= esc(lang('Board.noComments')) ?></p>
    <?php endif; ?>
    <?php foreach ($comments as $c): ?>
    <div class="ix-comment comment-box">
        <div class="ix-comment__who">
            <b><?= esc($c['user_nickname'] ?? mask_name($c['author_name'])) ?></b>
            <span><?= esc(str_replace('-', '.', substr((string) $c['created_at'], 0, 16))) ?></span>
            <?php if ($role === 'admin' || ($userId && $c['user_id'] == $userId)): ?>
            <form method="post" action="/board/<?= esc($board['slug']) ?>/<?= $post['id'] ?>/comment/<?= $c['id'] ?>/delete<?= esc($listQs, 'attr') ?>"
                  onsubmit="return confirm('<?= esc(lang('Board.confirmDeleteComment'), 'js') ?>')">
                <?= csrf_field() ?>
                <button class="btn btn-link btn-sm text-danger p-0"><?= esc(lang('Board.delete')) ?><span class="visually-hidden"> — <?= esc(lang('Board.commentBy', [$c['user_nickname'] ?? mask_name($c['author_name'])])) ?></span></button>
            </form>
            <?php endif; ?>
        </div>
        <p><?= comment_html($c['content']) ?></p>
    </div>
    <?php endforeach; ?>

    <form class="ix-comment-form" method="post" action="/board/<?= esc($board['slug']) ?>/<?= $post['id'] ?>/comment<?= esc($listQs, 'attr') ?>">
        <?= csrf_field() ?>
        <h3><?= esc(lang('Site.noelCommentTitle')) ?><?php if (! session()->get('user_id')): ?> <small><?= esc(lang('Site.noelCommentGuest')) ?></small><?php endif; ?></h3>
        <?php if (! session()->get('user_id')): ?>
        <div class="ix-comment-form__row">
            <div class="ix-field"><label for="comment-author-name"><?= esc(lang('Board.name')) ?></label>
                <input type="text" name="author_name" id="comment-author-name" placeholder="<?= esc(lang('Board.name'), 'attr') ?>" required autocomplete="name"></div>
            <div class="ix-field"><label for="comment-author-password"><?= esc(lang('Board.password')) ?></label>
                <input type="password" name="author_password" id="comment-author-password" placeholder="<?= esc(lang('Board.password'), 'attr') ?>" required autocomplete="new-password"></div>
            <div class="ix-field"><label for="comment-captcha-answer"><?= esc(lang('Site.noelCaptcha')) ?> · <?= esc($guestCommentCaptcha['question']) ?></label>
                <input type="text" inputmode="numeric" name="captcha_answer" id="comment-captcha-answer" placeholder="<?= esc(lang('Board.captchaAnswerPlaceholder'), 'attr') ?>" required autocomplete="off"></div>
            <div class="visually-hidden" aria-hidden="true">
                <label for="comment-website"><?= esc(lang('Board.website')) ?></label>
                <input type="text" name="website" id="comment-website" tabindex="-1" autocomplete="off">
            </div>
        </div>
        <?php endif; ?>
        <div class="ix-field"><label for="comment-content"><?= esc(lang('Board.commentContent')) ?></label>
            <textarea name="content" id="comment-content" rows="4" placeholder="<?= esc(lang('Board.commentPlaceholder'), 'attr') ?>" required></textarea></div>
        <div class="ix-comment-form__submit"><button><?= esc(lang('Board.commentSubmit')) ?></button></div>
    </form>
</section>

<!-- 비회원 수정/삭제 모달 -->
<div class="modal fade" id="guestModal" tabindex="-1" aria-labelledby="guestModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-sm">
        <div class="modal-content">
            <form method="post" id="guestForm">
                <?= csrf_field() ?>
                <div class="modal-header">
                    <h2 class="modal-title h6 mb-0" id="guestModalLabel"><?= esc(lang('Board.confirmPassword')) ?></h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= esc(lang('Board.close'), 'attr') ?>"></button>
                </div>
                <div class="modal-body">
                    <label class="form-label" for="guest-password"><?= esc(lang('Board.postPassword')) ?></label>
                    <input type="password" name="author_password" id="guest-password" class="form-control" required autocomplete="current-password">
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn btn-primary btn-sm"><?= esc(lang('Board.confirm')) ?></button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<div class="post-scroll-buttons">
    <button type="button" class="post-scroll-buttons__btn post-scroll-buttons__btn--top" aria-label="<?= esc(lang('Board.scrollToTop'), 'attr') ?>" title="<?= esc(lang('Board.scrollToTop')) ?>">
        <i class="bi bi-arrow-up" aria-hidden="true"></i>
    </button>
    <button type="button" class="post-scroll-buttons__btn post-scroll-buttons__btn--bottom" aria-label="<?= esc(lang('Board.scrollToBottom'), 'attr') ?>" title="<?= esc(lang('Board.scrollToBottom')) ?>">
        <i class="bi bi-arrow-down" aria-hidden="true"></i>
    </button>
</div>

<?= $this->endSection() ?>
<?= $this->section('scripts') ?>
<script src="<?= asset_url('js/post-toc.js') ?>" defer></script>
<script src="<?= asset_url('js/code-highlight.js') ?>" defer></script>
<script src="<?= asset_url('js/post-share.js') ?>" defer></script>
<script src="<?= asset_url('js/post-scroll-buttons.js') ?>" defer></script>
<script src="<?= asset_url('js/post-image-viewer.js') ?>" data-close-label="<?= esc(lang('Board.close'), 'attr') ?>" defer></script>
<?php if (! $preview): ?>
<script>
const guestModal = document.getElementById('guestModal');
guestModal.addEventListener('show.bs.modal', function(e) {
    const action = e.relatedTarget.dataset.action;
    const base = '/board/<?= esc($board['slug']) ?>/<?= $post['id'] ?>';
    document.getElementById('guestForm').action = action === 'edit' ? base + '/verify' : base + '/delete';
});
</script>
<?php endif; ?>
<?= $this->endSection() ?>

<?= $this->section('cats') ?>
<?= view('themes/ilgan-noel/components/category_nav', ['board' => $board, 'categories' => $categories ?? (new \App\Models\BoardCategoryModel())->getByBoard((int) $board['id']), 'activeCategory' => $currentCategory ?? (empty($post['category_id']) ? null : (int) $post['category_id'])]) ?>
<?= $this->endSection() ?>

<?= $this->section('sidebar') ?>
<?= view('themes/ilgan-noel/components/sidebar', ['parts' => ['ad', 'series', 'popular']]) ?>
<?= $this->endSection() ?>
