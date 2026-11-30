<?php

declare(strict_types=1);

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * aimago(이미지 처리 데몬) 연동 설정. 선택 기능이며 API 키가 비어 있으면 꺼진다.
 *
 * .env 예시:
 *   aimago.apiKey      = <aimago 의 AIMAGO_TOKEN 과 같은 값>
 *   aimago.socketPath  = /run/aimago/aimago.sock   (TCP 로 붙을 때는 비워 둔다)
 *   aimago.baseURL     = http://localhost          (TCP 면 http://127.0.0.1:<포트>)
 *   aimago.stagingPath = /var/www/app/writable/aimago-staging
 */
class Aimago extends BaseConfig
{
    /**
     * X-API-Key 값. 비어 있으면 연동하지 않고 기존 GD 썸네일 방식으로 업로드한다.
     */
    public string $apiKey = '';

    /**
     * Unix socket 경로. 비우면 baseURL 로 TCP 접속한다.
     */
    public string $socketPath = '/run/aimago/aimago.sock';

    /**
     * Unix socket 을 쓸 때는 호스트가 의미 없으므로 아무 값이어도 된다.
     */
    public string $baseURL = 'http://localhost';

    /**
     * 요청 타임아웃(초) — aimago 작업 한도 30초 + 여유
     */
    public int $timeout = 35;

    /**
     * 업로드 원본을 aimago 에 넘기기 전에 두는 디렉터리 (aimago 의 AIMAGO_SRC_ROOTS 에 포함돼야 한다).
     * 비우면 writable/aimago-staging 을 쓴다.
     */
    public string $stagingPath = '';

    public function __construct()
    {
        parent::__construct();

        if ($this->stagingPath === '') {
            $this->stagingPath = WRITEPATH . 'aimago-staging';
        }
        $this->stagingPath = rtrim($this->stagingPath, '/');
    }

    public function enabled(): bool
    {
        return $this->apiKey !== '';
    }
}
