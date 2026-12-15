<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>

<div class="post-progress" role="progressbar" aria-label="<?= esc(lang('Board.readProgress'), 'attr') ?>" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"><span class="post-progress__bar"></span></div>

<div class="vl-article">
<?php
$userId  = session()->get('user_id');
$role    = session()->get('user_role') ?? 'guest';
$canEdit = $role === 'admin' || ($userId && $post['user_id'] == $userId);
$postBase = '/board/' . esc($board['slug']) . '/' . $post['id'];
ob_start();
?>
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
<?php $postActions = ob_get_clean(); ?>
<?php $preview = $preview ?? false; // 미리보기 공유 링크: 읽기 전용 ?>
<?php if ($preview): $postActions = ''; endif; ?>
<?php $canWrite = ! $preview && $userId; ?>

<?php
$seriesModel   = new \App\Models\SeriesModel();
$relatedSeries = $seriesModel->titlesForPosts(array_map(static fn (array $p): int => (int) $p['id'], $relatedPosts ?? []));
// 서가 번호 — 시리즈 페이지·홈 서가와 같은 순서(최근 글 순)
$shelfNo = $seriesNavs === [] ? [] : array_flip(array_map('intval', array_column($seriesModel->listPublic(), 'id')));
$pUrl    = static fn (array $p): string => '/board/' . $p['board_slug'] . '/' . $p['id'];
?>

<?php
$boardUrl   = '/board/' . $board['slug'];
$authorName = (string) ($post['user_nickname'] ?? mask_name($post['author_name']));
$postTags   = \App\Models\PostModel::splitTags($post['tags'] ?? null);
// 상·하단 액션바는 같은 구성 — 공감 폼 id 는 하단 한 곳에만 둔다.
$actionBar = static function (bool $withId) use ($preview, $listQs, $boardUrl, $canWrite, $postActions, $shortUrl, $kakaoJsKey, $canonicalUrl, $post, $liked, $likeCount, $comments): string {
    ob_start();
    ?>
    <div class="vl-action-bar">
        <?php if (! $withId && ! $preview): ?>
        <span class="vl-like-row vl-like-row--top">
            <button type="submit" form="post-like" class="vl-like-btn" aria-pressed="<?= $liked ? 'true' : 'false' ?>">♥ <?= esc(lang('Board.likes')) ?> <span class="vl-like-count"><?= number_format($likeCount) ?></span></button>
            <a class="vl-to-comments" href="#comments"><?= esc(lang('Board.comments')) ?> <span class="vl-comment-count"><?= count($comments) ?></span></a>
        </span>
        <?php endif; ?>
        <a href="<?= esc($boardUrl . $listQs, 'attr') ?>" title="<?= esc(lang('Board.list'), 'attr') ?>"><?= esc(lang('Board.list')) ?></a>
        <?php if ($canWrite): ?><a href="<?= esc($boardUrl, 'attr') ?>/write"><?= esc(lang('Board.writePost')) ?></a><?php endif; ?>
        <?= $postActions ?>
        <span class="vl-grow"></span>
        <?php if (! $preview): ?>
        <span class="vl-share" role="group" aria-label="<?= esc(lang('Board.share'), 'attr') ?>">
            <button type="button" <?= $withId ? 'id="share-btn" ' : 'data-share-copy ' ?>data-url="<?= esc($shortUrl, 'attr') ?>"><span><?= esc(lang('Board.copyLink')) ?></span></button>
            <?php if ($kakaoJsKey !== ''): ?>
            <button type="button" data-kakao-share data-kakao-key="<?= esc($kakaoJsKey, 'attr') ?>" data-url="<?= esc($canonicalUrl, 'attr') ?>" data-title="<?= esc($post['title'], 'attr') ?>"><?= esc(lang('Board.shareKakao')) ?></button>
            <?php endif; ?>
            <a target="_blank" rel="noopener noreferrer" aria-label="<?= esc(lang('Board.shareXHidden'), 'attr') ?>" href="https://twitter.com/intent/tweet?url=<?= rawurlencode($canonicalUrl) ?>&amp;text=<?= rawurlencode($post['title']) ?>">X</a>
            <a target="_blank" rel="noopener noreferrer" aria-label="<?= esc(lang('Board.shareFacebookHidden'), 'attr') ?>" href="https://www.facebook.com/sharer/sharer.php?u=<?= rawurlencode($canonicalUrl) ?>">Facebook</a>
        </span>
        <?php endif; ?>
    </div>
    <?php
    return (string) ob_get_clean();
};
?>

