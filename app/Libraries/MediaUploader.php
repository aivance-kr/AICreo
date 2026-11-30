<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Exceptions\AimagoException;
use App\Models\MediaModel;
use CodeIgniter\HTTP\Files\UploadedFile;
use Config\Aimago;
use Throwable;

class MediaUploader
{
    private const ALLOWED  = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg'];
    private const MAX_SIZE = 5 * 1024 * 1024; // 5MB

    /**
     * aimago 로 처리하는 확장자 → 출력 포맷 (gif 는 움직임이 사라지고 svg 는 벡터라 기존 방식 유지)
     */
    private const AIMAGO_FORMATS = ['jpg' => 'jpeg', 'jpeg' => 'jpeg', 'png' => 'png', 'webp' => 'webp'];

    private const MIME_BY_FORMAT = ['jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];

    /**
     * aimago 출력 한도(AIMAGO_MAX_OUTPUT_DIMENSION) — 이보다 큰 원본만 줄어든다
     */
    private const AIMAGO_MAX_EDGE = 4000;

    private readonly MediaModel $model;
    private readonly ?AimagoClient $aimago;

    /**
     * $aimago 를 주지 않으면 설정(aimago.apiKey)이 있을 때만 만든다. 없으면 기존 GD 썸네일 방식이다.
     */
    public function __construct(?AimagoClient $aimago = null)
    {
        $this->model = new MediaModel();

        $config       = config(Aimago::class);
        $this->aimago = $aimago ?? ($config->enabled() ? new AimagoClient($config) : null);
    }

    /**
     * @return array<string, mixed>
     */
    public function upload(UploadedFile $file, string $alt = ''): array
    {
        $ext = strtolower($file->getClientExtension());

        if (! in_array($ext, self::ALLOWED, true)) {
            return ['success' => false, 'error' => '이미지 파일만 업로드 가능합니다.'];
        }
        if ($file->getSize() > self::MAX_SIZE) {
            return ['success' => false, 'error' => '파일 크기는 5MB 이하여야 합니다.'];
        }

        $subDir       = date('Y/m');
        $hex          = bin2hex(random_bytes(16));
        $storedName   = $hex . '.' . $ext;
        $relativePath = "uploads/media/{$subDir}/{$storedName}";

        if ($this->aimago !== null && isset(self::AIMAGO_FORMATS[$ext])) {
            return $this->uploadViaAimago($file, $this->aimago, $hex, $storedName, $relativePath, $alt);
        }

        $uploadPath = FCPATH . "uploads/media/{$subDir}";
        if (! is_dir($uploadPath)) {
            mkdir($uploadPath, 0755, true);
        }

        $file->move($uploadPath, $storedName);
        Thumbnail::create($relativePath);

        $id = $this->model->insert([
            'original_name' => $file->getName(),
            'stored_name'   => $storedName,
            'file_path'     => $relativePath,
            'file_size'     => $file->getSize(),
            'mime_type'     => $file->getClientMimeType(),
            'alt'           => $alt,
        ]);

        return $this->success((int) $id, $relativePath);
    }

    /**
     * 업로드 → 스테이징 이동 → aimago 처리(원본 정리 + 썸네일) → DB 저장 → 스테이징 원본 삭제.
     * EXIF 등 메타데이터는 aimago 가 결과에 남기지 않는다.
     *
     * @return array<string, mixed>
     */
    private function uploadViaAimago(UploadedFile $file, AimagoClient $aimago, string $hex, string $storedName, string $relativePath, string $alt): array
    {
        $stagingDir = $aimago->stagingPath();
        if (! is_dir($stagingDir)) {
            // aimago 는 www-data 그룹으로 읽는다
            mkdir($stagingDir, 0750, true);
        }
        // aimago 는 `..` 이 든 경로를 거절하므로 정규화한다
        $stagingDir = realpath($stagingDir) ?: $stagingDir;

        // request_id 는 업로드 레코드의 저장 파일명(stored_name)에서 만들어 양쪽 로그를 맞춰 본다
        $requestId  = 'media_' . $hex;
        $stagedPath = $stagingDir . '/' . $storedName;
        $format     = self::AIMAGO_FORMATS[strtolower($file->getClientExtension())];

        try {
            $file->move($stagingDir, $storedName);

            $data = $aimago->process([
                'request_id'  => $requestId,
                'src_path'    => $stagedPath,
                'create_dirs' => true,
                'targets'     => $this->aimagoTargets($stagedPath, $relativePath, $format),
            ]);

            $original = $this->findResult($data, 'original');
            if ($original === null) {
                throw new AimagoException(200, AimagoException::INVALID_RESPONSE, 'aimago 응답에 original 결과가 없습니다.');
            }

            $id = $this->model->insert([
                'original_name' => $file->getName(),
                'stored_name'   => $storedName,
                'file_path'     => $relativePath,
                'file_size'     => (int) ($original['file_size'] ?? $file->getSize()),
                'mime_type'     => self::MIME_BY_FORMAT[$format],
                'alt'           => $alt,
            ]);
        } catch (AimagoException $e) {
            log_message('error', '[Aimago] 미디어 처리 실패 request_id={id} status={status} code={code}', [
                'id'     => $requestId,
                'status' => $e->httpStatusCode(),
                'code'   => $e->errorCode(),
            ]);

            return ['success' => false, 'error' => $this->errorMessage($e)];
        } finally {
            if (is_file($stagedPath)) {
                unlink($stagedPath);
            }
        }

        return $this->success((int) $id, $relativePath);
    }

    /**
     * 원본(긴 변 4000px 이하로만 줄임)과, 원본이 썸네일 크기보다 클 때만 썸네일(긴 변 400px)을 만든다.
     * 썸네일 위치는 Thumbnail::pathFor() 규칙과 같아 thumb_url() 이 그대로 찾는다.
     *
     * @return list<array<string, mixed>>
     */
    private function aimagoTargets(string $stagedPath, string $relativePath, string $format): array
    {
        $quality = $format === 'png' ? [] : ['quality' => 90];
        $targets = [[
            'key'       => 'original',
            'dest_path' => FCPATH . $relativePath,
            'mode'      => 'fit',
            'width'     => self::AIMAGO_MAX_EDGE,
            'height'    => self::AIMAGO_MAX_EDGE,
        ] + $quality];

        if ($this->longEdge($stagedPath) > Thumbnail::MAX_EDGE) {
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
     * 헤더만 읽어 긴 변을 구한다. 읽지 못하면 썸네일을 만들도록 최댓값을 돌려준다 (판정은 aimago 가 한다).
     */
    private function longEdge(string $path): int
    {
        try {
            $size = getimagesize($path);
        } catch (Throwable) {
            $size = false;
        }

        return $size === false ? PHP_INT_MAX : max($size[0], $size[1]);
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

    private function errorMessage(AimagoException $e): string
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
     * @return array<string, mixed>
     */
    private function success(int $id, string $relativePath): array
    {
        return [
            'success' => true,
            'id'      => $id,
            'path'    => '/' . $relativePath,
            'url'     => base_url($relativePath),
            // TinyMCE의 images_upload_url 응답 계약을 함께 지원한다.
            'location' => base_url($relativePath),
        ];
    }
}
