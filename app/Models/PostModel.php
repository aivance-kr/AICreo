<?php

namespace App\Models;

use App\Libraries\Seo\LocaleCache;
use App\Libraries\Seo\SitemapCache;
use CodeIgniter\Model;
use Config\I18n;
use DateTimeImmutable;

class PostModel extends Model
{
    public const MAX_TAGS                   = 10;
    public const MAX_TAG_LENGTH             = 30;
    private const RELATED_CACHE_VERSION_KEY = 'related_posts_version';
    private const RELATED_CACHE_TTL         = 3600;
    private const RELATED_POOL_SIZE         = 200;

    /**
     * 글 언어의 게시판 이름 번역(bt 조인 필요), 없으면 기본 이름
     */
    private const BOARD_NAME_SQL = "COALESCE(NULLIF(bt.name, ''), boards.name)";

    /**
     * 언어 필터 없이(전체) 캐시할 때 키 접미어
     */
    private const ALL_LOCALES = 'all';

    private const TAG_COUNTS_CACHE_KEY = 'public_tag_counts';
    private const TAG_COUNTS_CACHE_TTL = 3600;

    /**
     * 목록용 공감수·댓글수(활성 댓글만) 서브쿼리
     */
    private const COUNT_SUBQUERIES = '(SELECT COUNT(*) FROM post_likes WHERE post_likes.post_id = posts.id) AS like_count, '
        . '(SELECT COUNT(*) FROM post_comments WHERE post_comments.post_id = posts.id AND post_comments.is_active = 1 AND post_comments.deleted_at IS NULL) AS comment_count';

    /**
     * "많이 본 글" 기간 키 → 표시명. all 은 누적 조회수.
     */
    public const POPULAR_PERIODS = ['all' => '전체', '7d' => '7일', '30d' => '30일'];

    private const ARCHIVE_CACHE_KEY = 'archive_counts';
    private const ARCHIVE_CACHE_TTL = 3600;
    private const POPULAR_DAYS      = ['7d' => 7, '30d' => 30];
    private const POPULAR_CACHE_TTL = 600;

    protected $table          = 'posts';
    protected $primaryKey     = 'id';
    protected $useTimestamps  = true;
    protected $useSoftDeletes = true;
    protected $allowedFields  = [
        'board_id', 'category_id', 'user_id', 'title', 'content', 'signature', 'tags', 'meta_desc',
        'author_name', 'author_password',
        'is_notice', 'is_secret', 'is_active', 'publish_at', 'newsletter_enqueued_at', 'ip_address',
        'views', 'wp_post_id', 'created_at', 'updated_at', 'locale', 'translation_group_id',
    ];
    protected $afterInsert = ['clearSeoCache', 'clearRelatedCache', 'clearTagCountsCache', 'clearArchiveCache', 'enqueueNewsletter'];
    protected $afterUpdate = ['clearSeoCache', 'clearSeriesCache', 'clearRelatedCache', 'clearTagCountsCache', 'clearArchiveCache', 'enqueueNewsletter'];
    protected $afterDelete = ['clearSeoCache', 'clearSeriesCache', 'clearRelatedCache', 'clearTagCountsCache', 'clearArchiveCache'];

    /**
     * sitemap.xml 용 공개 글 목록 — 비밀글·비활성 게시판 제외.
     * (소프트삭제 글은 모델이 자동 제외)
     *
     * @return list<array{id:int,updated_at:string|null,locale:string,translation_group_id:int|null,board_slug:string}>
     */
    public function getPublicForSitemap(?string $locale = null): array
    {
        $builder = $this->select('posts.id, posts.updated_at, posts.locale, posts.translation_group_id, boards.slug AS board_slug')
            ->join('boards', 'boards.id = posts.board_id', 'inner')
            ->where('posts.is_secret', 0)
            ->where('posts.is_active', 1)
            ->where('boards.is_active', 1)
            ->where('boards.read_permission', 'guest');
        $this->filterLocale($builder, $locale);

        /** @var list<array{id:int,updated_at:string|null,locale:string,translation_group_id:int|null,board_slug:string}> $rows */
        $rows = $builder->orderBy('posts.id', 'DESC')->findAll();

        return $rows;
    }

    /**
     * 최신 글 먼저 — 화면에 찍히는 날짜(created_at) 기준, 같으면 나중에 등록한 글 먼저.
     * 예약 글은 공개될 때 created_at 이 예약 시각으로 바뀌므로 글 번호만으로 정렬하면 날짜와 어긋난다.
     */
    public function newestFirst(): static
    {
        $this->orderBy('posts.created_at', 'DESC')->orderBy('posts.id', 'DESC');

        return $this;
    }

    /**
     * 블로그 메인에 표시할 공개 최신 글을 반환한다.
     *
     * @return list<array<string, mixed>>
     */
    public function getLatestPublic(int $limit, ?string $locale = null, ?int $categoryId = null, int $excludeId = 0): array
    {
        $builder = $this->select('posts.*, ' . self::BOARD_NAME_SQL . ' AS board_name, boards.slug AS board_slug, users.nickname AS user_nickname, board_categories.name AS category_name', false)
            ->join('boards', 'boards.id = posts.board_id', 'inner')
            ->join('board_translations bt', 'bt.board_id = boards.id AND bt.locale = posts.locale', 'left')
            ->join('board_categories', 'board_categories.id = posts.category_id AND board_categories.is_active = 1 AND board_categories.board_id = posts.board_id', 'left')
            ->join('users', 'users.id = posts.user_id', 'left')
            ->where('posts.is_secret', 0)
            ->where('posts.is_active', 1)
            ->where('boards.is_active', 1)
            ->where('boards.read_permission', 'guest');
        $this->filterLocale($builder, $locale);

        // 같은 분류 글만(차차 테마 "함께 읽을 글") — 꺼진 분류는 위 join 에서 빠지므로 이름으로 확인
        if ($categoryId !== null) {
            $builder->where('posts.category_id', $categoryId)->where('board_categories.id IS NOT NULL', null, false);
        }
        if ($excludeId > 0) {
            $builder->where('posts.id !=', $excludeId);
        }

        return $builder->newestFirst()->findAll($limit);
    }

