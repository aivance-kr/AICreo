<?= $this->extend('layouts/main') ?>
<?= $this->section('content') ?>
<?php
// 순서: 대표 글(최신 1편, 사용자 요청) → 함께 읽을 글(2편) → 최신 글 목차 → 광고 → 기록보관소 서가 → 최근 댓글. 데이터가 없으면 구역째 숨긴다.
$postUrl = static fn (array $p): string => '/board/' . $p['board_slug'] . '/' . $p['id'];
$ts      = static fn (string $at): int => (int) strtotime($at);
$dayPart = static fn (string $at): string => date('n월 j일', (int) strtotime($at)) . ' ' . lang((int) date('G', (int) strtotime($at)) < 12 ? 'Site.chachaAm' : 'Site.chachaPm');

// 맨 위 대표 글 = 가장 최신 글 1편
$lead   = $latestBlogPosts[0] ?? null;
$leadId = $lead !== null ? (int) $lead['id'] : 0;

// 함께 읽을 글: 대표 글과 같은 분류의 최근 글 우선, 모자라면 인기 글·최신 글로 채운다(대표 글·같은 글은 제외)
$pair = [];
foreach (array_merge($leadCategoryPosts ?? [], $popularPosts ?? [], $latestBlogPosts) as $candidate) {
    if ((int) $candidate['id'] !== $leadId) {
        $pair[(int) $candidate['id']] ??= $candidate;
    }
}
$pair    = array_slice(array_values($pair), 0, 2);
$shownId = array_merge([$leadId], array_map(static fn (array $p): int => (int) $p['id'], $pair));

// 최신 글 목차: 위에서 이미 보인 글은 빼고 5편
$index = array_slice(array_values(array_filter($latestBlogPosts, static fn (array $p): bool => ! in_array((int) $p['id'], $shownId, true))), 0, 5);

$ids          = array_map(static fn (array $p): int => (int) $p['id'], array_merge($lead !== null ? [$lead] : [], $pair, $index));
$seriesTitles = $ids === [] ? [] : (new \App\Models\SeriesModel())->titlesForPosts($ids);
$kicker       = static fn (array $p): string => (string) ($seriesTitles[(int) $p['id']] ?? $p['category_name'] ?? $p['board_name'] ?? '');

/** 서가에 꽂는 권 수 — 나머지는 시리즈 페이지에서 본다 */
$shelfSize = 8;
$seriesAll = $homeSeries ?? [];
$books     = array_slice($seriesAll, 0, $shelfSize);
$spines    = ['#a85414', '#4e5c2a', '#9e5f25', '#7a4a2b', '#5c6b32', '#9a5560', '#8a5a33', '#4c5a2e'];
$heights   = [238, 212, 228, 198, 222, 206, 232, 202];

$tailRule = static fn (bool $green): string => $green
    ? '<div class="cc-tail-rule cc-tail-rule--green" aria-hidden="true"><svg class="cc-tail-rule__line" viewBox="0 0 600 16" preserveAspectRatio="none"><path d="M0 7 C 120 14, 230 2, 340 9 S 520 14, 600 7" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" opacity=".6"/></svg><svg class="cc-paw-end"><use href="#cc-paw" fill="currentColor"/></svg></div>'
    : '<div class="cc-tail-rule" aria-hidden="true"><svg class="cc-tail-rule__line" viewBox="0 0 600 16" preserveAspectRatio="none"><path d="M0 10 C 110 2, 220 15, 330 8 S 520 3, 600 9" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" opacity=".65"/></svg><svg class="cc-paw-end"><use href="#cc-paw" fill="currentColor"/></svg></div>';
$listHref = isset($latestBlogPosts[0]) ? '/board/' . $latestBlogPosts[0]['board_slug'] : '';
?>

<?php if ($lead !== null): ?>
    <?php $leadThumb = empty($lead['is_secret']) ? \App\Models\PostModel::extractThumbnail($lead['content']) : null; // 비밀글은 본문 이미지도 감춘다 ?>
<article class="cc-lead<?= $leadThumb ? '' : ' cc-lead--noimage' ?>">
    <?php if ($leadThumb): ?>
    <a class="cc-lead__figure" href="<?= esc($postUrl($lead), 'attr') ?>" tabindex="-1" aria-hidden="true"><img src="<?= esc($leadThumb, 'attr') ?>" alt=""></a>
    <?php endif; ?>
    <div class="cc-lead__panel">
        <?php if ($kicker($lead) !== ''): ?><div class="cc-kicker"><?= esc($kicker($lead)) ?></div><?php endif; ?>
        <h2><a href="<?= esc($postUrl($lead), 'attr') ?>"><?= esc($lead['title']) ?></a></h2>
        <?php if (empty($lead['is_secret'])): ?><p class="cc-lead__deck"><?= esc(post_excerpt($lead['content'] ?? '', 140)) ?></p><?php endif; ?>
        <p class="cc-lead__meta">
            <time datetime="<?= esc(date('Y-m-d', $ts((string) $lead['created_at'])), 'attr') ?>"><?= esc(date('Y년 n월 j일', $ts((string) $lead['created_at']))) ?></time>
            <span><?= esc(lang('Site.readingTime', [(string) post_read_minutes($lead['content'] ?? '')])) ?></span>
            <a class="cc-btn cc-btn--primary cc-lead__read" href="<?= esc($postUrl($lead), 'attr') ?>" aria-label="<?= esc(lang('Site.chachaRead') . ' — ' . $lead['title'], 'attr') ?>"><?= esc(lang('Site.chachaRead')) ?> →</a>
        </p>
    </div>
</article>
<?= $tailRule(false) ?>
<?php endif; ?>

