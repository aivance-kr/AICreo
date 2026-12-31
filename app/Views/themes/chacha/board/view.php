<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>

<div class="post-progress" role="progressbar" aria-label="<?= esc(lang('Board.readProgress'), 'attr') ?>" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"><span class="post-progress__bar"></span></div>

<?php
$userId   = session()->get('user_id');
$role     = session()->get('user_role') ?? 'guest';
$canEdit  = $role === 'admin' || ($userId && $post['user_id'] == $userId);
$postBase = '/board/' . esc($board['slug']) . '/' . $post['id'];
$preview  = $preview ?? false; // 미리보기 공유 링크: 읽기 전용
$pUrl     = static fn (array $p): string => '/board/' . $p['board_slug'] . '/' . $p['id'];
// 시안 날짜 표기 — DB 연결이 KST 로 돌려주므로 그대로 쓴다
$period   = static fn (int $t): string => lang((int) date('G', $t) < 12 ? 'Site.chachaAm' : 'Site.chachaPm');
$fullDate = static fn (string $at): string => date('Y년 n월 j일', (int) strtotime($at)) . ' ' . $period((int) strtotime($at)) . ' ' . date('g:i', (int) strtotime($at));
$longDate = static fn (string $at): string => date('Y년 n월 j일', (int) strtotime($at));
$dayPart  = static fn (string $at): string => date('n월 j일', (int) strtotime($at)) . ' ' . $period((int) strtotime($at));
$who      = static fn (array $c): string => (string) ($c['user_nickname'] ?? mask_name($c['author_name']));

// 수정·삭제(작성자·운영자) 또는 비회원 비밀번호 확인
ob_start();
?>
<?php if ($canEdit): ?>
    <a href="<?= $postBase ?>/edit<?= esc($listQs, 'attr') ?>" class="cc-action-btn cc-action-btn--right"><?= esc(lang('Board.edit')) ?></a>
    <form method="post" action="<?= $postBase ?>/delete<?= esc($listQs, 'attr') ?>" onsubmit="return confirm('<?= esc(lang('Board.confirmDeletePost'), 'js') ?>')">
        <?= csrf_field() ?>
        <button class="cc-action-btn"><?= esc(lang('Board.delete')) ?></button>
    </form>
<?php elseif (! $userId && $post['author_password']): ?>
    <button type="button" class="cc-action-btn cc-action-btn--right" data-bs-toggle="modal" data-bs-target="#guestModal" data-action="edit"><?= esc(lang('Board.edit')) ?></button>
    <button type="button" class="cc-action-btn" data-bs-toggle="modal" data-bs-target="#guestModal" data-action="delete"><?= esc(lang('Board.delete')) ?></button>
<?php endif; ?>
<?php
$ownerActions = (string) ob_get_clean();
if ($preview) {
    $ownerActions = '';
}

// 공감·공유·수정 — 제목 아래와 본문 끝에 같은 줄
$actionRow = static function (string $shareAttr) use ($preview, $postBase, $listQs, $liked, $likeCount, $shortUrl, $ownerActions): string {
    if ($preview) {
        return '';
    }
    ob_start(); ?>
    <div class="cc-action-row">
        <form method="post" action="<?= $postBase ?>/like<?= esc($listQs, 'attr') ?>" class="cc-like-form">
            <?= csrf_field() ?>
            <button type="submit" class="cc-action-btn<?= $liked ? ' is-on' : '' ?>" aria-pressed="<?= $liked ? 'true' : 'false' ?>"><span class="cc-heart" aria-hidden="true">♥</span> <?= esc(lang('Site.chachaLikes')) ?> <?= number_format($likeCount) ?></button>
        </form>
        <button type="button" class="cc-action-btn" <?= $shareAttr ?> data-url="<?= esc($shortUrl, 'attr') ?>"><span><?= esc(lang('Board.share')) ?></span></button>
        <?= $ownerActions ?>
    </div>
    <?php return (string) ob_get_clean();
};
?>