    /**
     * 공개 글 중 많이 본 글 — getLatestPublic 과 같은 공개 조건.
     * all 은 posts.views 누적, 7d/30d 는 page_visits 의 해당 글 주소 방문 수 기준이다.
     * 모르는 기간 값은 all 로 취급한다.
     *
     * @return list<array<string, mixed>> 기간 집계일 때는 visit_count 가 함께 담긴다
     */
    public function getPopular(string $period, int $limit, ?string $locale = null): array
    {
        $builder = $this->select('posts.*, ' . self::BOARD_NAME_SQL . ' AS board_name, boards.slug AS board_slug', false)
            ->join('boards', 'boards.id = posts.board_id', 'inner')
            ->join('board_translations bt', 'bt.board_id = boards.id AND bt.locale = posts.locale', 'left')
            ->where('posts.is_secret', 0)
            ->where('posts.is_active', 1)
            ->where('boards.is_active', 1)
            ->where('boards.read_permission', 'guest');
        $this->filterLocale($builder, $locale);

        $days = self::POPULAR_DAYS[$period] ?? null;

        if ($days === null) {
            return $builder->orderBy('posts.views', 'DESC')->orderBy('posts.id', 'DESC')->findAll($limit);
        }

        $since = date('Y-m-d 00:00:00', strtotime("-{$days} days"));

        return $builder->select('COUNT(v.id) AS visit_count', false)
            ->join(
                'page_visits v',
                "v.uri = CONCAT('/board/', boards.slug, '/', posts.id) AND v.created_at >= " . $this->db->escape($since),
                'inner',
            )
            ->groupBy('posts.id, boards.name, boards.slug')
            ->orderBy('visit_count', 'DESC')
            ->orderBy('posts.id', 'DESC')
            ->findAll($limit);
    }

    /**
     * getPopular 결과를 캐시한다(10분). 글 수정 시 무효화하지 않고 TTL 만료에 맡긴다.
     *
     * @return list<array<string, mixed>>
     */
    public function getPopularCached(string $period, int $limit, ?string $locale = null): array
    {
        $period = isset(self::POPULAR_PERIODS[$period]) ? $period : 'all';

        return cache()->remember(
            "popular_posts_{$period}_{$limit}_" . ($locale ?? self::ALL_LOCALES),
            self::POPULAR_CACHE_TTL,
            fn (): array => $this->getPopular($period, $limit, $locale),
        );
    }

    /**
     * 공개 글의 연·월별 글 수(최신 월 먼저) — getLatestPublic 과 같은 공개 조건.
     * 캐시하고 글 저장·삭제 때 clearArchiveCache 로 무효화한다.
     *
     * @return list<array{year: int, month: int, count: int}>
     */
    public function getArchiveCounts(?string $locale = null): array
    {
        return cache()->remember(
            self::localeCacheKey(self::ARCHIVE_CACHE_KEY, $locale),
            self::ARCHIVE_CACHE_TTL,
            fn (): array => array_map(
                static fn (array $r): array => ['year' => (int) $r['y'], 'month' => (int) $r['m'], 'count' => (int) $r['cnt']],
                $this->archiveRows($locale),
            ),
        );
    }

    /**
     * @return list<array<string, mixed>> y(연)·m(월)·cnt(글 수), 최신 월 먼저
     */
    private function archiveRows(?string $locale): array
    {
        $builder = $this->select('YEAR(posts.created_at) AS y, MONTH(posts.created_at) AS m, COUNT(*) AS cnt', false)
            ->join('boards', 'boards.id = posts.board_id', 'inner')
            ->where('posts.is_secret', 0)
            ->where('posts.is_active', 1)
            ->where('boards.is_active', 1)
            ->where('boards.read_permission', 'guest');
        $this->filterLocale($builder, $locale);

        return $builder->groupBy('y, m')->orderBy('y', 'DESC')->orderBy('m', 'DESC')->findAll();
    }

    /**
     * 해당 연·월에 작성된 공개 글(최신순) — getLatestPublic 과 같은 공개 조건.
     *
     * @return array{posts: list<array<string, mixed>>, total: int}
     */
    public function getArchivePosts(int $year, int $month, int $page, int $perPage, ?string $locale = null): array
    {
        $from = sprintf('%04d-%02d-01 00:00:00', $year, $month);
        $to   = date('Y-m-d H:i:s', (int) strtotime($from . ' +1 month'));

        $builder = $this->select('posts.*, ' . self::BOARD_NAME_SQL . ' AS board_name, boards.slug AS board_slug', false)
            ->join('boards', 'boards.id = posts.board_id', 'inner')
            ->join('board_translations bt', 'bt.board_id = boards.id AND bt.locale = posts.locale', 'left')
            ->where('posts.is_secret', 0)
            ->where('posts.is_active', 1)
            ->where('boards.is_active', 1)
            ->where('boards.read_permission', 'guest')
            ->where('posts.created_at >=', $from)
            ->where('posts.created_at <', $to);
        $this->filterLocale($builder, $locale);

        $total = (clone $builder)->countAllResults(false);
        $posts = $builder->newestFirst()->findAll($perPage, ($page - 1) * $perPage);

        return ['posts' => $posts, 'total' => $total];
    }

