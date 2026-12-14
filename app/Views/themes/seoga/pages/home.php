<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<?php
$postUrl = static fn (array $p): string => '/board/' . $p['board_slug'] . '/' . $p['id'];
$author  = static fn (array $p): string => (string) ($p['user_nickname'] ?? mask_name($p['author_name'] ?? ''));
$day     = static fn (array $p): string => substr((string) $p['created_at'], 0, 10);

$lead  = $latestBlogPosts[0] ?? null;
$duo   = array_slice($latestBlogPosts, 1, 2);
$index = array_slice($latestBlogPosts, 3, 5);

$seriesTitles = (new \App\Models\SeriesModel())->titlesForPosts(array_map(static fn (array $p): int => (int) $p['id'], array_slice($latestBlogPosts, 0, 8)));
$label        = static fn (array $p): string => (string) ($seriesTitles[(int) $p['id']] ?? $p['category_name'] ?? $p['board_name']);

/** 서가에 꽂는 권 수 — 나머지는 시리즈 페이지에서 본다 */
$shelfSize  = 8;
$seriesList = $homeSeries ?? [];
$books      = array_slice($seriesList, 0, $shelfSize);
$tones      = ['g', 'o', 'c', 's'];
$showSearch = ($settings['show_home_search'] ?? '1') === '1';
$siteName   = (string) ($settings['site_name'] ?? '');
?>

<?php if ($lead !== null): ?>
    <?php $leadThumb = \App\Models\PostModel::extractThumbnail($lead['content']); ?>
    <article class="sg-lead<?= $leadThumb ? '' : ' sg-lead--noimage' ?>">
        <?php if ($leadThumb): ?>
        <a class="sg-lead__figure" href="<?= esc($postUrl($lead)) ?>" tabindex="-1" aria-hidden="true"><img src="<?= esc($leadThumb, 'attr') ?>" alt=""></a>
        <?php endif; ?>
        <div class="sg-lead__panel">
            <p class="sg-kicker"><?= esc($label($lead)) ?></p>
            <h2><a href="<?= esc($postUrl($lead)) ?>"><?= esc($lead['title']) ?></a></h2>
            <p class="sg-lead__deck"><?= esc(post_excerpt($lead['content'], 140)) ?></p>
            <p class="sg-lead__meta">
                <strong><?= esc($author($lead)) ?></strong>
                <time datetime="<?= esc($lead['created_at']) ?>"><?= esc($day($lead)) ?></time>
                <span><?= esc(lang('Site.readingTime', [(string) post_read_minutes($lead['content'])])) ?></span>
                <a class="sg-lead__read" href="<?= esc($postUrl($lead)) ?>" aria-label="<?= esc(lang('Site.seogaRead') . ' — ' . $lead['title'], 'attr') ?>"><?= esc(lang('Site.seogaRead')) ?> →</a>
            </p>
        </div>
    </article>
<?php else: ?>
    <p class="sg-empty"><?= esc(lang('Site.noPublicPosts')) ?></p>
<?php endif; ?>

<?= view('components/ad_slot', ['ads' => $homeTopAds, 'slot' => 'home_top']) ?>

<?php if ($duo !== []): ?>
<div class="sg-section"><h2><?= esc(lang('Site.seogaDuo')) ?></h2><p><?= esc(lang('Site.seogaDuoSub')) ?></p></div>
<div class="sg-duo">
    <?php foreach ($duo as $post): ?>
    <?php $thumb = \App\Models\PostModel::extractThumbnail($post['content']); ?>
    <article<?= $thumb ? '' : ' class="sg-duo--noimage"' ?>>
        <?php if ($thumb): ?><a class="sg-duo__figure" href="<?= esc($postUrl($post)) ?>" tabindex="-1" aria-hidden="true"><img src="<?= esc($thumb, 'attr') ?>" alt="" loading="lazy"></a><?php endif; ?>
        <p class="sg-kicker"><?= esc($label($post)) ?></p>
        <h3><a href="<?= esc($postUrl($post)) ?>"><?= esc($post['title']) ?></a></h3>
        <p class="sg-duo__excerpt"><?= esc(post_excerpt($post['content'], 110)) ?></p>
        <p class="sg-meta"><strong><?= esc($author($post)) ?></strong><time datetime="<?= esc($post['created_at']) ?>"><?= esc($day($post)) ?></time><span><?= esc(lang('Site.readingTime', [(string) post_read_minutes($post['content'])])) ?></span></p>
    </article>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if ($index !== [] || $showSearch): ?>
<div class="sg-section" id="sg-search">
    <h2><?= esc(lang('Site.seogaIndex')) ?> <span><?= esc(lang('Site.seogaIndexAccent')) ?></span></h2>
    <?php if ($showSearch): ?>
    <?= view('components/search_form', ['keyword' => '']) ?>
    <?php endif; ?>