<article class="cc-article">
<div class="cc-article-layout">
    <div class="cc-article-head">
        <?php $cat = (string) ($post['category_name'] ?? ''); ?>
        <?php if ($cat !== '' || $seriesNavs !== []): ?>
        <div class="cc-cat-line">
            <?php if ($cat !== ''): ?><span class="cc-kicker"><?= esc($cat) ?></span><?php endif; ?>
            <?php foreach ($seriesNavs as $seriesNav): ?>
            <a class="cc-meta" href="/series/<?= esc($seriesNav['series']['slug'], 'attr') ?>">· <?= esc(lang('Site.chachaSeriesLine', [$seriesNav['series']['title']])) ?></a>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <h1 class="post-title"><?= esc($post['title']) ?></h1>
        <div class="cc-article-meta cc-meta">
            <span><span class="visually-hidden"><?= esc(lang('Board.author')) ?> </span><b><?= esc($who($post)) ?></b></span>
            <time datetime="<?= esc(date('c', (int) strtotime((string) $post['created_at'])), 'attr') ?>"><?= esc($fullDate((string) $post['created_at'])) ?></time>
            <span><?= esc(lang('Board.views')) ?> <?= number_format((int) $post['views']) ?></span>
            <?php if (! $preview): ?><span><?= esc(lang('Board.comments')) ?> <?= count($comments) ?></span><?php endif; ?>
        </div>
        <?= $actionRow('data-share-copy') ?>
    </div>

    <div class="cc-article-body">
        <!-- 본문 상단 광고 -->
        <?= view('components/ad_slot', ['ads' => $postTopAds]) ?>

        <div class="post-content board-post-content cc-prose">
            <?= post_content_html($post['content']) ?>
        </div>

        <?php if (! empty($post['signature'])): ?>
        <div class="post-signature post-content board-post-content">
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
    </div>

    <div class="cc-article-tags">
        <?= $actionRow('data-share-copy') ?>
        <?php if (! $preview): ?><?= widget_slot('post_actions', ['post_id' => (int) $post['id']]) ?><?php endif; ?>
        <?php $postTags = \App\Models\PostModel::splitTags($post['tags'] ?? null); ?>
        <?php if ($postTags !== []): ?>
        <div class="cc-tag-row">
            <span class="visually-hidden"><?= esc(lang('Board.tag')) ?></span>
            <?php foreach ($postTags as $tag): ?><a class="cc-chip" href="/board/<?= esc($board['slug']) ?>?type=tag&amp;keyword=<?= urlencode($tag) ?>">#<?= esc($tag) ?></a><?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>

    <div class="cc-article-after">
        <?= view('components/ad_slot', ['ads' => $postBotAds]) ?>

        <?php if ($prevPost || $nextPost): ?>
        <nav class="cc-prev-next" aria-label="<?= esc(lang('Board.prevNextPost'), 'attr') ?>">
            <?php foreach (['prev' => $prevPost, 'next' => $nextPost] as $dir => $other): ?>
            <?php if ($other): ?>
            <a class="cc-pn-card<?= $dir === 'next' ? ' cc-pn-card--next' : '' ?>" href="/board/<?= esc($board['slug']) ?>/<?= $other['id'] ?><?= esc($listQs, 'attr') ?>" rel="<?= $dir ?>">
                <span class="cc-pn-card__dir"><?= $dir === 'next' ? esc(lang('Board.nextPost')) . ' →' : '← ' . esc(lang('Board.prevPost')) ?></span>
                <span class="cc-pn-card__t"><?= esc($other['title']) ?></span>
                <?php if (! empty($other['created_at'])): ?><time class="cc-meta"><?= esc($longDate((string) $other['created_at'])) ?></time><?php endif; ?>
            </a>
            <?php endif; ?>
            <?php endforeach; ?>
        </nav>
        <?php endif; ?>

        <?php if (! $preview): ?>
        <div class="cc-list-back">
            <a class="cc-action-btn" href="/board/<?= esc($board['slug']) ?><?= esc($listQs, 'attr') ?>" title="<?= esc(lang('Board.backToList', [$board['name']]), 'attr') ?>"><?= esc(lang('Board.list')) ?></a>
        </div>
        <?php endif; ?>

        <?php if (! empty($relatedPosts)): ?>
        <!-- 관련 글 -->
        <section aria-labelledby="related-posts-title">
            <h2 id="related-posts-title" class="cc-after-title"><?= esc(lang('Board.relatedPosts')) ?></h2>
            <div class="cc-related">
                <?php foreach ($relatedPosts as $related): ?>
                <a class="cc-pn-card" href="/board/<?= esc($related['board_slug'], 'attr') ?>/<?= (int) $related['id'] ?>">
                    <?php if (! empty($related['category_name'])): ?><span class="cc-kicker"><?= esc($related['category_name']) ?></span><?php endif; ?>
                    <span class="cc-pn-card__t"><?= esc($related['title']) ?></span>
                </a>
                <?php endforeach; ?>
            </div>
        </section>
        <?php endif; ?>

        <?php if (! $preview): ?>
        <!-- 댓글 -->
        <section id="comments" class="cc-comment-box" aria-labelledby="comments-title">
            <h2 id="comments-title" class="cc-after-title"><?= esc(lang('Board.comments')) ?> <?= count($comments) ?></h2>
            <?php if ($comments === []): ?>
            <p class="cc-meta cc-comment-empty"><?= esc(lang('Board.noComments')) ?></p>
            <?php endif; ?>
            <?php foreach ($comments as $c): ?>
            <div class="cc-comment-item comment-box">
                <div class="cc-avatar" aria-hidden="true"><?= esc(mb_substr($who($c), 0, 1)) ?></div>
                <div class="cc-comment-item__body">
                    <div class="cc-who"><?= esc($who($c)) ?> <span class="cc-meta">· <?= esc($dayPart((string) $c['created_at'])) ?></span>
                        <?php if ($role === 'admin' || ($userId && $c['user_id'] == $userId)): ?>
                        <form class="cc-comment-del" method="post" action="<?= $postBase ?>/comment/<?= $c['id'] ?>/delete<?= esc($listQs, 'attr') ?>" onsubmit="return confirm('<?= esc(lang('Board.confirmDeleteComment'), 'js') ?>')">
                            <?= csrf_field() ?>
                            <button><?= esc(lang('Board.delete')) ?><span class="visually-hidden"> — <?= esc(lang('Board.commentBy', [$who($c)])) ?></span></button>
                        </form>
                        <?php endif; ?>
                    </div>
                    <p><?= comment_html($c['content']) ?></p>
                </div>
            </div>
            <?php endforeach; ?>

            <form class="cc-guest-form" method="post" action="<?= $postBase ?>/comment<?= esc($listQs, 'attr') ?>">
                <?= csrf_field() ?>
                <div class="cc-form-label"><?= esc(lang('Site.chachaCommentTitle')) ?><?php if (! $userId): ?> <span class="cc-hint"><?= esc(lang('Site.chachaGuestHint')) ?></span><?php endif; ?></div>
                <?php if (! $userId): ?>
                <div class="cc-guest-grid">
                    <input type="text" name="author_name" id="cc-guest-name" placeholder="<?= esc(lang('Board.name'), 'attr') ?>" aria-label="<?= esc(lang('Board.name'), 'attr') ?>" required autocomplete="name">
                    <input type="password" name="author_password" id="cc-guest-password" placeholder="<?= esc(lang('Board.password'), 'attr') ?>" aria-label="<?= esc(lang('Board.password'), 'attr') ?>" required autocomplete="new-password">
                    <label class="cc-captcha" for="cc-captcha-answer"><span aria-hidden="true"><?= esc($guestCommentCaptcha['question']) ?></span>
                        <input type="text" inputmode="numeric" name="captcha_answer" id="cc-captcha-answer" placeholder="<?= esc(lang('Board.captchaAnswerPlaceholder'), 'attr') ?>" required autocomplete="off" aria-label="<?= esc(lang('Board.captchaAnswerLabel'), 'attr') ?>">
                    </label>
                </div>
                <div class="visually-hidden" aria-hidden="true">
                    <label for="comment-website"><?= esc(lang('Board.website')) ?></label>
                    <input type="text" name="website" id="comment-website" tabindex="-1" autocomplete="off">
                </div>
                <?php endif; ?>
                <textarea name="content" id="cc-comment-content" rows="3" placeholder="<?= esc(lang('Site.chachaCommentPlaceholder'), 'attr') ?>" aria-label="<?= esc(lang('Board.commentContent'), 'attr') ?>" required></textarea>
                <div class="cc-guest-form__submit"><button class="cc-btn cc-btn--primary"><?= esc(lang('Board.commentSubmit')) ?></button></div>
            </form>
        </section>
        <?php endif; ?>
    </div>

    <?php
    // 최신 댓글 — 블로그 전체 4건 (BoardController 가 블로그형 테마에 넘긴다)
    $railComments = $preview ? [] : ($recentComments ?? []);
    ?>
    <aside class="cc-article-rail" aria-label="<?= esc(lang('Site.chachaRail'), 'attr') ?>">
        <details class="cc-rail-block cc-toc-block" id="cc-toc" open hidden>
            <summary class="cc-rail-title"><?= esc(lang('Site.chachaToc')) ?></summary>
            <ol class="cc-toc-list"></ol>
        </details>

        <?php if ($seriesNavs !== []): ?>
        <?php // 모바일은 레일이 display:contents 라, 시리즈가 여럿이어도 그리드 한 칸에 겹치지 않게 묶는다?>
        <div class="cc-series-group">
        <?php foreach ($seriesNavs as $seriesNav): ?>
        <?php
        // 시안처럼 현재 글까지 최대 5편을 보인다
        $cur   = (int) $seriesNav['current'];
        $total = (int) $seriesNav['total'];
        $from  = max(1, min($cur - 4, $total - 4));
        ?>
        <section class="cc-rail-block cc-series-block" aria-label="<?= esc(lang('Site.chachaSeriesTitle'), 'attr') ?>">
            <h3 class="cc-rail-title"><?= esc(lang('Site.chachaSeriesTitle')) ?></h3>
            <div class="cc-series-name"><a href="/series/<?= esc($seriesNav['series']['slug'], 'attr') ?>"><?= esc($seriesNav['series']['title']) ?></a></div>
            <div class="cc-series-count cc-meta"><?= esc(lang('Site.chachaSeriesPos', [(string) $total, (string) $cur])) ?></div>
            <ol class="cc-series-rail-list">
                <?php foreach (array_slice($seriesNav['posts'], $from - 1, 5) as $i => $p): ?>
                <?php $no = $from + $i; ?>
                <?php if ($no === $cur): ?>
                <li class="is-now"><a aria-current="page"><span class="cc-s-no"><?= $no ?></span><span><span class="cc-s-t"><?= esc($p['title']) ?></span><span class="cc-s-meta"><span class="cc-now-badge"><?= esc(lang('Site.chachaReading')) ?></span></span></span></a></li>
                <?php else: ?>
                <li><a href="<?= esc($pUrl($p), 'attr') ?>"><span class="cc-s-no"><?= $no ?></span><span><span class="cc-s-t"><?= esc($p['title']) ?></span></span></a></li>
                <?php endif; ?>
                <?php endforeach; ?>
            </ol>
            <a class="cc-rail-more" href="/series/<?= esc($seriesNav['series']['slug'], 'attr') ?>"><?= esc(lang('Site.chachaAllSeries')) ?> →</a>
        </section>
        <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <?php if ($railComments !== []): ?>
        <section class="cc-rail-block cc-latest-block" aria-label="<?= esc(lang('Site.chachaLatestComments'), 'attr') ?>">
            <h3 class="cc-rail-title"><?= esc(lang('Site.chachaLatestComments')) ?></h3>
            <ul class="cc-latest-list">
                <?php foreach ($railComments as $rc): ?>
                <li>
                    <div class="cc-who"><?= esc($who($rc)) ?> <span class="cc-when">· <?= esc($dayPart((string) $rc['created_at'])) ?></span></div>
                    <p><?= esc(mb_strimwidth(trim(strip_tags((string) $rc['content'])), 0, 80, '…')) ?></p>
                    <a class="cc-on-post" href="/board/<?= esc($rc['board_slug'], 'attr') ?>/<?= (int) $rc['post_id'] ?>#comments"><?= esc($rc['post_title']) ?></a>
                </li>
                <?php endforeach; ?>
            </ul>
        </section>
        <?php endif; ?>
    </aside>
</div>
</article>

<?php if (! $preview): ?>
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
<?= view('themes/chacha/components/category_nav', ['board' => $board, 'categories' => $categories ?? (new \App\Models\BoardCategoryModel())->getByBoard((int) $board['id']), 'activeCategory' => $currentCategory ?? (empty($post['category_id']) ? null : (int) $post['category_id'])]) ?>
<?= $this->endSection() ?>