    /**
     * OG 이미지를 만들 수 있는 공개 글(제목만) — 비밀글·비활성·비공개 게시판 글은 null.
     *
     * @return array{title: string}|null
     */
    public function getPublicOgSource(int $postId): ?array
    {
        $row = $this->select('posts.title')
            ->join('boards', 'boards.id = posts.board_id', 'inner')
            ->where('posts.id', $postId)
            ->where('posts.is_secret', 0)
            ->where('posts.is_active', 1)
            ->where('boards.is_active', 1)
            ->where('boards.read_permission', 'guest')
            ->first();

        return $row === null ? null : ['title' => (string) $row['title']];
    }

    /**
     * 사이트 전체 공개 글 검색 (제목·본문) — getLatestPublic 과 같은 공개 조건을 적용한다.
     *
     * @return array{posts: list<array<string, mixed>>, total: int}
     */
    public function searchPublic(string $keyword, int $page, int $perPage, ?string $locale = null): array
    {
        $builder = $this->select('posts.*, ' . self::BOARD_NAME_SQL . ' AS board_name, boards.slug AS board_slug, users.nickname AS user_nickname', false)
            ->join('boards', 'boards.id = posts.board_id', 'inner')
            ->join('board_translations bt', 'bt.board_id = boards.id AND bt.locale = posts.locale', 'left')
            ->join('users', 'users.id = posts.user_id', 'left')
            ->where('posts.is_secret', 0)
            ->where('posts.is_active', 1)
            ->where('boards.is_active', 1)
            ->where('boards.read_permission', 'guest')
            ->groupStart()
            ->like('posts.title', $keyword)
            ->orLike('posts.content', $keyword)
            ->groupEnd();
        $this->filterLocale($builder, $locale);

        $total = (clone $builder)->countAllResults(false);
        $posts = $builder->newestFirst()->findAll($perPage, ($page - 1) * $perPage);

        return ['posts' => $posts, 'total' => $total];
    }

    /**
     * 공개 글의 태그별 글 수 — getLatestPublic 과 같은 공개 조건. 많은 순, 같으면 이름순.
     * 대소문자만 다른 태그는 하나로 합친다(먼저 나온 표기를 쓴다). 결과는 캐시하고 글 변경 때 무효화한다.
     *
     * @return array<string, int> 태그 => 글 수
     */
    public function getPublicTagCounts(?string $locale = null): array
    {
        return cache()->remember(self::localeCacheKey(self::TAG_COUNTS_CACHE_KEY, $locale), self::TAG_COUNTS_CACHE_TTL, function () use ($locale): array {
            $builder = $this->select('posts.tags')
                ->join('boards', 'boards.id = posts.board_id', 'inner')
                ->where('posts.is_secret', 0)
                ->where('posts.is_active', 1)
                ->where('boards.is_active', 1)
                ->where('boards.read_permission', 'guest')
                ->where('posts.tags IS NOT NULL');
            $this->filterLocale($builder, $locale);
            $rows = $builder->orderBy('posts.id', 'DESC')->findAll();

            $names  = [];
            $counts = [];

            foreach ($rows as $row) {
                foreach (self::splitTags($row['tags']) as $tag) {
                    $key = mb_strtolower($tag);
                    $names[$key] ??= $tag;
                    $counts[$key] = ($counts[$key] ?? 0) + 1;
                }
            }

            $result = [];

            foreach ($counts as $key => $count) {
                $result[$names[$key]] = $count;
            }
            uksort($result, static fn (string $a, string $b): int => $result[$b] <=> $result[$a] ?: strcmp($a, $b));

            return $result;
        });
    }

    /**
     * 사이드바 태그 클라우드용 상위 N개 태그.
     *
     * @return array<string, int> 태그 => 글 수
     */
    public function getTagCloud(int $limit, ?string $locale = null): array
    {
        return array_slice($this->getPublicTagCounts($locale), 0, $limit, true);
    }

    /**
     * 사이트 전체 공개 글 중 해당 태그를 가진 글 — getLatestPublic 과 같은 공개 조건.
     *
     * @return array{posts: list<array<string, mixed>>, total: int}
     */
    public function searchPublicByTag(string $tag, int $page, int $perPage, ?string $locale = null): array
    {
        $builder = $this->select('posts.*, ' . self::BOARD_NAME_SQL . ' AS board_name, boards.slug AS board_slug, users.nickname AS user_nickname', false)
            ->join('boards', 'boards.id = posts.board_id', 'inner')
            ->join('board_translations bt', 'bt.board_id = boards.id AND bt.locale = posts.locale', 'left')
            ->join('users', 'users.id = posts.user_id', 'left')
            ->where('posts.is_secret', 0)
            ->where('posts.is_active', 1)
            ->where('boards.is_active', 1)
            ->where('boards.read_permission', 'guest')
            ->where('FIND_IN_SET(' . $this->db->escape($tag) . ', posts.tags) >', 0, false);
        $this->filterLocale($builder, $locale);

        $total = (clone $builder)->countAllResults(false);
        $posts = $builder->newestFirst()->findAll($perPage, ($page - 1) * $perPage);

        return ['posts' => $posts, 'total' => $total];
    }

