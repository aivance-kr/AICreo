<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<?php
$postUrl = static fn (array $p): string => '/board/' . $p['board_slug'] . '/' . $p['id'];
$author  = static fn (array $p): string => (string) ($p['user_nickname'] ?? mask_name($p['author_name'] ?? ''));
$day     = static fn (array $p): string => substr((string) $p['created_at'], 0, 10);
$roman   = static function (int $n): string {
    $out = '';
    foreach (['X' => 10, 'IX' => 9, 'V' => 5, 'IV' => 4, 'I' => 1] as $sym => $val) {
        while ($n >= $val) {
            $out .= $sym;
            $n   -= $val;
        }
    }

    return $out;
};

$lead   = $latestBlogPosts[0] ?? null;
$phrase = array_slice($latestBlogPosts, 1, 6);

$seriesTitles = (new \App\Models\SeriesModel())->titlesForPosts(array_map(static fn (array $p): int => (int) $p['id'], array_slice($latestBlogPosts, 0, 7)));
$label        = static fn (array $p): string => (string) ($seriesTitles[(int) $p['id']] ?? $p['category_name'] ?? $p['board_name']);

/** 홈에 보이는 시리즈 수 — 나머지는 시리즈 페이지에서 본다 */
$shelfSize  = 8;
$seriesList = $homeSeries ?? [];
$movements  = array_slice($seriesList, 0, $shelfSize);
$showSearch = ($settings['show_home_search'] ?? '1') === '1';

// 싱코페이션 그리드: 글을 세 열에 돌려 담는다 (읽는 순서는 왼쪽→오른쪽, 위→아래).
$columns = [[], [], []];
foreach ($phrase as $i => $post) {
    $columns[$i % 3][] = $post;
}
?>

<?php if ($lead !== null): ?>
    <?php $leadThumb = \App\Models\PostModel::extractThumbnail($lead['content']); ?>
    <section class="nc-lead" aria-label="<?= esc(lang('Site.seogaIndex'), 'attr') ?>">
        <article>
            <p class="nc-kicker"><?= esc($label($lead)) ?></p>
            <h2><a href="<?= esc($postUrl($lead)) ?>"><?= esc($lead['title']) ?></a></h2>
            <p class="nc-lead__excerpt"><?= esc(post_excerpt($lead['content'], 150)) ?></p>
            <p class="nc-meta">
                <strong><?= esc($author($lead)) ?></strong>
                <time datetime="<?= esc($lead['created_at']) ?>"><?= esc($day($lead)) ?></time>
                <span><?= esc(lang('Site.readingTime', [(string) post_read_minutes($lead['content'])])) ?></span>
                <a class="nc-lead__read" href="<?= esc($postUrl($lead)) ?>" aria-label="<?= esc(lang('Site.seogaRead') . ' — ' . $lead['title'], 'attr') ?>"><?= esc(lang('Site.seogaRead')) ?> →</a>
            </p>
        </article>
        <aside class="nc-lead__side" aria-hidden="true">
            <?php if ($leadThumb): ?>
            <a class="nc-lead__figure" href="<?= esc($postUrl($lead)) ?>" tabindex="-1"><img src="<?= esc($leadThumb, 'attr') ?>" alt=""></a>
            <?php else: ?>
            <svg class="nc-melody" viewBox="0 0 320 120" focusable="false">
                <g stroke="currentColor" opacity=".28">
                    <line x1="0" y1="30" x2="320" y2="30"/><line x1="0" y1="45" x2="320" y2="45"/>
                    <line x1="0" y1="60" x2="320" y2="60"/><line x1="0" y1="75" x2="320" y2="75"/>
                    <line x1="0" y1="90" x2="320" y2="90"/>
                </g>
                <polyline points="18,75 58,60 98,67 138,38 178,52 218,30 258,60 302,45" fill="none" stroke="var(--nc-ochre)" stroke-width="1.6" stroke-linejoin="round"/>
                <g fill="var(--nc-green-text)">
                    <circle cx="18" cy="75" r="5"/><circle cx="58" cy="60" r="5"/><circle cx="98" cy="67" r="5"/>
                    <circle cx="138" cy="38" r="5"/><circle cx="178" cy="52" r="5"/><circle cx="218" cy="30" r="5"/>
                    <circle cx="258" cy="60" r="5"/><circle cx="302" cy="45" r="5"/>
                </g>
            </svg>
            <?php endif; ?>
        </aside>
    </section>
<?php else: ?>
    <p class="nc-empty"><?= esc(lang('Site.noPublicPosts')) ?></p>
<?php endif; ?>

<?= view('components/ad_slot', ['ads' => $homeTopAds, 'slot' => 'home_top']) ?>

<?php if ($phrase !== [] || $showSearch): ?>
<div class="nc-staff" aria-hidden="true"></div>
<div class="nc-head" id="nc-search">
    <h2><?= esc(lang('Site.seogaIndex')) ?></h2>
    <?php if ($showSearch): ?>
    <?= view('components/search_form', ['keyword' => '']) ?>
    <?php endif; ?>
