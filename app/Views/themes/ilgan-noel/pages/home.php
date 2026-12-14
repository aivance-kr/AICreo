<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>

<?php if (($settings['show_home_search'] ?? '1') === '1'): ?>
<?= view('components/search_form', ['keyword' => '']) ?>
<?php endif; ?>

<?php
/** 홈 인피드 광고를 넣을 위치(목록 n번째 뒤) */
$feedAfter = [2, 5];
/** 특집 코너에 모으는 태그 */
$specialTag = lang('Site.noelTag');

$postUrl = static fn (array $p): string => '/board/' . $p['board_slug'] . '/' . $p['id'];
$author  = static fn (array $p): string => (string) ($p['user_nickname'] ?? mask_name($p['author_name'] ?? ''));
$day     = static fn (array $p): string => str_replace('-', '.', substr((string) $p['created_at'], 0, 10));

$lead = $latestBlogPosts[0] ?? null;

$special = (new \App\Models\PostModel())->searchPublicByTag($specialTag, 1, 4, service('request')->getLocale())['posts'];
$special = array_slice(array_values(array_filter($special, static fn (array $p): bool => $p['id'] !== ($lead['id'] ?? null))), 0, 3);

$seriesList = array_slice((new \App\Models\SeriesModel())->listPublic(), 0, 3);
?>

<?php if ($lead !== null): ?>
    <?php $leadThumb = \App\Models\PostModel::extractThumbnail($lead['content']); ?>
    <article class="ix-lead<?= $leadThumb ? ' ix-lead--figure' : '' ?>">
        <div>
            <span class="ix-kicker"><?= esc($lead['board_name']) ?></span>
            <h2><a href="<?= esc($postUrl($lead)) ?>"><?= esc($lead['title']) ?></a></h2>
            <p class="ix-lead__summary"><?= esc(post_excerpt($lead['content'], 140)) ?></p>
            <span class="ix-meta"><?= esc($author($lead)) ?> · <time datetime="<?= esc($lead['created_at']) ?>"><?= esc($day($lead)) ?></time> · <?= esc(lang('Site.readingTime', [(string) post_read_minutes($lead['content'])])) ?></span>
        </div>
        <?php if ($leadThumb): ?>
        <a class="ix-lead__figure" href="<?= esc($postUrl($lead)) ?>" tabindex="-1" aria-hidden="true"><img src="<?= esc($leadThumb, 'attr') ?>" alt=""></a>
        <?php endif; ?>
    </article>

    <?= view('components/ad_slot', ['ads' => $homeTopAds, 'slot' => 'home_top']) ?>

    <?php if (count($latestBlogPosts) > 1): ?>
    <div class="ix-section-head"><h2><?= esc(lang('Site.noelLatest')) ?></h2></div>
    <ol class="ix-index">
        <?php foreach (array_slice($latestBlogPosts, 1) as $i => $post): ?>
        <li>
            <a href="<?= esc($postUrl($post)) ?>">
                <span class="ix-index__num" aria-hidden="true"><?= sprintf('%02d', $i + 1) ?></span>
                <span class="ix-index__title"><?= esc($post['title']) ?><span class="ix-index__sub"><?= esc(post_excerpt($post['content'], 90)) ?></span></span>
                <span class="ix-index__when"><span class="ix-index__board"><?= esc($post['board_name']) ?></span><time datetime="<?= esc($post['created_at']) ?>"><?= esc(substr($day($post), 5)) ?></time></span>
            </a>
        </li>
        <?php if (in_array($i + 1, $feedAfter, true) && $homeFeedAds !== []): ?>
        <li><?= view('components/ad_slot', ['ads' => $homeFeedAds, 'slot' => 'feed']) ?></li>
        <?php endif; ?>
        <?php endforeach; ?>
    </ol>
    <?php endif; ?>
<?php else: ?>
    <p class="il-empty"><?= esc(lang('Site.noPublicPosts')) ?></p>
<?php endif; ?>

<?php if ($special !== []): ?>
<section class="ix-special">
    <div class="ix-section-head"><h2><?= esc(lang('Site.noelSpecial')) ?></h2></div>
    <div class="ix-special__grid">
        <?php foreach ($special as $post): ?>
        <?php $thumb = \App\Models\PostModel::extractThumbnail($post['content']); ?>
        <article>
            <?php if ($thumb): ?><img src="<?= esc(content_thumb_url($thumb), 'attr') ?>" alt="" loading="lazy"><?php endif; ?>
            <h3><a href="<?= esc($postUrl($post)) ?>"><?= esc($post['title']) ?></a></h3>
            <p><?= esc(post_excerpt($post['content'], 60)) ?></p>
            <span class="ix-meta"><time datetime="<?= esc($post['created_at']) ?>"><?= esc($day($post)) ?></time> · <?= esc($post['board_name']) ?></span>
        </article>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>

<?php if ($seriesList !== []): ?>
<section class="ix-series">
    <div class="ix-section-head"><h2><?= esc(lang('Site.noelSeries')) ?></h2><a href="/series"><?= esc(lang('Site.noelAllSeries')) ?> →</a></div>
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

<?= view('components/ad_slot', ['ads' => $homeBottomAds, 'slot' => 'home_bottom']) ?>

<?= $this->endSection() ?>

<?= $this->section('aside_extra') ?>
<section class="ix-notice">
    <span class="ix-notice__kicker"><?= esc(lang('Site.noelNoticeKicker')) ?></span>
    <h2><?= esc(lang('Site.noelNoticeTitle', [(string) ($settings['site_name'] ?? '')])) ?></h2>
    <p><?= esc(lang('Site.noelNoticeBody')) ?></p>
</section>
<?= $this->endSection() ?>