    /**
     * 상세 하단 "이어 읽을 글" — 같은 태그·카테고리·비슷한 제목을 가진 다른 공개 글.
     * 관련도 점수가 높은 글이 먼저, 같으면 최신 글이 먼저. 공개 조건은 getLatestPublic 과 같다.
     * 결과는 캐시하고 글 저장·삭제 때 clearRelatedCache 로 무효화한다.
     *
     * @return list<array{id: int, title: string, board_slug: string, thumb: string|null}>
     */
    public function getRelated(int $postId, int $limit = 5): array
    {
        $version = cache()->get(self::RELATED_CACHE_VERSION_KEY) ?? '0';

        return cache()->remember(
            "related_posts_{$version}_{$postId}_{$limit}",
            self::RELATED_CACHE_TTL,
            fn (): array => $this->queryRelated($postId, $limit),
        );
    }

    /**
     * 후보(태그·카테고리 일치 글 + 최근 글)를 점수로 매겨 상위 글을 고른다.
     * 점수: 공유 태그 1개당 3, 같은 카테고리 1, 제목 공유 글자쌍 수(최대 6). 점수가 같으면 최신 글.
     * 태그·카테고리가 없는 옛 글도 제목이 비슷하면 후보가 되어, 모든 글에 같은 최신 글만 나오지 않는다.
     *
     * @return list<array{id: int, title: string, board_slug: string, thumb: string|null}>
     */
    private function queryRelated(int $postId, int $limit): array
    {
        $current = $this->select('title, tags, category_id, locale')->find($postId);
        if ($current === null) {
            return [];
        }

        $currentTags  = array_map('mb_strtolower', self::splitTags($current['tags']));
        $currentGrams = self::titleGrams((string) $current['title']);

        $matches = [];

        foreach (self::splitTags($current['tags']) as $tag) {
            $matches[] = 'FIND_IN_SET(' . $this->db->escape($tag) . ', posts.tags) > 0';
        }
        if ($current['category_id'] !== null) {
            $matches[] = 'posts.category_id = ' . (int) $current['category_id'];
        }

        $candidates = [];

        foreach ($matches === [] ? [null] : [implode(' OR ', $matches), null] as $condition) {
            $builder = $this->select('posts.id, posts.title, posts.tags, posts.category_id, posts.content, board_categories.name AS category_name, boards.slug AS board_slug, boards.name AS board_name, (SELECT COUNT(*) FROM post_likes WHERE post_likes.post_id = posts.id) AS like_count')
                ->join('boards', 'boards.id = posts.board_id', 'inner')
                ->join('board_categories', 'board_categories.id = posts.category_id', 'left')
                ->where('posts.id !=', $postId)
                ->where('posts.is_secret', 0)
                ->where('posts.is_active', 1)
                ->where('boards.is_active', 1)
                ->where('boards.read_permission', 'guest')
                ->where('posts.locale', $current['locale']);
            if ($condition !== null) {
                $builder->where('(' . $condition . ')', null, false);
            }
            /** @var list<array<string, mixed>> $found */
            $found = $builder->orderBy('posts.id', 'DESC')->findAll(self::RELATED_POOL_SIZE);

            foreach ($found as $row) {
                $candidates[(int) $row['id']] = $row;
            }
        }

        $scored = [];

        foreach ($candidates as $id => $row) {
            $score = 0;

            foreach (self::splitTags($row['tags']) as $tag) {
                if (in_array(mb_strtolower($tag), $currentTags, true)) {
                    $score += 3;
                }
            }
            if ($current['category_id'] !== null && (int) $row['category_id'] === (int) $current['category_id']) {
                $score++;
            }
            $shared = count(array_intersect_key($currentGrams, self::titleGrams((string) $row['title'])));
            if ($shared >= 2) {
                $score += min($shared, 6);
            }
            if ($score > 0) {
                $scored[] = ['id' => $id, 'score' => $score, 'row' => $row];
            }
        }

        usort($scored, static fn (array $a, array $b): int => [$b['score'], $b['id']] <=> [$a['score'], $a['id']]);
        $top = array_slice($scored, 0, $limit);
        if ($top === []) {
            return [];
        }

        $contents = array_column(
            $this->select('id, content')->whereIn('id', array_column($top, 'id'))->findAll(),
            'content',
            'id',
        );
        // 벨벳 등 카드형 관련 글이 쓰는 부가 정보(카테고리·게시판명·읽는 시간·공감)

        helper('image');

        return array_map(static function (array $item) use ($contents): array {
            $thumb = self::extractThumbnail($contents[$item['id']] ?? null);

            return [
                'id'            => $item['id'],
                'title'         => (string) $item['row']['title'],
                'board_slug'    => (string) $item['row']['board_slug'],
                'board_name'    => (string) ($item['row']['board_name'] ?? ''),
                'category_name' => (string) ($item['row']['category_name'] ?? ''),
                'like_count'    => (int) ($item['row']['like_count'] ?? 0),
                'content'       => (string) ($contents[$item['id']] ?? ''),
                'thumb'         => $thumb === null ? null : content_thumb_url($thumb),
            ];
        }, $top);
    }

