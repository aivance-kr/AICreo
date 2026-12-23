<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\BoardModel;
use App\Models\PostModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use Tests\Support\FeatureTestCase;

/**
 * 댓글은 읽을 수 있는 글에만 달린다.
 *
 * @internal
 */
final class CommentTargetTest extends FeatureTestCase
{
    private const OWNER_ID = 990021;
    private const OTHER_ID = 990022;

    private int $boardId = 0;

    protected function setUp(): void
    {
        parent::setUp();
        cache()->clean();
        $this->createMember(self::OWNER_ID);
        $this->createMember(self::OTHER_ID);

        $boards        = new BoardModel();
        $this->boardId = (int) $boards->getBySlug('free')['id'];
        $boards->update($this->boardId, ['read_permission' => 'guest']);
    }

    public function testSecretPostAcceptsCommentsOnlyFromItsOwner(): void
    {
        $postId = $this->createPost(['is_secret' => 1]);

        $this->comment($postId, self::OTHER_ID);
        $this->dontSeeInDatabase('post_comments', ['post_id' => $postId]);

        $this->comment($postId, self::OWNER_ID);
        $this->seeInDatabase('post_comments', ['post_id' => $postId, 'user_id' => self::OWNER_ID]);
    }

    public function testHiddenPostRejectsComment(): void
    {
        $postId = $this->createPost(['is_active' => 0]);

        $this->expectException(PageNotFoundException::class);
        $this->comment($postId, self::OTHER_ID);
    }

    public function testUnknownPostRejectsComment(): void
    {
        $this->expectException(PageNotFoundException::class);
        $this->comment(99999999, self::OTHER_ID);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function createPost(array $data): int
    {
        return (int) (new PostModel())->insert($data + [
            'board_id'    => $this->boardId,
            'user_id'     => self::OWNER_ID,
            'title'       => '댓글 대상 글',
            'content'     => '본문',
            'author_name' => '작성자',
            'is_active'   => 1,
        ]);
    }

    private function comment(int $postId, int $userId): void
    {
        $this->withSession(['user_id' => (string) $userId, 'user_nickname' => '회원', 'user_role' => 'member', 'session_version' => 0])
            ->post("board/free/{$postId}/comment", ['content' => '댓글']);
    }
}
