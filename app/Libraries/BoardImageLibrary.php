<?php

declare(strict_types=1);

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * 게시판에서 올라온 이미지(글 첨부 + 에디터 본문 삽입)·본문 동영상 목록·삭제.
 *
 * 에디터 본문 이미지는 DB 기록이 없어 `uploads/board/images/` 폴더를 직접 훑는다.
 * 첨부 이미지는 같은 폴더에 있고 `post_files` 행이 있으므로 원래 파일명·글 번호를 붙인다.
 */
final class BoardImageLibrary
{
    public const BASE_DIR    = 'uploads/board/images';
    private const EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp', VideoFile::EXTENSION];

    /**
     * @var BaseConnection<mixed, mixed>
     */
    private readonly BaseConnection $db;

    /**
     * @param BaseConnection<mixed, mixed>|null $db
     */
    public function __construct(?BaseConnection $db = null, private readonly ?ImageUsage $usage = null)
    {
        $this->db = $db ?? Database::connect();
    }

    /**
     * 최신 파일 순으로 한 페이지
     *
     * @return array{items: list<array{file_path: string, name: string, post_id: int|null, mtime: int}>, total: int}
     */
    public function paginate(int $limit, int $offset): array
    {
        $files = $this->scan();
        $page  = array_slice($files, $offset, $limit);

        $attachments = [];
        if ($page !== []) {
            $rows = $this->db->table('post_files')
                ->select('file_path, original_name, post_id')
                ->whereIn('file_path', array_column($page, 'file_path'))
                ->get()->getResultArray();

            foreach ($rows as $row) {
                $attachments[$row['file_path']] = $row;
            }
        }

        $items = array_map(static function (array $f) use ($attachments): array {
            $att = $attachments[$f['file_path']] ?? null;

            return [
                'file_path' => $f['file_path'],
                'name'      => $att !== null ? (string) $att['original_name'] : basename($f['file_path']),
                'post_id'   => $att !== null ? (int) $att['post_id'] : null,
                'mtime'     => $f['mtime'],
            ];
        }, $page);

        return ['items' => $items, 'total' => count($files)];
    }

    /**
     * 사용 중이 아니면 파일·썸네일·남은 첨부 행을 지운다.
     *
     * @return array{deleted: bool, error?: string, usages?: list<string>}
     */
    public function delete(string $relativePath): array
    {
        $path = $this->normalize($relativePath);
        if ($path === null) {
            return ['deleted' => false, 'error' => '삭제할 수 없는 경로입니다.'];
        }

        $usages = ($this->usage ?? new ImageUsage($this->db))->find($path);
        if ($usages !== []) {
            return ['deleted' => false, 'error' => '사용 중인 파일이라 삭제할 수 없습니다.', 'usages' => $usages];
        }

        if (! UploadFile::remove($path)) {
            return ['deleted' => false, 'error' => '파일을 삭제하지 못했습니다. 서버의 업로드 폴더 권한을 확인해 주세요.'];
        }
        // 글이 이미 없어진 첨부 행만 남아 있을 수 있다 (사용 중이 아님이 확인됨)
        $this->db->table('post_files')->where('file_path', $path)->delete();

        return ['deleted' => true];
    }

    /**
     * 게시판 이미지 폴더 안의 실제 이미지·동영상 파일이면 상대 경로, 아니면 null
     */
    public function normalize(string $relativePath): ?string
    {
        $path = ltrim(str_replace('\\', '/', $relativePath), '/');
        if (! str_starts_with($path, self::BASE_DIR . '/') || str_contains($path, '..') || Thumbnail::isThumbPath($path)) {
            return null;
        }
        if (! in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::EXTENSIONS, true)) {
            return null;
        }

        $base = realpath(FCPATH . self::BASE_DIR);
        $real = realpath(FCPATH . $path);
        if ($base === false || $real === false || ! is_file($real) || ! str_starts_with($real, $base . DIRECTORY_SEPARATOR)) {
            return null;
        }

        return $path;
    }

    /**
     * @return list<array{file_path: string, mtime: int}>
     */
    private function scan(): array
    {
        $base = FCPATH . self::BASE_DIR;
        if (! is_dir($base)) {
            return [];
        }

        $files    = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if (! $file->isFile()) {
                continue;
            }
            $relative = self::BASE_DIR . '/' . str_replace('\\', '/', substr($file->getPathname(), strlen($base) + 1));
            if (Thumbnail::isThumbPath($relative) || ! in_array(strtolower($file->getExtension()), self::EXTENSIONS, true)) {
                continue;
            }
            $files[] = ['file_path' => $relative, 'mtime' => $file->getMTime()];
        }

        usort($files, static fn (array $a, array $b): int => [$b['mtime'], $b['file_path']] <=> [$a['mtime'], $a['file_path']]);

        return $files;
    }
}
