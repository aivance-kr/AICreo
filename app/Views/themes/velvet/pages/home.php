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
    <article class="vl-lead<?= $leadThumb ? '' : ' vl-lead--noimage' ?>">
        <?php if ($leadThumb): ?>
        <a class="vl-lead__figure" href="<?= esc($postUrl($lead)) ?>" tabindex="-1" aria-hidden="true"><img src="<?= esc($leadThumb, 'attr') ?>" alt=""></a>
        <?php endif; ?>
        <div class="vl-lead__panel">
            <p class="vl-kicker"><?= esc($label($lead)) ?></p>
            <h2><a href="<?= esc($postUrl($lead)) ?>"><?= esc($lead['title']) ?></a></h2>
            <p class="vl-lead__deck"><?= esc(post_excerpt($lead['content'], 140)) ?></p>
            <p class="vl-lead__meta">
                <strong><?= esc($author($lead)) ?></strong>
                <time datetime="<?= esc($lead['created_at']) ?>"><?= esc($day($lead)) ?></time>
                <span><?= esc(lang('Site.readingTime', [(string) post_read_minutes($lead['content'])])) ?></span>
                <a class="vl-lead__read" href="<?= esc($postUrl($lead)) ?>" aria-label="<?= esc(lang('Site.velvetRead') . ' — ' . $lead['title'], 'attr') ?>"><?= esc(lang('Site.velvetRead')) ?> →</a>
            </p>
        </div>
    </article>
<?php else: ?>
    <p class="vl-empty"><?= esc(lang('Site.noPublicPosts')) ?></p>
<?php endif; ?>

<?= view('components/ad_slot', ['ads' => $homeTopAds, 'slot' => 'home_top']) ?>

<?php if ($duo !== []): ?>
<div class="vl-section"><h2><?= esc(lang('Site.velvetDuo')) ?></h2><p><?= esc(lang('Site.velvetDuoSub')) ?></p></div>
<div class="vl-duo">
    <?php foreach ($duo as $post): ?>
    <?php $thumb = \App\Models\PostModel::extractThumbnail($post['content']); ?>
    <article<?= $thumb ? '' : ' class="vl-duo--noimage"' ?>>
        <?php if ($thumb): ?><a class="vl-duo__figure" href="<?= esc($postUrl($post)) ?>" tabindex="-1" aria-hidden="true"><img src="<?= esc($thumb, 'attr') ?>" alt="" loading="lazy"></a><?php endif; ?>
        <p class="vl-kicker"><?= esc($label($post)) ?></p>
        <h3><a href="<?= esc($postUrl($post)) ?>"><?= esc($post['title']) ?></a></h3>
        <p class="vl-duo__excerpt"><?= esc(post_excerpt($post['content'], 110)) ?></p>
        <p class="vl-meta"><strong><?= esc($author($post)) ?></strong><time datetime="<?= esc($post['created_at']) ?>"><?= esc($day($post)) ?></time><span><?= esc(lang('Site.readingTime', [(string) post_read_minutes($post['content'])])) ?></span></p>
    </article>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if ($index !== [] || $showSearch): ?>
<div class="vl-section" id="vl-search">
    <h2><?= esc(lang('Site.velvetIndex')) ?> <span><?= esc(lang('Site.velvetIndexAccent')) ?></span></h2>
    <?php if ($showSearch): ?>
    <?= view('components/search_form', ['keyword' => '']) ?>
    <?php endif; ?>
</div>
<?php endif; ?>
<?php if ($index !== []): ?>
<ol class="vl-index">
    <?php foreach ($index as $i => $post): ?>
    <li>
        <a href="<?= esc($postUrl($post)) ?>">
            <span class="vl-index__no" aria-hidden="true"><?= sprintf('%02d', $i + 1) ?></span>
            <span class="vl-index__body">
                <span class="vl-index__cat"><?= esc($label($post)) ?></span>
                <span class="vl-index__title"><?= esc($post['title']) ?></span>
                <span class="vl-index__excerpt"><?= esc(post_excerpt($post['content'], 90)) ?></span>
            </span>
            <span class="vl-index__leader" aria-hidden="true"></span>
            <span class="vl-index__when"><time datetime="<?= esc($post['created_at']) ?>"><?= esc($day($post)) ?></time><span><?= esc(lang('Site.readingTime', [(string) post_read_minutes($post['content'])])) ?></span></span>
        </a>
    </li>
    <?php endforeach; ?>
