<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\BoardModel;
use App\Models\PostModel;
use App\Models\SettingModel;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\FeatureTestCase;

/**
 * 게시판 목록의 좌우 이동 버튼(한 쪽씩)은 목록 뷰를 덮어쓰는 테마에서도 보여야 한다.
 *
 * @internal
 */
final class BoardPaginationTest extends FeatureTestCase
{
    protected function tearDown(): void
    {
        parent::tearDown();

        cache()->clean();
        $this->resetServices();
    }

    #[DataProvider('provideMiddlePageHasPreviousAndNextButtons')]
    public function testMiddlePageHasPreviousAndNextButtons(string $theme): void
    {
        (new SettingModel())->saveSettings(['active_theme' => $theme]);
        $this->resetServices();
        $this->mockSession();

        $board = (new BoardModel())->getBySlug('notice');
        $count = (int) $board['posts_per_page'] * 2 + 1;

        for ($i = 0; $i < $count; $i++) {
            (new PostModel())->insert(['board_id' => $board['id'], 'title' => '글 ' . $i, 'content' => '<p>본문</p>', 'author_name' => '관리자']);
        }

        $body = $this->get('/board/notice?page=2')->getBody();

        $this->assertMatchesRegularExpression('#href="\?page=1"[^>]*rel="prev"#', $body);
        $this->assertMatchesRegularExpression('#href="\?page=3"[^>]*rel="next"#', $body);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function provideMiddlePageHasPreviousAndNextButtons(): iterable
    {
        return ['core' => ['ilgan'], 'seoga' => ['seoga'], 'velvet' => ['velvet'], 'nocturne' => ['nocturne'], 'ilgan-noel' => ['ilgan-noel'], 'chacha' => ['chacha']];
    }
}