    /**
     * 제목을 공백 단위 단어로 나눠 단어마다 연속 두 글자쌍을 뽑는다(조사가 붙는 한국어도 비교되도록). 키가 글자쌍인 집합.
     *
     * @return array<string, true>
     */
    private static function titleGrams(string $title): array
    {
        $grams = [];

        foreach (preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($title), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            for ($i = 0, $n = mb_strlen($word) - 1; $i < $n; $i++) {
                $grams[mb_substr($word, $i, 2)] = true;
            }
        }

        return $grams;
    }

    /**
     * 게시글 본문 HTML에서 첫 번째 이미지 src 를 추출한다 (블로그형/갤러리형 목록 썸네일용).
     */
    public static function extractThumbnail(?string $content): ?string
    {
        if ($content === null || $content === '') {
            return null;
        }

        // 워드프레스 이관 게시글 일부는 img src 속성에 따옴표가 없다 — 따옴표 유무 모두 대응.
        if (preg_match('/<img[^>]+src=(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))/i', $content, $m) !== 1) {
            return null;
        }

        return $m[1] !== '' ? $m[1] : (($m[2] ?? '') !== '' ? $m[2] : ($m[3] ?? ''));
    }

    /**
     * 입력 태그 문자열(쉼표 구분)을 정리한다 — 공백 정리·'#' 제거·중복 제거·개수/길이 제한.
     * 결과가 없으면 null.
     */
    public static function normalizeTags(?string $raw): ?string
    {
        $tags = [];

        foreach (explode(',', (string) $raw) as $part) {
            $tag = mb_substr(trim(ltrim(trim($part), '#')), 0, self::MAX_TAG_LENGTH);
            if ($tag !== '' && ! in_array(mb_strtolower($tag), array_map('mb_strtolower', $tags), true)) {
                $tags[] = $tag;
            }
        }

        return $tags === [] ? null : implode(',', array_slice($tags, 0, self::MAX_TAGS));
    }

    /**
     * 일괄 태깅용 — 글의 태그만 모델 콜백(뉴스레터 큐 적재 등) 없이 저장한다. updated_at 도 건드리지 않는다.
     * 모델 update() 를 쓰면 옛 글이 뉴스레터 발송 대상으로 올라갈 수 있다. 끝나면 clearTaggingCaches() 를 한 번 호출한다.
     */
    public function setTagsSilently(int $postId, string $tags): bool
    {
        return $this->db->table($this->table)->where('id', $postId)->update(['tags' => $tags]) === true;
    }

    /**
     * 태그가 바뀐 뒤 관련 글·태그 집계·RSS·sitemap 캐시를 한꺼번에 무효화한다.
     */
    public function clearTaggingCaches(): void
    {
        $this->clearRelatedCache([]);
        $this->clearTagCountsCache([]);
        $this->clearSeoCache([]);
    }

    /**
     * 저장된 태그 문자열을 배열로 푼다.
     *
     * @return list<string>
     */
    public static function splitTags(?string $tags): array
    {
        return $tags === null || $tags === '' ? [] : explode(',', $tags);
    }

    /**
     * 글이 공개 상태가 되면 뉴스레터 발송 큐에 올린다(글당 한 번 — 표식은 enqueuePost 가 관리).
     * 예약·숨김·비밀글·비공개 게시판 글은 공개될 때까지 대상이 아니고, 회원·비회원이 쓸 수 있는 게시판 글은 구독자에게 메일을 보내는 통로가 되지 않도록 제외한다. 실제 발송은 newsletter:send 가 한다.
     *
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    protected function enqueueNewsletter(array $data): array
    {
        $ids = array_filter((array) ($data['id'] ?? []));
        if ($ids === []) {
            return $data;
        }

        $rows = $this->db->table('posts p')->select('p.id')
            ->join('boards b', 'b.id = p.board_id')
            ->whereIn('p.id', $ids)
            ->where('p.newsletter_enqueued_at IS NULL')
            ->where('p.is_active', 1)->where('p.is_secret', 0)->where('p.deleted_at IS NULL')
            ->where('b.is_active', 1)->where('b.read_permission', 'guest')->where('b.write_permission', 'admin')
            ->get()->getResultArray();

        $subscribers = new SubscriberModel();

        foreach ($rows as $row) {
            $subscribers->enqueuePost((int) $row['id']);
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    protected function clearArchiveCache(array $data): array
    {
        self::deleteLocaleCaches(self::ARCHIVE_CACHE_KEY);

        return $data;
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    protected function clearSeoCache(array $data): array
    {
        SitemapCache::clear();
        LocaleCache::clearFeed();

        return $data;
    }

    /**
     * 글이 바뀌면 모든 글의 관련 글 캐시를 무효화한다 — 한 글의 태그·공개 여부가 다른 글들의 관련 글에 영향을 주므로
     * 글 단위가 아니라 버전 토큰을 바꿔 한꺼번에 끊는다.
     *
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    protected function clearRelatedCache(array $data): array
    {
        cache()->save(self::RELATED_CACHE_VERSION_KEY, uniqid('', true), 0);

        return $data;
    }

    /**
     * 글이 바뀌면 공개 태그 집계 캐시를 지운다.
     *
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    protected function clearTagCountsCache(array $data): array
    {
        self::deleteLocaleCaches(self::TAG_COUNTS_CACHE_KEY);

        return $data;
    }

    /**
     * 글이 바뀌면 속한 시리즈들의 내비게이션 캐시를 지운다.
     *
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    protected function clearSeriesCache(array $data): array
    {
        $ids = array_filter((array) ($data['id'] ?? []));
        if ($ids !== []) {
            $rows = $this->db->table('post_series')->select('series_id')->distinct()->whereIn('post_id', $ids)->get()->getResultArray();

            foreach ($rows as $row) {
                SeriesModel::clearCache((int) $row['series_id']);
            }
        }

        return $data;
    }

    /**
     * 공개 태그 집계·아카이브 캐시를 모든 언어분 지운다(게시판 공개 여부 변경 등 글 밖에서 바뀔 때).
     */
    public static function clearListCaches(): void
    {
        self::deleteLocaleCaches(self::TAG_COUNTS_CACHE_KEY);
        self::deleteLocaleCaches(self::ARCHIVE_CACHE_KEY);
    }

