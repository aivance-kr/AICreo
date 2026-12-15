<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<?php
$postUrl = static fn (array $p): string => '/board/' . $p['board_slug'] . '/' . $p['id'];
$day     = static fn (array $p): string => substr((string) $p['created_at'], 0, 10);
$read    = static fn (array $p): string => lang('Site.readingTime', [(string) post_read_minutes($p['content'])]);

$lead   = $latestBlogPosts[0] ?? null;
$tracks = array_slice($latestBlogPosts, 1, 6);

$seriesList = array_slice($homeSeries ?? [], 0, 8);
$sides      = ['A' => [], 'B' => []];
foreach ($seriesList as $i => $series) {
    $sides[$i % 2 === 0 ? 'A' : 'B'][] = $series;
}
$spineColors = ['#6e2438', '#c99a3f', '#47253a', '#a86a2c', '#8a3550', '#5b3a52'];
?>

<div class="vl-view">
<?php if ($lead !== null): ?>
    <?php $leadThumb = \App\Models\PostModel::extractThumbnail($lead['content']); ?>
    <div class="vl-lead<?= $leadThumb ? '' : ' vl-lead--noimage' ?>">
        <div>
            <p class="vl-kicker"><?= esc(lang('Site.velvetLeadKicker')) ?></p>
            <h2><a href="<?= esc($postUrl($lead)) ?>"><?= esc($lead['title']) ?></a></h2>
            <p><?= esc(post_excerpt($lead['content'], 140)) ?></p>
            <p class="vl-meta"><?= esc($day($lead)) ?> · <?= esc($read($lead)) ?><?php if ((int) ($lead['like_count'] ?? 0) > 0): ?> · <?= esc(lang('Site.velvetLikesN', [(string) (int) $lead['like_count']])) ?><?php endif; ?></p>
            <p style="margin-top:18px"><a class="vl-read-btn" href="<?= esc($postUrl($lead)) ?>"><?= esc(lang('Site.velvetReadSlow')) ?></a></p>
        </div>
        <?php if ($leadThumb): ?>
        <figure>
            <div class="vl-mat-frame"><img class="vl-lead-img" src="<?= esc($leadThumb, 'attr') ?>" alt="" loading="lazy"></div>
        </figure>
        <?php endif; ?>
    </div>
<?php else: ?>
    <p class="vl-empty-box"><?= esc(lang('Site.noPublicPosts')) ?></p>
