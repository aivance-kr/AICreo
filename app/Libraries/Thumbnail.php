<?php

declare(strict_types=1);

namespace App\Libraries;

use GdImage;

/**
 * 업로드 이미지의 썸네일을 GD 로 만든다.
 *
 * 썸네일은 원본과 같은 폴더의 `thumbs/` 아래 같은 파일명으로 둔다.
 * 원본이 작아 줄일 이득이 없으면 만들지 않고, 보여줄 때 {@see self::resolve()} 가 원본을 돌려준다.
 */
final class Thumbnail
{
    public const MAX_EDGE = 400;
    private const DIR     = 'thumbs';

    /**
     * 본문 표시용 사본(에디터 본문 이미지)의 가로 상한 — `display/` 에 둔다. 목록용 썸네일(400px)과 별개다.
     * 화면에는 700px 로 보이게 하고(post-content.css), 파일은 그 2배로 만들어 레티나 화면에서도 선명하다.
     */
    public const DISPLAY_WIDTH = 1400;

    private const DISPLAY_DIR = 'display';

    /**
     * JPEG·WebP 저장 품질 (목록 썸네일 / 본문 표시용 사본)
     */
    private const QUALITY = 82;

    private const DISPLAY_QUALITY = 92;

    /**
     * memory_limit 이 무제한일 때의 화소 상한 (6천만 ≈ 8000×7500). 제한이 있으면 남은 메모리로 다시 계산한다.
     */
    private const MAX_PIXELS = 60_000_000;

    /**
     * GD 로 리사이즈할 수 있는 확장자 (gif 는 움직이는 이미지가 깨지고 svg 는 벡터라 제외)
     */
    private const SUPPORTED = ['jpg', 'jpeg', 'png', 'webp'];

    /**
     * 원본 상대 경로(uploads/...)에 대응하는 썸네일 상대 경로
     */
    public static function pathFor(string $relativePath): string
    {
        $dir = dirname($relativePath);

        return ($dir === '.' ? '' : $dir . '/') . self::DIR . '/' . basename($relativePath);
    }

    /**
     * 원본 상대 경로에 대응하는 본문 표시용 사본 상대 경로
     */
    public static function displayPathFor(string $relativePath): string
    {
        $dir = dirname($relativePath);

        return ($dir === '.' ? '' : $dir . '/') . self::DISPLAY_DIR . '/' . basename($relativePath);
    }

    /**
     * 본문 표시용 사본이 있으면 그 경로, 없으면(가로 700px 이하 등) 원본 경로
     */
    public static function resolveDisplay(string $relativePath): string
    {
        $display = self::displayPathFor($relativePath);

        return is_file(FCPATH . $display) ? $display : $relativePath;
    }

    /**
     * 원본에서 만든 사본(목록용 `thumbs/`, 본문 표시용 `display/`)인지 — 목록·일괄 생성·삭제 대상에서 뺄 때 쓴다.
     */
    public static function isThumbPath(string $relativePath): bool
    {
        return in_array(basename(dirname($relativePath)), [self::DIR, self::DISPLAY_DIR], true);
    }

    /**
     * 썸네일이 있으면 썸네일 경로, 없으면(작은 이미지 등) 원본 경로
     */
    public static function resolve(string $relativePath): string
    {
        $thumb = self::pathFor($relativePath);

        return is_file(FCPATH . $thumb) ? $thumb : $relativePath;
    }

    /**
     * 썸네일과 본문 표시용 사본을 지운다.
     */
    public static function remove(string $relativePath): void
    {
        foreach ([self::pathFor($relativePath), self::displayPathFor($relativePath)] as $path) {
            if (is_file(FCPATH . $path) && is_writable(dirname(FCPATH . $path))) {
                unlink(FCPATH . $path);
            }
        }
    }

    /**
     * 썸네일 폴더(없으면 원본 폴더)에 쓸 수 있는지. 웹서버 계정이 만든 폴더를 다른 계정으로 CLI 실행하면 false.
     */
    public static function canWrite(string $relativePath): bool
    {
        $dir = dirname(FCPATH . self::pathFor($relativePath));

        return is_dir($dir) ? is_writable($dir) : is_writable(dirname($dir));
    }

    public static function supports(string $relativePath): bool
    {
        return in_array(strtolower(pathinfo($relativePath, PATHINFO_EXTENSION)), self::SUPPORTED, true);
    }

    /**
     * 썸네일을 (재)생성한다.
     *
     * @return bool 썸네일을 만들었으면 true, 만들 필요가 없거나 실패했으면 false
     */
    public static function create(string $relativePath): bool
    {
        return self::createVariant($relativePath, self::pathFor($relativePath), static fn (int $w, int $h): int => max($w, $h), self::MAX_EDGE, self::QUALITY);
    }

    /**
     * 본문 표시용 사본(가로 {@see self::DISPLAY_WIDTH}px)을 (재)생성한다. 가로가 그 이하면 만들지 않는다.
     */
    public static function createDisplay(string $relativePath): bool
    {
        return self::createVariant($relativePath, self::displayPathFor($relativePath), static fn (int $w, int $h): int => $w, self::DISPLAY_WIDTH, self::DISPLAY_QUALITY);
    }