    private static function localeCacheKey(string $base, ?string $locale): string
    {
        return $base . '_' . ($locale ?? self::ALL_LOCALES);
    }

    /**
     * 언어별로 나눠 캐시한 키(전체 + 사용 언어마다)를 모두 지운다.
     */
    private static function deleteLocaleCaches(string $base): void
    {
        foreach ([null, ...config(I18n::class)->locales()] as $locale) {
            cache()->delete(self::localeCacheKey($base, $locale));
        }
    }

    /**
     * 언어 조건을 건다. $locale 이 null 이면 거르지 않는다(관리자·사이트맵).
     */
    private function filterLocale(self $builder, ?string $locale, string $column = 'posts.locale'): void
    {
        if ($locale !== null) {
            $builder->where($column, $locale);
        }
    }

    /**
     * 같은 번역 묶음의 공개 글 행(본인 포함). 비공개 게시판·비밀글·숨김 글은 뺀다. 묶음이 없으면 빈 배열.
     *
     * @return list<array{id:int,locale:string,board_slug:string}>
     */
    public function publicTranslationRows(int $postId): array
    {
        $group = $this->select('translation_group_id')->find($postId)['translation_group_id'] ?? null;

        if ($group === null) {
            return [];
        }

        $rows = $this->select('posts.id, posts.locale, boards.slug AS board_slug')
            ->join('boards', 'boards.id = posts.board_id', 'inner')
            ->where('posts.translation_group_id', $group)
            ->where('posts.is_active', 1)
            ->where('posts.is_secret', 0)
            ->where('boards.is_active', 1)
            ->where('boards.read_permission', 'guest')
            ->orderBy('posts.id')
            ->findAll();

        return array_map(static fn (array $r): array => ['id' => (int) $r['id'], 'locale' => (string) $r['locale'], 'board_slug' => (string) $r['board_slug']], $rows);
    }

    /**
     * 같은 번역 묶음의 공개 글. 언어 => 글 id. 묶음이 없으면 빈 배열.
     *
     * @return array<string, int>
     */
    public function publicTranslationsOf(int $postId): array
    {
        return array_column($this->publicTranslationRows($postId), 'id', 'locale');
    }

    /**
     * @return array{notices: list<array<string, mixed>>, posts: list<array<string, mixed>>}
     */
    public function getList(int $boardId, int $page, int $perPage, ?int $categoryId = null, ?string $locale = null, bool $includeSecret = false, ?int $viewerId = null): array
    {
        $offset = ($page - 1) * $perPage;

        $noticeBuilder = $this->select('posts.*, board_categories.name as category_name, ' . self::COUNT_SUBQUERIES)
            ->join('board_categories', 'board_categories.id = posts.category_id', 'left')
            ->where('posts.board_id', $boardId)
            ->where('posts.is_notice', 1)
            ->where('posts.is_active', 1);
        if ($categoryId !== null) {
            $noticeBuilder->where('posts.category_id', $categoryId);
        }
        $this->filterSecret($noticeBuilder, $includeSecret, $viewerId);
        $this->filterLocale($noticeBuilder, $locale);
        $notices = $noticeBuilder->newestFirst()->findAll(5);

        $postBuilder = $this->select('posts.*, users.nickname as user_nickname, board_categories.name as category_name, ' . self::COUNT_SUBQUERIES)
            ->join('users', 'users.id = posts.user_id', 'left')
            ->join('board_categories', 'board_categories.id = posts.category_id', 'left')
            ->where('posts.board_id', $boardId)
            ->where('posts.is_notice', 0)
            ->where('posts.is_active', 1);
        if ($categoryId !== null) {
            $postBuilder->where('posts.category_id', $categoryId);
        }
        $this->filterSecret($postBuilder, $includeSecret, $viewerId);
        $this->filterLocale($postBuilder, $locale);
        $posts = $postBuilder->newestFirst()->findAll($perPage, $offset);

        return ['notices' => $notices, 'posts' => $posts];
    }

