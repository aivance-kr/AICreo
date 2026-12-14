<?php
/**
 * 시안 순서대로 쌓는 사이드바. 내용이 없는 구역은 그리지 않는다.
 *
 * @var list<string>                                                                $parts        ad | notice | series | popular | tags | archive | search
 * @var list<array<string, mixed>>                                                  $sidebarAds
 * @var list<array<string, mixed>>                                                  $popularPosts
 * @var string                                                                      $popularPeriod
 * @var array<string, int>                                                          $tagCloud
 * @var list<array{year: int, month: int, count: int}>                              $archiveCounts
 * @var list<array<string, mixed>>                                                  $seriesNavs
 */
foreach ($parts as $part):
    if ($part === 'ad'): ?>
<?= view('themes/default/components/ad_unit', ['ads' => $sidebarAds ?? [], 'slot' => 'sidebar']) ?>
    <?php elseif ($part === 'notice'): ?>
<section class="ix-notice">
    <span class="ix-notice__kicker"><?= esc(lang('Site.noelNoticeKicker')) ?></span>
    <h2><?= esc(lang('Site.noelNoticeTitle', [(string) ($settings['site_name'] ?? '')])) ?></h2>
    <p><?= esc(lang('Site.noelNoticeBody')) ?></p>
</section>
    <?php elseif ($part === 'series'): ?>
        <?php foreach ($seriesNavs ?? [] as $nav):
            $others = [];
            foreach ($nav['posts'] as $i => $p) {
                if ($i + 1 !== $nav['current']) {
                    $others[] = $p;
                }
            }
            if ($others === []) {
                continue;
            } ?>
<section class="ix-side">
    <h2><?= esc(lang('Site.noelSeriesOthers')) ?> <span aria-hidden="true">SERIES</span></h2>
    <ol class="ix-rank ix-rank--dot">
        <?php foreach ($others as $p): ?>
        <li><a href="/board/<?= esc($p['board_slug'], 'attr') ?>/<?= (int) $p['id'] ?>"><?= esc($p['title']) ?></a></li>
        <?php endforeach; ?>
    </ol>
</section>
        <?php endforeach; ?>
    <?php elseif ($part === 'popular' && ! empty($popularPosts)): ?>
<section class="ix-side side-popular">
    <h2><?= esc(lang('Site.popularPosts')) ?> <span aria-hidden="true">TOP 5</span></h2>
    <p class="side-popular__periods">
        <?php foreach (\App\Models\PostModel::POPULAR_PERIODS as $key => $label): ?>
        <a href="?popular=<?= esc($key) ?>"<?= ($popularPeriod ?? '7d') === $key ? ' aria-current="true"' : '' ?>><?= esc($label) ?></a>
        <?php endforeach; ?>
    </p>
    <ol class="ix-rank">
        <?php foreach ($popularPosts as $post): ?>
        <li><a href="/board/<?= esc($post['board_slug']) ?>/<?= esc($post['id']) ?>"><?= esc($post['title']) ?></a></li>
        <?php endforeach; ?>
    </ol>
</section>
    <?php elseif ($part === 'tags' && ! empty($tagCloud)): ?>
<section class="ix-side">
    <h2><?= esc(lang('Site.tags')) ?> <span aria-hidden="true">TAGS</span></h2>
    <div class="ix-tags">
        <?php foreach (array_keys($tagCloud) as $name): ?>
        <a href="/tags/<?= esc(rawurlencode((string) $name), 'attr') ?>"><?= esc((string) $name) ?></a>
        <?php endforeach; ?>
    </div>
</section>
    <?php elseif ($part === 'archive' && ! empty($archiveCounts)): ?>
<nav class="ix-side" aria-label="<?= esc(lang('Site.monthlyArchive'), 'attr') ?>">
    <details>
        <summary><?= esc(lang('Site.archive')) ?></summary>
        <ul>
            <?php foreach (array_slice($archiveCounts, 0, 12) as $row): ?>
            <li><a href="/archive/<?= (int) $row['year'] ?>/<?= sprintf('%02d', $row['month']) ?>"><?= esc(lang('Site.archiveYearMonth', [(string) (int) $row['year'], lang('Site.month' . (int) $row['month'])])) ?></a> (<?= (int) $row['count'] ?>)</li>
            <?php endforeach; ?>
        </ul>
    </details>
</nav>
    <?php elseif ($part === 'search' && ($settings['show_home_search'] ?? '1') === '1'): ?>
<div class="ix-side ix-side--search"><?= view('components/search_form', ['keyword' => '']) ?></div>
    <?php endif;
endforeach; ?>
<?php if (in_array('archive', $parts, true)): ?>
<?= widget_slot('sidebar') ?>
<?php endif; ?>