</div>
<?php endif; ?>
<?php if ($phrase !== []): ?>
<div class="nc-swing">
    <?php foreach ($columns as $column): ?>
    <div class="nc-swing__col">
        <?php foreach ($column as $post): ?>
        <article class="nc-post">
            <div class="nc-post__top"><span class="nc-cat"><?= esc($label($post)) ?></span><time class="nc-meta" datetime="<?= esc($post['created_at']) ?>"><?= esc(substr($day($post), 5)) ?></time></div>
            <h3><a href="<?= esc($postUrl($post)) ?>"><?= esc($post['title']) ?></a></h3>
            <p><?= esc(post_excerpt($post['content'], 90)) ?></p>
            <p class="nc-meta"><strong><?= esc($author($post)) ?></strong><span><?= esc(lang('Site.readingTime', [(string) post_read_minutes($post['content'])])) ?></span></p>
        </article>
        <?php endforeach; ?>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?= view('components/ad_slot', ['ads' => $homeFeedAds, 'slot' => 'feed']) ?>

<?php if ($movements !== []): ?>
<div class="nc-staff" aria-hidden="true"></div>
<div class="nc-head">
    <h2><?= esc(lang('Site.seogaShelf')) ?> <span><?= esc(lang('Site.seogaShelfAccent')) ?></span></h2>
    <p><?= esc(count($seriesList) > $shelfSize ? lang('Site.seogaShelfSubMore', [(string) count($seriesList), (string) $shelfSize]) : lang('Site.seogaShelfSub')) ?></p>
    <a class="nc-more" href="/series"><?= esc(lang('Site.seogaAllSeries')) ?> →</a>
</div>
<div class="nc-movements">
    <?php foreach ($movements as $i => $series): ?>
    <a class="nc-movement" href="/series/<?= esc($series['slug'], 'attr') ?>">
        <span class="nc-movement__no" aria-hidden="true"><?= esc($roman($i + 1)) ?></span>
        <span class="nc-movement__body">
            <span class="nc-movement__title"><?= esc($series['title']) ?></span>
            <?php if (! empty($series['description'])): ?><span class="nc-movement__desc"><?= esc($series['description']) ?></span><?php endif; ?>
        </span>
        <span class="nc-movement__count"><?= esc(lang('Site.seogaBookMeta', [(string) (int) $series['post_count'], substr((string) $series['last_post_at'], 0, 10)])) ?></span>
    </a>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if (! empty($recentComments)): ?>
<div class="nc-staff" aria-hidden="true"></div>
<div class="nc-head">
    <h2><?= esc(lang('Site.seogaTalk')) ?> <span><?= esc(lang('Site.seogaTalkAccent')) ?></span></h2>
    <p><?= esc(lang('Site.seogaTalkSub')) ?></p>
</div>
<ul class="nc-talk">
    <?php foreach ($recentComments as $comment): ?>
    <li>
        <a href="<?= esc('/board/' . $comment['board_slug'] . '/' . (int) $comment['post_id'] . '#comments', 'attr') ?>">
            <span class="nc-talk__text"><?= esc(post_excerpt((string) $comment['content'], 80)) ?></span>
            <span class="nc-talk__meta"><strong><?= esc($comment['user_nickname'] ?? mask_name($comment['author_name'] ?? '')) ?></strong> · <span class="nc-cat"><?= esc($comment['post_title']) ?></span></span>
            <time class="nc-meta" datetime="<?= esc($comment['created_at'], 'attr') ?>"><?= esc(substr((string) $comment['created_at'], 0, 10)) ?></time>
        </a>
    </li>
    <?php endforeach; ?>
</ul>
<?php endif; ?>

<?php if (! empty($popularPosts) || ! empty($tagCloud)): ?>
<div class="nc-staff" aria-hidden="true"></div>
<section class="nc-extra">
    <?php if (! empty($popularPosts)): ?>
    <div>
        <div class="nc-head"><h2><?= esc(lang('Site.popularPosts')) ?></h2><p><?= esc(lang('Site.seogaPopularSub')) ?></p></div>
        <ol class="nc-rank">
            <?php foreach ($popularPosts as $i => $post): ?>
            <li><a href="<?= esc($postUrl($post)) ?>"><span aria-hidden="true"><?= $i + 1 ?></span><span><?= esc($post['title']) ?></span></a></li>
            <?php endforeach; ?>
        </ol>
    </div>
    <?php endif; ?>
    <?php if (! empty($tagCloud)): ?>
    <div>
        <div class="nc-head"><h2><?= esc(lang('Site.tags')) ?></h2></div>
        <ul class="nc-tags">
            <?php foreach ($tagCloud as $name => $count): ?>
            <li><a href="/tags/<?= esc(rawurlencode((string) $name), 'attr') ?>">#<?= esc((string) $name) ?> <small><?= (int) $count ?></small></a></li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php endif; ?>
</section>
<?php endif; ?>

<?= view('components/ad_slot', ['ads' => $homeBottomAds, 'slot' => 'home_bottom']) ?>

<?= $this->endSection() ?>