<?php
$commentWhen = static function (string $at): string {
    $t = strtotime($at);
    if ($t === false) {
        return substr($at, 0, 16);
    }
    $h      = (int) date('G', $t);
    $period = $h < 6 ? '새벽' : ($h < 12 ? '오전' : ($h < 18 ? '오후' : '밤'));

    return date('Y년 n월 j일', $t) . ' ' . $period . ' ' . ($h % 12 === 0 ? 12 : $h % 12) . date(':i', $t);
};
?>
<article class="post">
    <?php if ($seriesNavs !== []): ?>
    <div class="vl-cat-row">
        <?php foreach ($seriesNavs as $seriesNav): ?>
        <a class="vl-kicker" href="/series/<?= esc($seriesNav['series']['slug'], 'attr') ?>"><?= esc(lang('Site.velvetSeriesKicker')) ?> · <?= esc($seriesNav['series']['title']) ?> <span aria-hidden="true">→</span> <span class="vl-meta"><?= esc(lang('Site.velvetSeriesPos', [(string) (int) $seriesNav['total'], (string) (int) $seriesNav['current']])) ?></span></a>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
    <h1 class="post-title"><?= esc($post['title']) ?></h1>
    <?php if (! empty($post['meta_desc'])): ?><p class="vl-summary"><span class="vl-summary__label"><?= esc(lang('Site.velvetSummary')) ?></span><?= esc($post['meta_desc']) ?></p><?php endif; ?>
    <div class="vl-byline">
        <span><b><span class="visually-hidden"><?= esc(lang('Board.author')) ?> </span><?= esc($authorName) ?></b></span>
        <span><span class="visually-hidden"><?= esc(lang('Board.createdAt')) ?> </span><time datetime="<?= esc(substr((string) $post['created_at'], 0, 10), 'attr') ?>"><?= esc($commentWhen((string) $post['created_at'])) ?></time></span>
        <span><?= esc(lang('Site.readingTime', [(string) post_read_minutes($post['content'])])) ?></span>
        <span><?= esc(lang('Site.velvetViewsN', [number_format($post['views'])])) ?></span>
    </div>

    <?= $actionBar(false) ?>

    <div class="post-body">
        <!-- 본문 상단 광고 -->
        <?= view('components/ad_slot', ['ads' => $postTopAds]) ?>

        <div class="post-content board-post-content vl-prose">
            <?= post_content_html($post['content']) ?>
        </div>

        <?php if (! empty($post['signature'])): ?>
        <div class="vl-signature">
            <span class="vl-avatar" aria-hidden="true"><?= esc(mb_substr($authorName, 0, 1)) ?></span>
            <div class="post-content board-post-content"><?= post_content_html($post['signature']) ?></div>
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
            <div class="file-list<?= $images ? ' mt-3' : '' ?>">
                <div class="text-muted small mb-1"><i class="bi bi-paperclip" aria-hidden="true"></i> <?= esc(lang('Board.attachedFiles')) ?></div>
                <?php foreach ($attachments as $file): ?>
                <div>
                    <a href="/board/file/<?= $file['id'] ?>/download" class="text-decoration-none">
                        <i class="bi bi-file-earmark" aria-hidden="true"></i>
                        <?= esc($file['original_name']) ?>
                        <span class="text-muted">(<?= round($file['file_size'] / 1024) ?>KB)</span>
                        <span class="text-muted small">↓<?= $file['download_count'] ?></span>
                    </a>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>


        <?php if ($postTags !== []): ?>
        <div class="vl-article-tags" aria-label="<?= esc(lang('Board.tag'), 'attr') ?>">
            <?php foreach ($postTags as $tag): ?><a class="vl-cat-label" href="/board/<?= esc($board['slug']) ?>?type=tag&amp;keyword=<?= urlencode($tag) ?>" style="text-decoration:none">#<?= esc($tag) ?></a><?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>

    <?php if (! $preview): ?>
    <div class="vl-like-row">
        <form id="post-like" method="post" action="<?= $postBase ?>/like<?= esc($listQs, 'attr') ?>" style="display:contents">
            <?= csrf_field() ?>
            <button type="submit" class="vl-like-btn" aria-pressed="<?= $liked ? 'true' : 'false' ?>">♥ <?= esc(lang('Board.likes')) ?> <span class="vl-like-count"><?= number_format($likeCount) ?></span></button>
        </form>
        <a class="vl-to-comments" href="#comments"><?= esc(lang('Board.comments')) ?> <span class="vl-comment-count"><?= count($comments) ?></span></a>
    </div>
    <?php endif; ?>
    <?= $actionBar(true) ?>
    <?= widget_slot('post_actions', ['post_id' => (int) $post['id']]) ?>
    <?= view('components/ad_slot', ['ads' => $postBotAds]) ?>