</ol>
<?php endif; ?>

<?= view('components/ad_slot', ['ads' => $homeFeedAds, 'slot' => 'feed']) ?>

<?php if ($books !== []): ?>
<div class="vl-section">
    <h2><?= esc(lang('Site.velvetShelf')) ?> <span><?= esc(lang('Site.velvetShelfAccent')) ?></span></h2>
    <p><?= esc(count($seriesList) > $shelfSize ? lang('Site.velvetShelfSubMore', [(string) count($seriesList), (string) $shelfSize]) : lang('Site.velvetShelfSub')) ?></p>
</div>
<div class="vl-shelf">
    <?php foreach ($books as $i => $series): ?>
    <a class="vl-book vl-book--<?= $tones[$i % count($tones)] ?>" href="/series/<?= esc($series['slug'], 'attr') ?>">
        <span class="vl-vinyl vl-vinyl--disk" aria-hidden="true"></span>
        <span class="vl-book__no"><?= esc(lang('Site.velvetShelfNo', [chr(65 + $i % 2) . ' · ' . sprintf('%02d', $i + 1)])) ?></span>
        <span class="vl-book__title"><?= esc($series['title']) ?></span>
        <?php if (! empty($series['description'])): ?><span class="vl-book__desc"><?= esc($series['description']) ?></span><?php endif; ?>
        <span class="vl-book__meta"><?= esc(lang('Site.velvetBookMeta', [(string) (int) $series['post_count'], substr((string) $series['last_post_at'], 0, 10)])) ?></span>
        <span class="vl-book__go"><span><?= esc(lang('Site.velvetOpenBook')) ?> →</span></span>
    </a>
    <?php endforeach; ?>
</div>
<div class="vl-shelf-foot">
    <p><?= esc(lang('Site.velvetShelfFoot')) ?></p>
    <a class="vl-pill" href="/series"><?= esc(lang('Site.velvetAllSeries')) ?> →</a>
</div>
<?php endif; ?>

<?php if (! empty($recentComments)): ?>
<div class="vl-section">
    <h2><?= esc(lang('Site.velvetTalk')) ?> <span><?= esc(lang('Site.velvetTalkAccent')) ?></span></h2>
    <p><?= esc(lang('Site.velvetTalkSub')) ?></p>
</div>
<ul class="vl-talk">
    <?php foreach ($recentComments as $comment): ?>
    <li>
        <a href="<?= esc('/board/' . $comment['board_slug'] . '/' . (int) $comment['post_id'] . '#comments', 'attr') ?>">
            <span class="vl-talk__text"><?= esc(post_excerpt((string) $comment['content'], 80)) ?></span>
            <span class="vl-talk__meta"><strong><?= esc($comment['user_nickname'] ?? mask_name($comment['author_name'] ?? '')) ?></strong> · <?= esc($comment['post_title']) ?></span>
            <time class="vl-talk__when" datetime="<?= esc($comment['created_at'], 'attr') ?>"><?= esc(substr((string) $comment['created_at'], 0, 10)) ?></time>
        </a>
    </li>
    <?php endforeach; ?>
</ul>
<?php endif; ?>

<?php if (! empty($popularPosts) || ! empty($tagCloud)): ?>
<section class="vl-band">
    <?php if (! empty($popularPosts)): ?>
    <div>
        <h2><?= esc(lang('Site.popularPosts')) ?></h2>
        <p class="vl-band__sub"><?= esc(lang('Site.velvetPopularSub')) ?></p>
        <ol class="vl-rank">
            <?php foreach ($popularPosts as $i => $post): ?>
            <li><a href="<?= esc($postUrl($post)) ?>"><span aria-hidden="true"><?= $i + 1 ?></span><span><?= esc($post['title']) ?></span></a></li>
            <?php endforeach; ?>
        </ol>
    </div>
    <?php endif; ?>
    <div class="vl-profile">
        <p class="vl-profile__who"><?= esc($siteName) ?></p>
        <?php if (! empty($settings['site_desc'])): ?><p class="vl-profile__desc"><?= esc($settings['site_desc']) ?></p><?php endif; ?>
        <?php if (! empty($tagCloud)): ?>
        <ul class="vl-tags">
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
