<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * 문의 폼 스팸 판정 — 시간 함정(서명한 렌더 시각) + 내용 휴리스틱.
 * 사유 코드를 돌려주면 스팸이다. 호출자는 성공처럼 응답하고 버린다.
 */
final class InquirySpamGuard
{
    public const TOKEN_FIELD = 'form_ts';

    /**
     * 렌더 후 이 시간(초)보다 빨리 제출하면 봇이다
     */
    private const MIN_SECONDS = 3;

    /**
     * 외국인 정상 문의 오차단을 막기 위해 신호가 이만큼 겹쳐야 버린다
     */
    private const MIN_SIGNALS = 3;

    private const RANDOM_TOKEN = '/^[A-Za-z0-9]{12,}$/';

    public function __construct(private readonly string $key)
    {
    }

    public static function fromConfig(): self
    {
        $key = config('Encryption')->key;

        // encryption.key 가 없는 서버에서도 서명이 위조되지 않도록 DB 비밀번호에서 파생한다
        if ($key === '') {
            $db  = config('Database');
            $key = hash('sha256', 'inquiry|' . ($db->{$db->defaultGroup}['password'] ?? '') . '|' . ROOTPATH);
        }

        return new self($key);
    }

    public function token(?int $now = null): string
    {
        $time = (string) ($now ?? time());

        return $time . '.' . $this->sign($time);
    }

    /**
     * @param array<string, mixed> $input name·subject·message·phone
     *
     * @return string|null no_token|bad_token|too_fast|heuristic:N, 정상이면 null
     */
    public function check(array $input, string $token, ?int $now = null): ?string
    {
        if ($token === '') {
            return 'no_token';
        }

        [$time, $signature] = explode('.', $token, 2) + [1 => ''];
        if (! ctype_digit($time) || ! hash_equals($this->sign($time), $signature)) {
            return 'bad_token';
        }

        if (($now ?? time()) - (int) $time < self::MIN_SECONDS) {
            return 'too_fast';
        }

        $signals = $this->signals($input);

        return $signals >= self::MIN_SIGNALS ? 'heuristic:' . $signals : null;
    }

    private function sign(string $time): string
    {
        return hash_hmac('sha256', 'inquiry-form|' . $time, $this->key);
    }

    /**
     * @param array<string, mixed> $input
     */
    private function signals(array $input): int
    {
        $value = static fn (string $key): string => is_string($input[$key] ?? null) ? trim($input[$key]) : '';

        $name    = $value('name');
        $subject = $value('subject');
        $message = $value('message');
        $phone   = $value('phone');

        return (int) (preg_match(self::RANDOM_TOKEN, $name) === 1)
            + (int) (preg_match(self::RANDOM_TOKEN, $subject) === 1 || preg_match(self::RANDOM_TOKEN, $message) === 1)
            + (int) ($phone !== '' && ! $this->isKoreanPhone($phone))
            + (int) (preg_match('/[\p{Hangul}\s]/u', $name . $subject . $message) !== 1);
    }

    private function isKoreanPhone(string $phone): bool
    {
        $digits = (string) preg_replace('/[\s().\-]/', '', $phone);
        // +82 10… 와 +82 (0)10… 은 국내 표기(010…)로 맞춘다
        $digits = (string) preg_replace('/^\+820?/', '0', $digits);

        // 휴대폰·지역·인터넷 전화(0…) 또는 대표번호(15xx·16xx·18xx)
        return preg_match('/^(0[1-9]\d{7,10}|1[568]\d{6})$/', $digits) === 1;
    }
}