</article>

<?php if ($prevPost || $nextPost): ?>
<nav class="vl-prev-next" aria-label="<?= esc(lang('Board.prevNextPost'), 'attr') ?>">
    <?php foreach (['next' => $nextPost, 'prev' => $prevPost] as $dir => $other): ?>
    <?php if ($other): ?>
    <a href="<?= esc($boardUrl, 'attr') ?>/<?= $other['id'] ?><?= esc($listQs, 'attr') ?>">
        <span class="vl-pn-label"><?= $dir === 'next' ? esc(lang('Site.velvetNextPost')) . ' →' : '← ' . esc(lang('Site.velvetPrevPost')) ?></span>
        <span class="vl-pn-title"><?= esc($other['title']) ?></span>
    </a>
    <?php endif; ?>
    <?php endforeach; ?>
</nav>
<?php endif; ?>

<?php if (! empty($relatedPosts)): ?>
<!-- 관련 글 -->
<section aria-label="<?= esc(lang('Board.relatedPosts'), 'attr') ?>" style="margin-top:36px">
    <div class="vl-sec-head"><h2 style="font-size:20px"><?= esc(lang('Site.velvetRelatedTitle')) ?></h2><span class="vl-en">encore</span></div>
    <div class="vl-related">
        <?php foreach (array_slice($relatedPosts, 0, 3) as $related): ?>
        <a href="/board/<?= esc($related['board_slug'], 'attr') ?>/<?= (int) $related['id'] ?>">
            <?php $relLabel = (string) ($related['category_name'] ?? '') !== '' ? $related['category_name'] : ($related['board_name'] ?? ''); ?>
            <?php if ($relLabel !== ''): ?><span class="vl-cat-label"><?= esc($relLabel) ?></span><?php endif; ?>
            <span class="vl-r-title"><?= esc($related['title']) ?></span>
            <span class="vl-meta"><?= esc(lang('Site.readingTime', [(string) post_read_minutes((string) ($related['content'] ?? ''))])) ?> · <?= esc(lang('Site.velvetLikesN', [number_format((int) ($related['like_count'] ?? 0))])) ?></span>
        </a>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>