</div>
<?php endif; ?>
<?php if ($index !== []): ?>
<ol class="sg-index">
    <?php foreach ($index as $i => $post): ?>
    <li>
        <a href="<?= esc($postUrl($post)) ?>">
            <span class="sg-index__no" aria-hidden="true"><?= sprintf('%02d', $i + 1) ?></span>
            <span class="sg-index__body">
                <span class="sg-index__cat"><?= esc($label($post)) ?></span>
                <span class="sg-index__title"><?= esc($post['title']) ?></span>
                <span class="sg-index__excerpt"><?= esc(post_excerpt($post['content'], 90)) ?></span>
            </span>
            <span class="sg-index__when"><time datetime="<?= esc($post['created_at']) ?>"><?= esc($day($post)) ?></time><span aria-hidden="true">→</span></span>
        </a>
    </li>
    <?php endforeach; ?>
</ol>
<?php endif; ?>

<?= view('components/ad_slot', ['ads' => $homeFeedAds, 'slot' => 'feed']) ?>

<?php if ($books !== []): ?>
<div class="sg-section">
    <h2><?= esc(lang('Site.seogaShelf')) ?> <span><?= esc(lang('Site.seogaShelfAccent')) ?></span></h2>
    <p><?= esc(count($seriesList) > $shelfSize ? lang('Site.seogaShelfSubMore', [(string) count($seriesList), (string) $shelfSize]) : lang('Site.seogaShelfSub')) ?></p>
</div>
<div class="sg-shelf">
    <?php foreach ($books as $i => $series): ?>
    <a class="sg-book sg-book--<?= $tones[$i % count($tones)] ?>" href="/series/<?= esc($series['slug'], 'attr') ?>">
        <span class="sg-book__no"><?= esc(lang('Site.seogaShelfNo', [sprintf('%02d', $i + 1)])) ?></span>
        <span class="sg-book__title"><?= esc($series['title']) ?></span>
        <?php if (! empty($series['description'])): ?><span class="sg-book__desc"><?= esc($series['description']) ?></span><?php endif; ?>
        <span class="sg-book__meta"><?= esc(lang('Site.seogaBookMeta', [(string) (int) $series['post_count'], substr((string) $series['last_post_at'], 0, 10)])) ?></span>
        <span class="sg-book__go"><span><?= esc(lang('Site.seogaOpenBook')) ?> →</span></span>
    </a>
    <?php endforeach; ?>
</div>
<div class="sg-shelf-foot">
    <p><?= esc(lang('Site.seogaShelfFoot')) ?></p>
    <a class="sg-pill" href="/series"><?= esc(lang('Site.seogaAllSeries')) ?> →</a>
</div>
<?php endif; ?>

<?php if (! empty($recentComments)): ?>
<div class="sg-section">
    <h2><?= esc(lang('Site.seogaTalk')) ?> <span><?= esc(lang('Site.seogaTalkAccent')) ?></span></h2>
    <p><?= esc(lang('Site.seogaTalkSub')) ?></p>
</div>
<ul class="sg-talk">
    <?php foreach ($recentComments as $comment): ?>
    <li>
        <a href="<?= esc('/board/' . $comment['board_slug'] . '/' . (int) $comment['post_id'] . '#comments', 'attr') ?>">
            <span class="sg-talk__text"><?= esc(post_excerpt((string) $comment['content'], 80)) ?></span>
            <span class="sg-talk__meta"><strong><?= esc($comment['user_nickname'] ?? mask_name($comment['author_name'] ?? '')) ?></strong> · <?= esc($comment['post_title']) ?></span>
            <time class="sg-talk__when" datetime="<?= esc($comment['created_at'], 'attr') ?>"><?= esc(substr((string) $comment['created_at'], 0, 10)) ?></time>
        </a>
    </li>
    <?php endforeach; ?>
</ul>
<?php endif; ?>

<?php if (! empty($popularPosts) || ! empty($tagCloud)): ?>
<section class="sg-band">
    <?php if (! empty($popularPosts)): ?>
    <div>
        <h2><?= esc(lang('Site.popularPosts')) ?></h2>
        <p class="sg-band__sub"><?= esc(lang('Site.seogaPopularSub')) ?></p>
        <ol class="sg-rank">
            <?php foreach ($popularPosts as $i => $post): ?>
            <li><a href="<?= esc($postUrl($post)) ?>"><span aria-hidden="true"><?= $i + 1 ?></span><span><?= esc($post['title']) ?></span></a></li>
            <?php endforeach; ?>
        </ol>
    </div>
    <?php endif; ?>
    <div class="sg-profile">
        <p class="sg-profile__who"><?= esc($siteName) ?></p>
        <?php if (! empty($settings['site_desc'])): ?><p class="sg-profile__desc"><?= esc($settings['site_desc']) ?></p><?php endif; ?>
        <?php if (! empty($tagCloud)): ?>
        <ul class="sg-tags">
            <?php foreach ($tagCloud as $name => $count): ?>
            <li><a href="/tags/<?= esc(rawurlencode((string) $name), 'attr') ?>">#<?= esc((string) $name) ?> <small><?= (int) $count ?></small></a></li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
    </div>
</section>
<?php endif; ?>

<?= view('components/ad_slot', ['ads' => $homeBottomAds, 'slot' => 'home_bottom']) ?>

<?= $this->endSection() ?>