    public function getTotalCount(int $boardId, ?int $categoryId = null, ?string $locale = null, bool $includeSecret = false, ?int $viewerId = null): int
    {
        $builder = $this->where('board_id', $boardId)->where('is_notice', 0)->where('is_active', 1);
        $this->filterSecret($builder, $includeSecret, $viewerId);
        if ($categoryId !== null) {
            $builder->where('category_id', $categoryId);
        }
        $this->filterLocale($builder, $locale);

        return $builder->countAllResults();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getDetail(int $id): ?array
    {
        return $this->select('posts.*, users.nickname as user_nickname, users.email as user_email, board_categories.name as category_name')
            ->join('users', 'users.id = posts.user_id', 'left')
            ->join('board_categories', 'board_categories.id = posts.category_id', 'left')
            ->find($id);
    }

    /**
     * 같은 방문자(회원 id 또는 IP 해시)는 글당 하루 한 번만 조회수를 올린다.
     * post_views 의 (글, 방문자) 행 하나가 마지막으로 센 날짜를 들고 있고, 날짜가 오늘보다 이전일 때만 갱신된다.
     * 동시 요청이 와도 INSERT ... ON DUPLICATE KEY 한 문장이라 한 번만 센다.
     *
     * @return bool 조회수를 올렸으면 true
     */
    public function incrementView(int $id, string $viewerKey): bool
    {
        $this->db->query(
            'INSERT INTO post_views (post_id, viewer_key, viewed_on) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE viewed_on = IF(viewed_on < VALUES(viewed_on), VALUES(viewed_on), viewed_on)',
            [$id, $viewerKey, date('Y-m-d')],
        );
        // 새 행이면 1, 날짜가 바뀌어 갱신됐으면 2, 오늘 이미 센 방문자면 0
        if ($this->db->affectedRows() === 0) {
            return false;
        }

        $this->db->query('UPDATE posts SET views = views + 1 WHERE id = ?', [$id]);

        return true;
    }

    /**
     * 같은 게시판의 이전 글(더 오래된 글) — 공지·비밀글·숨김글 제외. $categoryId 지정 시 그 카테고리 안에서만 찾는다.
     *
     * @return array<string, mixed>|null
     */
    public function getPrevious(int $boardId, int $postId, ?int $categoryId = null, ?string $locale = null): ?array
    {
        $builder = $this->select('id, title')
            ->where('board_id', $boardId)
            ->where('is_notice', 0)
            ->where('is_secret', 0)
            ->where('is_active', 1);
        $this->filterAdjacent($builder, $postId, '<');

        if ($categoryId !== null) {
            $builder->where('category_id', $categoryId);
        }
        $this->filterLocale($builder, $locale, 'locale');

        return $builder->orderBy('created_at', 'DESC')->orderBy('id', 'DESC')->first();
    }

    /**
     * 같은 게시판의 다음 글(더 최근 글) — 공지·비밀글·숨김글 제외. $categoryId 지정 시 그 카테고리 안에서만 찾는다.
     *
     * @return array<string, mixed>|null
     */
    public function getNext(int $boardId, int $postId, ?int $categoryId = null, ?string $locale = null): ?array
    {
        $builder = $this->select('id, title')
            ->where('board_id', $boardId)
            ->where('is_notice', 0)
            ->where('is_secret', 0)
            ->where('is_active', 1);
        $this->filterAdjacent($builder, $postId, '>');

        if ($categoryId !== null) {
            $builder->where('category_id', $categoryId);
        }
        $this->filterLocale($builder, $locale, 'locale');

        return $builder->orderBy('created_at', 'ASC')->orderBy('id', 'ASC')->first();
    }

    /**
     * 목록 순서(newestFirst)에서 기준 글보다 앞(>)이나 뒤(<)에 있는 글만 남긴다.
     *
     * @param '<'|'>' $operator
     */
    private function filterAdjacent(self $builder, int $postId, string $operator): void
    {
        $createdAt = $this->db->table($this->table)->select('created_at')->where('id', $postId)->get()->getRowArray()['created_at'] ?? null;
        if ($createdAt === null) {
            $builder->where("id {$operator}", $postId);

            return;
        }

        $builder->groupStart()
            ->where("created_at {$operator}", $createdAt)
            ->orGroupStart()
            ->where('created_at', $createdAt)
            ->where("id {$operator}", $postId)
            ->groupEnd()
            ->groupEnd();
    }

    /**
     * 노출 상태를 반전한다(관리자 숨기기/노출 토글). update() 경유로
     * afterUpdate 훅(clearSeoCache)이 정상 실행되게 한다.
     */
    public function toggleActive(int $id): void
    {
        $post = $this->find($id);
        if ($post === null) {
            return;
        }

        // 예약 글은 토글하면 즉시 공개하고 예약을 푼다
        $this->update($id, $post['publish_at'] !== null ? self::releaseChanges($post) : ['is_active' => $post['is_active'] ? 0 : 1]);
    }

    /**
     * 메타 설명 입력을 정리한다 — 줄바꿈·연속 공백을 하나로 접고 300자(컬럼 길이)로 자른다. 비면 null(= 본문 앞부분 사용).
     */
    public static function normalizeMetaDesc(?string $input): ?string
    {
        $text = mb_substr(trim((string) preg_replace('/\s+/u', ' ', (string) $input)), 0, 300);

        return $text === '' ? null : $text;
    }

    /**
     * 예약 입력(datetime-local 값)을 DB 값으로 바꾼다. 형식이 틀리거나 이미 지난 시각이면 null(= 즉시 공개).
     */
    public static function normalizePublishAt(?string $input): ?string
    {
        if ($input === null || $input === '') {
            return null;
        }

        $time = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $input);
        if ($time === false || $time->getTimestamp() <= time()) {
            return null;
        }

        return $time->format('Y-m-d H:i:00');
    }

    /**
     * 예약 글을 공개할 때의 변경값 — 예약을 비우고, 예약 시각이 지났으면 표시 날짜(created_at)를 예약 시각으로 맞춘다.
     * 예약 시각 전에 손으로 앞당겨 공개하면 표시 날짜는 그대로 둔다(미래 날짜가 찍히지 않게).
     *
     * @param array<string, mixed> $post publish_at 이 채워진 예약 글
     *
     * @return array<string, int|string|null>
     */
    public static function releaseChanges(array $post): array
    {
        $changes = ['is_active' => 1, 'publish_at' => null];
        if (strtotime((string) $post['publish_at']) <= time()) {
            $changes['created_at'] = (string) $post['publish_at'];
        }

        return $changes;
    }