    /**
     * @param callable(int, int): int $measure 줄일 기준 길이 (긴 변 또는 가로)
     */
    private static function createVariant(string $relativePath, string $targetPath, callable $measure, int $limit, int $quality): bool
    {
        $source = FCPATH . $relativePath;
        if (! self::supports($relativePath) || ! is_file($source)) {
            return false;
        }

        // 긴 변이 기준 이하면 회전과 무관하게 줄일 필요가 없다 — 이미지를 열지 않고 끝낸다
        $info = @getimagesize($source);
        if ($info === false || max($info[0], $info[1]) <= $limit) {
            self::removeFile($targetPath);

            return false;
        }

        // 헤더만 큰 이미지(디코딩 폭탄)로 메모리가 바닥나지 않게, 지금 남은 메모리로 디코딩할 수 없는 크기면 사본을 만들지 않는다 (원본이 그대로 쓰인다)
        if (self::maxDecodablePixels() < $info[0] * $info[1]) {
            return false;
        }

        // EXIF 회전(90도)이면 가로·세로가 바뀌므로 회전한 뒤의 크기로 판단한다
        $image = self::load($source, strtolower(pathinfo($source, PATHINFO_EXTENSION)));
        if ($image === null) {
            return false;
        }

        $image  = self::applyExifOrientation($image, $source);
        $width  = imagesx($image);
        $height = imagesy($image);

        if ($measure($width, $height) <= $limit) {
            self::removeFile($targetPath);

            return false;
        }

        $ratio = $limit / $measure($width, $height);
        // imagescale 기본 보간(bilinear)은 줄인 사진이 뭉개져 보여 imagecopyresampled 로 줄인다
        $thumb = self::resample($image, max(1, (int) round($width * $ratio)), max(1, (int) round($height * $ratio)));
        if ($thumb === false) {
            return false;
        }

        $target = FCPATH . $targetPath;
        $dir    = dirname($target);
        if (is_dir($dir) ? ! is_writable($dir) : ! is_writable(dirname($dir))) {
            return false;
        }
        if (! UploadDir::ensure($dir)) {
            return false;
        }

        $saved = self::save($thumb, $target, strtolower(pathinfo($target, PATHINFO_EXTENSION)), $quality);

        // 줄인 파일이 원본보다 작지 않으면 굳이 쓰지 않는다
        if ($saved && filesize($target) >= filesize($source)) {
            unlink($target);

            return false;
        }

        return $saved;
    }

    /**
     * 지금 남은 메모리로 안전하게 디코딩할 수 있는 최대 화소 수.
     * GD 는 화소당 4바이트이고 EXIF 회전 때 사본이 하나 더 생기므로 화소당 8바이트로 잡고, 남은 메모리의 80% 만 쓴다.
     * memory_limit 이 무제한(-1)이면 {@see self::MAX_PIXELS} 가 상한이다.
     */
    private static function maxDecodablePixels(): int
    {
        $limit = trim((string) ini_get('memory_limit'));
        if ($limit === '' || $limit === '-1') {
            return self::MAX_PIXELS;
        }

        $bytes = (int) $limit;
        $bytes *= match (strtoupper(substr($limit, -1))) {
            'G'     => 1024 ** 3,
            'M'     => 1024 ** 2,
            'K'     => 1024,
            default => 1,
        };

        $free = max(0, $bytes - memory_get_usage());

        return min(self::MAX_PIXELS, intdiv((int) ($free * 0.8), 8));
    }

    /**
     * 투명도를 유지한 채 줄인다 (png·webp 알파).
     */
    private static function resample(GdImage $image, int $width, int $height): false|GdImage
    {
        $target = imagecreatetruecolor($width, $height);
        if ($target === false) {
            return false;
        }

        imagealphablending($target, false);
        imagesavealpha($target, true);
        imagefill($target, 0, 0, (int) imagecolorallocatealpha($target, 0, 0, 0, 127));

        imagecopyresampled($target, $image, 0, 0, 0, 0, $width, $height, imagesx($image), imagesy($image));

        return $target;
    }

    private static function removeFile(string $relativePath): void
    {
        $path = FCPATH . $relativePath;
        if (is_file($path) && is_writable(dirname($path))) {
            unlink($path);
        }
    }

    private static function load(string $path, string $ext): ?GdImage
    {
        $image = match ($ext) {
            'jpg', 'jpeg' => @imagecreatefromjpeg($path),
            'png'         => @imagecreatefrompng($path),
            'webp'        => @imagecreatefromwebp($path),
            default       => false,
        };

        return $image === false ? null : $image;
    }

    private static function save(GdImage $image, string $path, string $ext, int $quality): bool
    {
        if ($ext === 'png' || $ext === 'webp') {
            imagealphablending($image, false);
            imagesavealpha($image, true);
        }

        return match ($ext) {
            'png'   => imagepng($image, $path, 6),
            'webp'  => imagewebp($image, $path, $quality),
            default => imagejpeg($image, $path, $quality),
        };
    }

    /**
     * EXIF 회전값을 픽셀에 반영한다 (썸네일에는 EXIF 가 남지 않아 안 하면 눕거나 뒤집혀 보인다).
     */
    private static function applyExifOrientation(GdImage $image, string $path): GdImage
    {
        if (! function_exists('exif_read_data') || ! in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), ['jpg', 'jpeg'], true)) {
            return $image;
        }

        $exif    = @exif_read_data($path);
        $degrees = match ($exif['Orientation'] ?? 1) {
            3       => 180,
            6       => -90,
            8       => 90,
            default => 0,
        };

        if ($degrees === 0) {
            return $image;
        }

        return imagerotate($image, $degrees, 0) ?: $image;
    }
}