<?php if (! $preview): ?>
<!-- 댓글 -->
<section class="vl-comments" id="comments" aria-labelledby="comments-title">
    <div class="vl-sec-head"><h2 id="comments-title" style="font-size:20px"><?= esc(lang('Board.comments')) ?> <span class="vl-comment-count"><?= count($comments) ?></span></h2><span class="vl-en">voices</span></div>
    <?php if ($comments === []): ?>
    <p class="text-muted small mb-3"><?= esc(lang('Board.noComments')) ?></p>
    <?php else: ?>
    <div>
        <?php foreach ($comments as $c): ?>
        <div class="vl-comment comment-box">
            <div class="d-flex justify-content-between align-items-baseline">
                <p class="vl-c-head mb-0"><b><?= esc($c['user_nickname'] ?? mask_name($c['author_name'])) ?></b> · <?= esc($commentWhen($c['created_at'])) ?></p>
                <div class="d-flex align-items-center gap-2">
                    <?php if ($role === 'admin' || ($userId && $c['user_id'] == $userId)): ?>
                    <form method="post" action="/board/<?= esc($board['slug']) ?>/<?= $post['id'] ?>/comment/<?= $c['id'] ?>/delete<?= esc($listQs, 'attr') ?>"
                          onsubmit="return confirm('<?= esc(lang('Board.confirmDeleteComment'), 'js') ?>')">
                        <?= csrf_field() ?>
                        <button class="btn btn-link btn-sm text-danger p-0"><?= esc(lang('Board.delete')) ?><span class="visually-hidden"> — <?= esc(lang('Board.commentBy', [$c['user_nickname'] ?? mask_name($c['author_name'])])) ?></span></button>
                    </form>
                    <?php endif; ?>
                </div>
            </div>
            <p class="mb-0"><?= comment_html($c['content']) ?></p>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <!-- 댓글 작성 -->
    <form class="vl-comment-form" method="post" action="/board/<?= esc($board['slug']) ?>/<?= $post['id'] ?>/comment<?= esc($listQs, 'attr') ?>">
        <?= csrf_field() ?>
        <h3><?= esc(lang('Site.velvetCommentTitle')) ?></h3>
        <?php if (! session()->get('user_id')): ?><p class="vl-hint"><?= esc(lang('Site.velvetCommentHint')) ?></p><?php endif; ?>
        <?php $isGuest = ! session()->get('user_id'); ?>
        <?php if ($isGuest): ?>
        <div class="vl-form-grid">
            <label class="visually-hidden" for="comment-author-name"><?= esc(lang('Board.name')) ?></label>
            <input type="text" name="author_name" id="comment-author-name" placeholder="<?= esc(lang('Board.name'), 'attr') ?>" required autocomplete="name">
            <label class="visually-hidden" for="comment-author-password"><?= esc(lang('Board.password')) ?></label>
            <input type="password" name="author_password" id="comment-author-password" placeholder="<?= esc(lang('Board.password'), 'attr') ?>" required autocomplete="new-password">
        </div>
        <div class="visually-hidden" aria-hidden="true">
            <label for="comment-website"><?= esc(lang('Board.website')) ?></label>
            <input type="text" name="website" id="comment-website" tabindex="-1" autocomplete="off">
        </div>
        <?php endif; ?>
        <label class="visually-hidden" for="comment-content"><?= esc(lang('Board.commentContent')) ?></label>
        <textarea name="content" id="comment-content" rows="3" placeholder="<?= esc(lang('Site.velvetCommentPlaceholder'), 'attr') ?>" required></textarea>
        <div class="vl-captcha-row">
            <?php if ($isGuest): ?>
            <span class="vl-captcha-q"><?= esc($guestCommentCaptcha['question']) ?></span>
            <label class="visually-hidden" for="comment-captcha-answer"><?= esc(lang('Board.captchaLabel')) ?></label>
            <input type="text" inputmode="numeric" name="captcha_answer" id="comment-captcha-answer" placeholder="<?= esc(lang('Site.velvetCaptchaPlaceholder'), 'attr') ?>" required autocomplete="off" aria-label="<?= esc(lang('Board.captchaAnswerLabel'), 'attr') ?>">
            <?php endif; ?>
            <button type="submit" class="vl-submit"><?= esc(lang('Board.commentSubmit')) ?></button>
        </div>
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
    </div>
</div>
</div>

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
<?= view('themes/velvet/components/category_nav', ['board' => $board, 'categories' => $categories ?? (new \App\Models\BoardCategoryModel())->getByBoard((int) $board['id']), 'activeCategory' => $currentCategory ?? (empty($post['category_id']) ? null : (int) $post['category_id'])]) ?>
<?= $this->endSection() ?>