    /**
     * 예약 시각이 지난 글을 공개 처리하고 예약을 비운다. 표시 날짜는 예약 시각이 된다.
     * update() 경유로 사이트맵·RSS·관련 글·시리즈 캐시 훅이 실행된다.
     *
     * @return int 공개 처리한 글 수
     */
    public function publishDue(): int
    {
        $posts = $this->select('id, publish_at')->where('publish_at IS NOT NULL')->where('publish_at <=', date('Y-m-d H:i:s'))->findAll();

        foreach ($posts as $post) {
            $this->update($post['id'], self::releaseChanges($post));
        }

        return count($posts);
    }

    /**
     * 게시물을 다른 게시판으로 일괄 이동한다. 카테고리는 게시판별이므로 비운다.
     * update() 경유로 afterUpdate 훅(clearSeoCache)이 실행된다.
     *
     * @param list<int> $ids
     */
    public function moveToBoard(array $ids, int $boardId): void
    {
        $this->update($ids, ['board_id' => $boardId, 'category_id' => null]);
    }

    /**
     * 게시물의 카테고리를 일괄 변경한다. 카테고리는 게시판별이므로 해당 게시판의 글만 바꾸고 나머지는 건너뛴다.
     * update() 경유로 afterUpdate 훅(SEO·관련 글·시리즈 캐시)이 실행된다.
     *
     * @param list<int> $ids
     *
     * @return int 변경한 글 수
     */
    public function changeCategory(array $ids, int $categoryId, int $boardId): int
    {
        $targets = array_map('intval', array_column(
            $this->select('id')->whereIn('id', $ids)->where('board_id', $boardId)->findAll(),
            'id',
        ));

        if ($targets === []) {
            return 0;
        }

        $this->update($targets, ['category_id' => $categoryId]);

        return count($targets);
    }

    /**
     * @return array{posts: list<array<string, mixed>>, total: int}
     */
    public function getAdminList(int $page, int $perPage, string $keyword = '', int $boardId = 0, int $categoryId = 0, ?string $locale = null): array
    {
        $builder = $this->select('posts.*, boards.name as board_name, boards.slug as board_slug, board_categories.name as category_name, users.nickname as user_nickname')
            ->join('boards', 'boards.id = posts.board_id', 'left')
            ->join('board_categories', 'board_categories.id = posts.category_id', 'left')
            ->join('users', 'users.id = posts.user_id', 'left');

        if ($boardId > 0) {
            $builder->where('posts.board_id', $boardId);
        }
        if ($categoryId > 0) {
            $builder->where('posts.category_id', $categoryId);
        }
        $this->filterLocale($builder, $locale);
        if ($keyword !== '') {
            $builder->groupStart()
                ->like('posts.title', $keyword)
                ->orLike('posts.author_name', $keyword)
                ->orLike('users.nickname', $keyword)
                ->groupEnd();
        }

        $total = (clone $builder)->countAllResults(false);
        $posts = $builder->newestFirst()
            ->findAll($perPage, ($page - 1) * $perPage);

        return ['posts' => $posts, 'total' => $total];
    }

    /**
     * @return array{posts: list<array<string, mixed>>, total: int}
     */
    public function search(int $boardId, string $keyword, string $type, int $page, int $perPage, ?int $categoryId = null, ?int $viewerId = null): array
    {
        $offset  = ($page - 1) * $perPage;
        $builder = $this->select('posts.*, users.nickname as user_nickname, board_categories.name as category_name, ' . self::COUNT_SUBQUERIES)
            ->join('users', 'users.id = posts.user_id', 'left')
            ->join('board_categories', 'board_categories.id = posts.category_id', 'left')
            ->where('posts.board_id', $boardId)
            ->where('posts.is_active', 1);
        $this->filterSecret($builder, false, $viewerId);

        if ($categoryId !== null) {
            $builder->where('posts.category_id', $categoryId);
        }

        if ($type === 'title') {
            $builder->like('posts.title', $keyword);
        } elseif ($type === 'tag') {
            // 태그는 쉼표 구분 저장 — 정확히 일치하는 태그만 (태그 자체에는 쉼표가 없다)
            $builder->where('FIND_IN_SET(' . $this->db->escape($keyword) . ', posts.tags) >', 0, false);
        } elseif ($type === 'content') {
            $builder->like('posts.content', $keyword);
        } else {
            $builder->groupStart()
                ->like('posts.title', $keyword)
                ->orLike('posts.content', $keyword)
                ->groupEnd();
        }

        $total = (clone $builder)->countAllResults(false);
        $posts = $builder->newestFirst()->findAll($perPage, $offset);

        return ['posts' => $posts, 'total' => $total];
    }

    /**
     * 목록용 비밀글 필터 — 기본은 제외, 로그인 사용자($viewerId)는 본인 비밀글만 함께 보인다.
     */
    private function filterSecret(self $builder, bool $includeSecret, ?int $viewerId): void
    {
        if ($includeSecret) {
            return;
        }

        if ($viewerId !== null && $viewerId > 0) {
            $builder->where('(posts.is_secret = 0 OR posts.user_id = ' . $viewerId . ')', null, false);

            return;
        }

        $builder->where('posts.is_secret', 0);
    }
}
