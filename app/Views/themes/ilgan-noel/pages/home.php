<?= $this->extend('layouts/main') ?>

<?php
/** 홈 인피드 광고를 넣을 위치(목록 n번째 뒤) */
$feedAfter = [2, 5];

$postUrl = static fn (array $p): string => '/board/' . $p['board_slug'] . '/' . $p['id'];
$author  = static fn (array $p): string => (string) ($p['user_nickname'] ?? mask_name($p['author_name'] ?? ''));
$day     = static fn (array $p): string => str_replace('-', '.', substr((string) $p['created_at'], 0, 10));

$lead = $latestBlogPosts[0] ?? null;

// 특집 코너: 태그를 단 공개 글 (리드는 제외)
$special = (new \App\Models\PostModel())->searchPublicByTag(lang('Site.noelTag'), 1, 4, service('request')->getLocale())['posts'];
$special = array_slice(array_values(array_filter($special, static fn (array $p): bool => $p['id'] !== ($lead['id'] ?? null))), 0, 3);

$seriesList = array_slice((new \App\Models\SeriesModel())->listPublic(), 0, 3);
?>

<?= $this->section('top') ?>
<?php if ($lead !== null): ?>
    <?php
    $leadThumb    = \App\Models\PostModel::extractThumbnail($lead['content']);
    $leadComments = (new \App\Models\PostCommentModel())->where('post_id', $lead['id'])->where('is_active', 1)->countAllResults();
    ?>
    <article class="ix-lead<?= $leadThumb ? ' ix-lead--figure' : '' ?>">
        <div>
            <span class="ix-kicker"><?= esc(lang('Site.noelLeadKicker')) ?></span>
            <h2><a href="<?= esc($postUrl($lead)) ?>"><?= esc($lead['title']) ?></a></h2>
            <p class="ix-lead__summary"><?= esc(post_excerpt($lead['content'], 140)) ?></p>
            <p class="ix-dots"><span><?= esc($author($lead)) ?></span><time datetime="<?= esc($lead['created_at']) ?>"><?= esc($day($lead)) ?></time><span><?= esc($lead['board_name']) ?></span><span><?= esc(lang('Board.comments')) ?> <?= (int) $leadComments ?></span></p>
            <?php if (! $leadThumb): ?><p class="ix-chacha-lead"><?= view('themes/ilgan-noel/components/paw') ?><?= esc(lang('Site.noelLeadCat')) ?></p><?php endif; ?>
        </div>
        <?php if ($leadThumb): ?>
        <figure>
            <a href="<?= esc($postUrl($lead)) ?>" tabindex="-1" aria-hidden="true"><img src="<?= esc($leadThumb, 'attr') ?>" alt=""></a>
            <figcaption class="ix-chacha-lead"><?= view('themes/ilgan-noel/components/paw') ?><?= esc(lang('Site.noelLeadCat')) ?></figcaption>
        </figure>
        <?php endif; ?>
    </article>
    <?= view('components/ad_slot', ['ads' => $homeTopAds, 'slot' => 'home_top']) ?>
<?php endif; ?>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php if ($lead === null): ?>
    <p class="il-empty"><?= esc(lang('Site.noPublicPosts')) ?></p>
<?php elseif (count($latestBlogPosts) > 1): ?>
    <div class="ix-section-head">
        <h2><?= esc(lang('Site.noelLatest')) ?></h2><span class="ix-en" aria-hidden="true">LATEST</span>
        <a href="/archive/<?= esc(substr((string) $lead['created_at'], 0, 4), 'attr') ?>/<?= esc(substr((string) $lead['created_at'], 5, 2), 'attr') ?>"><?= esc(lang('Site.noelMonthAll')) ?> →</a>
    </div>
    <ol class="ix-index">
        <?php foreach (array_slice($latestBlogPosts, 1) as $i => $post): ?>
        <li>
            <a href="<?= esc($postUrl($post)) ?>">
                <span class="ix-index__num" aria-hidden="true"><?= sprintf('%02d', $i + 1) ?></span>
                <span class="ix-index__title"><?= esc($post['title']) ?><span class="ix-index__sub"><?= esc(post_excerpt($post['content'], 70)) ?></span></span>
                <span class="ix-index__when"><span class="ix-index__board"><?= esc($post['category_name'] ?? $post['board_name']) ?></span><time datetime="<?= esc($post['created_at']) ?>"><?= esc(substr($day($post), 5)) ?></time></span>
            </a>
        </li>
        <?php if (in_array($i + 1, $feedAfter, true) && $homeFeedAds !== []): ?>
        <li><?= view('components/ad_slot', ['ads' => $homeFeedAds, 'slot' => 'feed']) ?></li>
        <?php endif; ?>
        <?php endforeach; ?>
    </ol>
<?php endif; ?>

<?php if ($special !== []): ?>
<section class="ix-special">
    <div class="ix-section-head"><h2><?= esc(lang('Site.noelSpecial')) ?></h2><span class="ix-en" aria-hidden="true">SPECIAL</span></div>
    <div class="ix-special__grid">
        <?php foreach ($special as $i => $post): ?>
        <?php $thumb = \App\Models\PostModel::extractThumbnail($post['content']); ?>
        <article>
            <?php if ($thumb): ?><img src="<?= esc(content_thumb_url($thumb), 'attr') ?>" alt="" loading="lazy"><?php endif; ?>
            <span class="ix-kicker"><?= esc(lang('Site.noelSpecialNo', [(string) ($i + 1)])) ?></span>
            <h3><a href="<?= esc($postUrl($post)) ?>"><?= esc($post['title']) ?></a></h3>
            <p><?= esc(post_excerpt($post['content'], 60)) ?></p>
            <p class="ix-dots"><time datetime="<?= esc($post['created_at']) ?>"><?= esc($day($post)) ?></time><span><?= esc($post['board_name']) ?></span></p>
        </article>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>

<?php if ($seriesList !== []): ?>
<section class="ix-series">
    <div class="ix-section-head"><h2><?= esc(lang('Site.noelSeries')) ?></h2><span class="ix-en" aria-hidden="true">SERIES</span><a href="/series"><?= esc(lang('Site.noelAllSeries')) ?> →</a></div>
    <ul>
        <?php foreach ($seriesList as $series): ?>
        <li>
            <a href="/series/<?= esc($series['slug'], 'attr') ?>">
                <span><span class="ix-series__title"><?= esc($series['title']) ?></span><?php if (! empty($series['description'])): ?><span class="ix-series__desc"><?= esc($series['description']) ?></span><?php endif; ?></span>
                <span class="ix-series__count"><?= esc(lang('Site.noelPostCount', [(string) (int) $series['post_count']])) ?></span>
            </a>
        </li>
        <?php endforeach; ?>
    </ul>
</section>
<?php endif; ?>
<?= $this->endSection() ?>

<?= $this->section('sidebar') ?>
<?= view('themes/ilgan-noel/components/sidebar', ['parts' => ['ad', 'notice', 'popular', 'tags', 'archive', 'search']]) ?>
<?= $this->endSection() ?>

<?= $this->section('bottom') ?>
<?= view('components/ad_slot', ['ads' => $homeBottomAds, 'slot' => 'home_bottom']) ?>
<?= $this->endSection() ?>
