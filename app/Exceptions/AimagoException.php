<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * aimago 호출 실패. HTTP 상태와 aimago 에러 코드를 담는다 (연결 실패는 상태 0, 코드 CONNECTION_FAILED).
 */
final class AimagoException extends RuntimeException
{
    public const CONNECTION_FAILED = 'CONNECTION_FAILED';
    public const INVALID_RESPONSE  = 'INVALID_RESPONSE';

    public function __construct(
        private readonly int $httpStatus,
        private readonly string $errorCode,
        string $message,
    ) {
        parent::__construct($message);
    }

    public static function connection(string $reason): self
    {
        return new self(0, self::CONNECTION_FAILED, 'aimago 연결 실패: ' . $reason);
    }

    public function httpStatusCode(): int
    {
        return $this->httpStatus;
    }

    public function errorCode(): string
    {
        return $this->errorCode;
    }

    public function isBusy(): bool
    {
        return $this->httpStatus === 503;
    }
}
