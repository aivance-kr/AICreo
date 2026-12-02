<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Exceptions\AimagoException;
use Closure;
use CodeIgniter\HTTP\Files\UploadedFile;
use Config\Aimago;
use Throwable;

/**
 * 업로드 이미지를 aimago 로 처리하는 공용 흐름 (미디어·배너·팝업·게시글 첨부가 함께 쓴다).
 *
 * 업로드 → 스테이징 이동 → aimago 호출(원본 정리 + 썸네일) → 저장 콜백(DB 등) → 스테이징 원본 삭제.
 * 결과 파일에는 EXIF 등 메타데이터가 남지 않는다.
 */
final class AimagoImageProcessor
{
    /**
     * aimago 로 처리하는 확장자 → 출력 포맷 (gif 는 움직임이 사라지고 svg 는 벡터라 제외)
     */
    private const FORMATS = ['jpg' => 'jpeg', 'jpeg' => 'jpeg', 'png' => 'png', 'webp' => 'webp'];

    private const MIME_BY_FORMAT = ['jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];

    /**
     * aimago 출력 한도(AIMAGO_MAX_OUTPUT_DIMENSION) — 이보다 큰 원본만 줄어든다
     */
    private const MAX_EDGE = 4000;

    public function __construct(private readonly AimagoClient $client)
    {
    }

    /**
     * 설정(aimago.apiKey)이 있을 때만 만든다. 없으면 null — 호출 쪽은 기존 GD 썸네일 방식을 쓴다.
     */
    public static function fromConfig(): ?self
    {
        $config = config(Aimago::class);

        return $config->enabled() ? new self(new AimagoClient($config)) : null;
    }

    public function supports(string $ext): bool
    {
        return isset(self::FORMATS[strtolower($ext)]);
    }

    /**
     * $relativePath(uploads/...)에 결과를 만들고 $persist(파일 크기, MIME)를 호출한 뒤 그 반환값을 돌려준다.
     * request_id 는 `{$prefix}_{저장 파일명}` — 업로드 레코드의 저장 파일명과 같아 양쪽 로그를 맞춰 본다.
     * $withDisplay 면 본문 표시용 사본(가로 1400px 이하, 화면에는 700px 로 보임, `display/`)도 만든다 (에디터 본문 이미지).
     *
     * @template T
     *
     * @param Closure(int, string): T $persist
     *
     * @return T
     *
     * @throws AimagoException
     */
    public function process(UploadedFile $file, string $relativePath, string $prefix, Closure $persist, bool $withDisplay = false): mixed
    {
        $stagingDir = $this->client->stagingPath();
        if (! is_dir($stagingDir)) {
            // aimago 는 www-data 그룹으로 읽는다
            mkdir($stagingDir, 0750, true);
        }
        // aimago 는 `..` 이 든 경로를 거절하므로 정규화한다
        $stagingDir = realpath($stagingDir) ?: $stagingDir;

        $storedName = basename($relativePath);
        $requestId  = $prefix . '_' . pathinfo($storedName, PATHINFO_FILENAME);
        $stagedPath = $stagingDir . '/' . $storedName;
        $format     = self::FORMATS[strtolower(pathinfo($storedName, PATHINFO_EXTENSION))];

        try {
            $file->move($stagingDir, $storedName);

            $data = $this->client->process([
                'request_id'  => $requestId,
                'src_path'    => $stagedPath,
                'create_dirs' => true,
                'targets'     => $this->targets($stagedPath, $relativePath, $format, $withDisplay),
            ]);

            $original = $this->findResult($data, 'original');
            if ($original === null) {
                throw new AimagoException(200, AimagoException::INVALID_RESPONSE, 'aimago 응답에 original 결과가 없습니다.');
            }

            return $persist((int) ($original['file_size'] ?? 0), self::MIME_BY_FORMAT[$format]);
        } catch (AimagoException $e) {
            log_message('error', '[Aimago] 이미지 처리 실패 request_id={id} status={status} code={code}', [
                'id'     => $requestId,
                'status' => $e->httpStatusCode(),
                'code'   => $e->errorCode(),
            ]);

            throw $e;
        } finally {
            if (is_file($stagedPath)) {
                unlink($stagedPath);
            }
        }
    }

    public static function errorMessage(AimagoException $e): string
    {
        return match ($e->errorCode()) {
            'SERVER_BUSY'        => '이미지 처리 서버가 바쁩니다. 잠시 후 다시 업로드해 주세요.',
            'IMAGE_TOO_LARGE'    => '이미지 해상도가 너무 큽니다.',
            'UNSUPPORTED_FORMAT' => '지원하지 않는 이미지 형식입니다.',
            'DECODE_FAILED'      => '손상된 이미지라 처리하지 못했습니다.',
            default              => '이미지를 처리하지 못했습니다. 다시 업로드해 주세요.',
        };
    }

    /**
     * 원본(긴 변 4000px 이하로만 줄임)과, 원본이 썸네일 크기보다 클 때만 썸네일(긴 변 400px)을 만든다.
     * 썸네일 위치는 Thumbnail::pathFor() 규칙과 같아 thumb_url() 이 그대로 찾는다.
     *
     * @return list<array<string, mixed>>
     */
    private function targets(string $stagedPath, string $relativePath, string $format, bool $withDisplay): array
    {
        $quality = $format === 'png' ? [] : ['quality' => 90];
        $targets = [[
            'key'       => 'original',
            'dest_path' => FCPATH . $relativePath,
            'mode'      => 'fit',
            'width'     => self::MAX_EDGE,
            'height'    => self::MAX_EDGE,
        ] + $quality];

        $size = $this->size($stagedPath);

        if ($withDisplay && $size[0] > Thumbnail::DISPLAY_WIDTH) {
            // 가로만 맞추고 세로는 비율대로 (원본 한도까지)
            $targets[] = [
                'key'       => 'display',
                'dest_path' => FCPATH . Thumbnail::displayPathFor($relativePath),
                'mode'      => 'fit',
                'width'     => Thumbnail::DISPLAY_WIDTH,
                'height'    => self::MAX_EDGE,
            ] + $quality;
        }

        if (max($size) > Thumbnail::MAX_EDGE) {
            $targets[] = [
                'key'       => 'thumb',
                'dest_path' => FCPATH . Thumbnail::pathFor($relativePath),
                'mode'      => 'fit',
                'width'     => Thumbnail::MAX_EDGE,
                'height'    => Thumbnail::MAX_EDGE,
            ];
        }

        return $targets;
    }

    /**
     * 헤더만 읽어 [가로, 세로]를 구한다. 읽지 못하면 사본을 만들도록 최댓값을 돌려준다 (판정은 aimago 가 한다).
     *
     * @return array{0: int, 1: int}
     */
    private function size(string $path): array
    {
        try {
            $size = getimagesize($path);
        } catch (Throwable) {
            $size = false;
        }

        return $size === false ? [PHP_INT_MAX, PHP_INT_MAX] : [$size[0], $size[1]];
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>|null
     */
    private function findResult(array $data, string $key): ?array
    {
        foreach (is_array($data['results'] ?? null) ? $data['results'] : [] as $result) {
            if (is_array($result) && ($result['key'] ?? null) === $key) {
                return $result;
            }
        }

        return null;
    }
}
