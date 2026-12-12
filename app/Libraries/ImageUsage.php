<?php

declare(strict_types=1);

namespace App\Libraries;

use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\BaseConnection;
use Config\Database;

/**
 * 업로드 이미지가 어디에서 쓰이는지 찾는다 (삭제 전 확인용).
 *
 * 본문 HTML 은 `uploads/...` 상대 경로 문자열이 들어 있는지로 판단하므로
 * `/uploads/...`, `https://도메인/uploads/...` 등 어떤 주소 형태든 잡힌다. 썸네일 주소도 함께 본다.
 * 휴지통(소프트 삭제)에 있는 글·페이지도 복원될 수 있으므로 사용 중으로 본다.
 */
final class ImageUsage
{
    /**
     * @var BaseConnection<mixed, mixed>
     */
    private readonly BaseConnection $db;

    /**
     * @param BaseConnection<mixed, mixed>|null $db
     */
    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    /**
     * @return list<string> 사용처 설명 목록. 비어 있으면 사용되지 않는 이미지
     */
    public function find(string $relativePath): array
    {
        $path = ltrim($relativePath, '/');
        if ($path === '') {
            return [];
        }
        // 에디터 본문에는 표시용 사본(display/) 주소가 들어간다
        $needles = [$path, Thumbnail::pathFor($path), Thumbnail::displayPathFor($path)];

        return [
            ...$this->posts($needles),
            ...$this->attachments($path),
            ...$this->pages($needles),
            ...$this->exact('banners', 'image_path', $path, '배너'),
            ...$this->popups($needles, $path),
            ...$this->settings($needles),
            ...$this->contains('signatures', 'content', $needles, '서명'),
            ...$this->contains('ads', 'code', $needles, '광고'),
        ];
    }

    /**
     * @param list<string> $needles
     *
     * @return list<string>
     */
    private function posts(array $needles): array
    {
        $rows = $this->likeAny($this->db->table('posts')->select('id, deleted_at'), ['content', 'signature'], $needles)
            ->orderBy('id')->get()->getResultArray();

        return array_map(static fn (array $r): string => "글 #{$r['id']} 본문" . ($r['deleted_at'] !== null ? ' (휴지통)' : ''), $rows);
    }

    /**
     * 게시글 첨부. 글이 남아 있는(휴지통 포함) 첨부만 사용 중으로 본다.
     *
     * @return list<string>
     */
    private function attachments(string $path): array
    {
        $rows = $this->db->table('post_files pf')
            ->select('p.id, p.deleted_at')
            ->join('posts p', 'p.id = pf.post_id')
            ->where('pf.file_path', $path)
            ->orderBy('p.id')->get()->getResultArray();

        return array_map(static fn (array $r): string => "글 #{$r['id']} 첨부" . ($r['deleted_at'] !== null ? ' (휴지통)' : ''), $rows);
    }

    /**
     * @param list<string> $needles
     *
     * @return list<string>
     */
    private function pages(array $needles): array
    {
        $rows = $this->likeAny($this->db->table('pages')->select('id, deleted_at'), ['content', 'og_image'], $needles)
            ->orderBy('id')->get()->getResultArray();

        return array_map(static fn (array $r): string => "페이지 #{$r['id']}" . ($r['deleted_at'] !== null ? ' (휴지통)' : ''), $rows);
    }

    /**
     * @param list<string> $needles
     *
     * @return list<string>
     */
    private function popups(array $needles, string $path): array
    {
        $rows = $this->likeAny($this->db->table('popups')->select('id'), ['content'], $needles)
            ->orWhere('image_path', $path)
            ->orderBy('id')->get()->getResultArray();

        return array_map(static fn (array $r): string => "팝업 #{$r['id']}", $rows);
    }

    /**
     * @param list<string> $needles
     *
     * @return list<string>
     */
    private function settings(array $needles): array
    {
        $rows = $this->likeAny($this->db->table('settings')->select('key'), ['value'], $needles)
            ->orderBy('key')->get()->getResultArray();

        return array_map(static fn (array $r): string => "사이트 설정 ({$r['key']})", $rows);
    }

    /**
     * @return list<string>
     */
    private function exact(string $table, string $column, string $path, string $label): array
    {
        $rows = $this->db->table($table)->select('id')->where($column, $path)->orderBy('id')->get()->getResultArray();

        return array_map(static fn (array $r): string => "{$label} #{$r['id']}", $rows);
    }

    /**
     * @param list<string> $needles
     *
     * @return list<string>
     */
    private function contains(string $table, string $column, array $needles, string $label): array
    {
        $rows = $this->likeAny($this->db->table($table)->select('id'), [$column], $needles)
            ->orderBy('id')->get()->getResultArray();

        return array_map(static fn (array $r): string => "{$label} #{$r['id']}", $rows);
    }

    /**
     * 컬럼 중 하나라도 경로 문자열을 포함하는 행 (LIKE 와일드카드는 빌더가 이스케이프)
     *
     * @template TDb of BaseConnection
     *
     * @param BaseBuilder<TDb> $builder
     * @param list<string>     $columns
     * @param list<string>     $needles
     *
     * @return BaseBuilder<TDb>
     */
    private function likeAny(BaseBuilder $builder, array $columns, array $needles): BaseBuilder
    {
        $builder->groupStart();

        foreach ($columns as $column) {
            foreach ($needles as $needle) {
                $builder->orLike($column, $needle);
            }
        }

        return $builder->groupEnd();
    }
}