<?php endif; ?>

    <?= view('components/ad_slot', ['ads' => $homeTopAds, 'slot' => 'home_top']) ?>

    <?php if ($tracks !== []): ?>
    <section aria-label="<?= esc(lang('Site.velvetTracklistLabel'), 'attr') ?>">
        <div class="vl-sec-head">
            <h2><?= esc(lang('Site.velvetTracklistLabel')) ?></h2><span class="vl-en">tracklist</span>
            <a class="vl-more" href="/board/<?= esc($lead['board_slug'] ?? '', 'attr') ?>"><?= esc(lang('Site.velvetAllPosts')) ?></a>
        </div>
        <ol class="vl-tracklist">
            <?php foreach ($tracks as $i => $post): ?>
            <li>
                <a class="vl-track" href="<?= esc($postUrl($post)) ?>">
                    <span class="vl-no"><?= sprintf('%02d', $i + 1) ?></span>
                    <span class="vl-t-main"><span class="vl-t-title"><?= esc($post['title']) ?></span><span class="vl-t-sub"><?= esc(post_excerpt($post['content'], 70)) ?> · <?= esc($day($post)) ?></span></span>
                    <span class="vl-leader" aria-hidden="true"></span>
                    <span class="vl-t-time"><?= esc($read($post)) ?></span>
                </a>
            </li>
            <?php endforeach; ?>
        </ol>
    </section>
    <?php endif; ?>

    <?= view('components/ad_slot', ['ads' => $homeFeedAds, 'slot' => 'feed']) ?>

    <?php if ($seriesList !== []): ?>
    <section aria-label="<?= esc(lang('Site.velvetShelfTitle'), 'attr') ?>">
        <div class="vl-sec-head">
            <h2><?= esc(lang('Site.velvetShelfTitle')) ?></h2><span class="vl-en">the shelf, two sides</span>
            <a class="vl-more" href="/series"><?= esc(lang('Site.velvetAllSeries')) ?> →</a>
        </div>
        <div class="vl-sides">
            <?php foreach ($sides as $side => $items): ?>
                <?php if ($items === []) { continue; } ?>
            <div class="vl-side">
                <h3>Side <?= $side ?></h3>
                <p class="vl-side-sub"><?= esc(lang('Site.velvetSide' . $side . 'Text')) ?></p>
                <div class="vl-spines">
                    <?php foreach ($items as $series): ?>
                    <a class="vl-spine" href="/series/<?= esc($series['slug'], 'attr') ?>" style="--spine-c:<?= $spineColors[array_search($series, $seriesList, true) % count($spineColors)] ?>">
                        <span class="vl-disc" aria-hidden="true"></span>
                        <span><span class="vl-s-name"><?= esc($series['title']) ?></span><?php if (! empty($series['description'])): ?><span class="vl-s-desc"><?= esc($series['description']) ?></span><?php endif; ?></span>
                        <span class="vl-s-count"><?= esc(lang('Site.velvetPostCount', [(string) (int) $series['post_count']])) ?></span>
                    </a>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </section>
    <?php endif; ?>

    <?php if (! empty($popularPosts) || ! empty($recentComments) || ! empty($tagCloud)): ?>
    <div class="vl-home-cols">
        <?php if (! empty($popularPosts)): ?>
        <section aria-label="<?= esc(lang('Site.velvetPopularTitle'), 'attr') ?>">
            <div class="vl-sec-head"><h2><?= esc(lang('Site.velvetPopularTitle')) ?></h2><span class="vl-en">most played</span></div>
            <ol class="vl-rank">
                <?php foreach ($popularPosts as $i => $post): ?>
                <li><span class="vl-r-no"><?= $i + 1 ?></span><a href="<?= esc($postUrl($post)) ?>"><?= esc($post['title']) ?></a><?php if (isset($post['views'])): ?><span class="vl-r-views"><?= esc(lang('Site.velvetViewsN', [number_format((int) $post['views'])])) ?></span><?php endif; ?></li>
                <?php endforeach; ?>
            </ol>
        </section>
        <?php endif; ?>
        <?php if (! empty($recentComments) || ! empty($tagCloud)): ?>
        <section aria-label="<?= esc(lang('Site.velvetRecentComments'), 'attr') ?>">
            <?php if (! empty($recentComments)): ?>
            <div class="vl-sec-head"><h2><?= esc(lang('Site.velvetRecentComments')) ?></h2><span class="vl-en">voices</span></div>
            <ul class="vl-recent-comments">
                <?php foreach ($recentComments as $comment): ?>
                <li><b><?= esc($comment['user_nickname'] ?? mask_name($comment['author_name'] ?? '')) ?></b> · “<a href="<?= esc('/board/' . $comment['board_slug'] . '/' . (int) $comment['post_id'] . '#comments', 'attr') ?>"><?= esc(post_excerpt((string) $comment['content'], 80)) ?></a>”<span class="vl-on"><?= esc($comment['post_title']) ?> · <?= esc(substr((string) $comment['created_at'], 0, 10)) ?></span></li>
                <?php endforeach; ?>
            </ul>
            <?php endif; ?>
            <?php if (! empty($tagCloud)): ?>
            <div class="vl-tag-cloud">
                <?php foreach ($tagCloud as $name => $count): ?>
                <a href="/tags/<?= esc(rawurlencode((string) $name), 'attr') ?>">#<?= esc((string) $name) ?></a>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </section>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <?= view('components/ad_slot', ['ads' => $homeBottomAds, 'slot' => 'home_bottom']) ?>
</div>

<?= $this->endSection() ?>
