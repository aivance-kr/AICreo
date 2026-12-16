<?php

declare(strict_types=1);

use App\Libraries\InquirySpamGuard;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class InquirySpamGuardTest extends CIUnitTestCase
{
    private const NOW = 1_800_000_000;

    /**
     * 2026-12-16 실제 스팸과 같은 형태
     */
    private const SPAM = [
        'name'    => 'LfbDjrOpTvnsosnODLMkYm',
        'subject' => 'GjZqmwzBaVxGEAKOSXhxiSzm',
        'message' => 'YswtHwSuMrQpEGBo',
        'phone'   => '2631256443',
    ];

    private InquirySpamGuard $guard;

    protected function setUp(): void
    {
        parent::setUp();
        $this->guard = new InquirySpamGuard('test-key');
    }

    /**
     * @param array<string, string> $input
     */
    private function check(array $input, int $elapsed = 60): ?string
    {
        return $this->guard->check($input, $this->guard->token(self::NOW - $elapsed), self::NOW);
    }

    public function testSpamSampleIsHeuristicSpam(): void
    {
        $this->assertSame('heuristic:4', $this->check(self::SPAM));
    }

    public function testNormalKoreanAndEnglishInquiriesPass(): void
    {
        $this->assertNull($this->check(['name' => '홍길동', 'subject' => '견적 문의', 'message' => '홈페이지 제작 문의드립니다.', 'phone' => '010-1234-5678']));
        $this->assertNull($this->check(['name' => 'John Smith', 'subject' => 'Quote request', 'message' => 'I would like a quote for a website.', 'phone' => '+1 415 555 0100']));
    }

    public function testTwoSignalsAreNotEnough(): void
    {
        // 외국인이 긴 한 단어 이름에 해외 번호를 써도 본문이 문장이면 버리지 않는다
        $this->assertNull($this->check(['name' => 'Christopherson', 'subject' => 'Hello', 'message' => 'Please contact me soon.', 'phone' => '+44 20 7946 0958']));
    }

    public function testKoreanPhoneFormatsAreAccepted(): void
    {
        foreach (['010-1234-5678', '02-123-4567', '031 1234 5678', '070-1234-5678', '1588-1234', '+82 10-1234-5678', '+82 (0)10 1234 5678', '01012345678'] as $phone) {
            $this->assertSame('heuristic:3', $this->check(['phone' => $phone] + self::SPAM), $phone);
        }
    }

    public function testTimeTrap(): void
    {
        $ok = ['name' => '홍길동', 'message' => '홈페이지 제작 문의드립니다.'];

        $this->assertSame('too_fast', $this->check($ok, 2));
        $this->assertNull($this->check($ok, 3));
        $this->assertSame('no_token', $this->guard->check($ok, '', self::NOW));
        $this->assertSame('bad_token', $this->guard->check($ok, (self::NOW - 60) . '.forged', self::NOW));
        $this->assertSame('bad_token', $this->guard->check($ok, (new InquirySpamGuard('other'))->token(self::NOW - 60), self::NOW));
    }
}