<?= view('components/ad_slot', ['ads' => $homeTopAds ?? [], 'slot' => 'home_top']) ?>

<?php if ($pair !== []): ?>
<section class="cc-block">
    <div class="cc-sec-head">
        <h2 class="cc-sec-title"><?= esc(lang('Site.chachaPairTitle')) ?></h2>
        <span class="cc-sec-note"><?= esc(lang('Site.chachaPairNote')) ?></span>
    </div>
    <div class="cc-pair">
        <?php foreach ($pair as $i => $post): ?>
        <article class="cc-pair-card<?= $i === 1 ? ' cc-pair-card--green' : '' ?>">
            <?php if ($kicker($post) !== ''): ?><div class="cc-kicker"><?= esc($kicker($post)) ?></div><?php endif; ?>
            <h3><a href="<?= esc($postUrl($post), 'attr') ?>"><?= esc($post['title']) ?></a></h3>
            <?php if (empty($post['is_secret'])): ?><p><?= esc(post_excerpt($post['content'] ?? '', 140)) ?></p><?php endif; ?>
            <time class="cc-meta" datetime="<?= esc(date('Y-m-d', $ts((string) $post['created_at'])), 'attr') ?>"><?= esc(date('Y년 n월 j일', $ts((string) $post['created_at']))) ?></time>
        </article>
        <?php endforeach; ?>
    </div>
</section>
<?= $tailRule(false) ?>
<?php endif; ?>

<?php if ($index !== []): ?>
<section class="cc-block cc-block--tight">
    <div class="cc-sec-head">
        <h2 class="cc-sec-title"><?= esc(lang('Site.chachaIndexTitle')) ?></h2>
        <span class="cc-sec-note"><?= esc(lang('Site.chachaIndexNote')) ?></span>
        <?php if ($listHref !== ''): ?><a class="cc-sec-more" href="<?= esc($listHref, 'attr') ?>"><?= esc(lang('Site.chachaShowAll')) ?> →</a><?php endif; ?>
    </div>
    <ol class="cc-toc">
        <?php foreach ($index as $i => $post): ?>
        <li><a href="<?= esc($postUrl($post), 'attr') ?>"><span class="cc-toc__no"><?= sprintf('%02d', $i + 1) ?></span><span class="cc-toc__t"><?= esc($post['title']) ?></span><span class="cc-toc__c"><?= esc((string) ($post['category_name'] ?? $post['board_name'] ?? '')) ?></span><time class="cc-toc__d" datetime="<?= esc(date('Y-m-d', $ts((string) $post['created_at'])), 'attr') ?>"><?= esc(date('n월 j일', $ts((string) $post['created_at']))) ?></time></a></li>
        <?php endforeach; ?>
    </ol>
    <?php $feedAd = trim(view('components/ad_slot', ['ads' => $homeFeedAds ?? [], 'slot' => 'feed'])); ?>
    <?php if ($feedAd !== ''): ?><div class="cc-ad-band"><?= $feedAd ?></div><?php endif; ?>
</section>
<?php endif; ?>

<?php if ($books !== []): ?>
<?= $tailRule(true) ?>
<section class="cc-block cc-block--tight">
    <div class="cc-sec-head">
        <h2 class="cc-sec-title"><?= esc(lang('Site.chachaShelfTitle')) ?></h2>
        <span class="cc-sec-note"><?= esc(lang('Site.chachaShelfNote')) ?></span>
    </div>
    <div class="cc-shelf">
        <?php foreach ($books as $i => $series): ?>
        <a class="cc-spine" href="/series/<?= esc($series['slug'], 'attr') ?>" style="height:<?= $heights[$i % 8] ?>px;background:<?= $spines[$i % 8] ?>">
            <?php if ($i === 0): ?><svg class="cc-sp-paw" aria-hidden="true" focusable="false"><use href="#cc-paw" fill="currentColor"/></svg><?php endif; ?>
            <span class="cc-sp-title"><?= esc($series['title']) ?></span>
            <span class="cc-sp-count"><?= esc(lang('Site.chachaEpisodes', [(string) (int) ($series['post_count'] ?? 0)])) ?></span>
        </a>
        <?php endforeach; ?>
    </div>
    <?php if (count($seriesAll) > count($books)): ?><p class="cc-shelf-caption"><?= esc(lang('Site.chachaShelfCaption', [(string) count($seriesAll), (string) count($books)])) ?></p><?php endif; ?>
</section>
<?php endif; ?>

<?php if (! empty($recentComments)): ?>
<section class="cc-block">
    <div class="cc-sec-head">
        <h2 class="cc-sec-title"><?= esc(lang('Site.chachaTalkTitle')) ?></h2>
        <span class="cc-sec-note"><?= esc(lang('Site.chachaTalkNote')) ?></span>
    </div>
    <ul class="cc-comments">
        <?php foreach (array_slice($recentComments, 0, 3) as $comment): ?>
        <li>
            <div class="cc-who"><?= esc((string) ($comment['user_nickname'] ?? mask_name($comment['author_name']))) ?> <a class="cc-on" href="/board/<?= esc($comment['board_slug'], 'attr') ?>/<?= (int) $comment['post_id'] ?>#comments">· <?= esc(mb_strimwidth((string) $comment['post_title'], 0, 26, '…')) ?></a></div>
            <p><?= esc(mb_strimwidth(trim(strip_tags((string) $comment['content'])), 0, 120, '…')) ?></p>
            <div class="cc-meta"><?= esc($dayPart((string) $comment['created_at'])) ?></div>
        </li>
        <?php endforeach; ?>
    </ul>
</section>
<?php endif; ?>

<?= view('components/ad_slot', ['ads' => $homeBottomAds ?? [], 'slot' => 'home_bottom']) ?>
<?= $this->endSection() ?>
