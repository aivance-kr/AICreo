<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\BoardModel;
use App\Models\PageModel;
use App\Models\PopupModel;
use App\Models\PostModel;
use App\Models\SignatureModel;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\AdminTestCase;

/**
 * 위지윅 폼이 저장된 본문을 그대로 에디터에 넘기는지 확인한다.
 *
 * @internal
 */
final class EditorFormTest extends AdminTestCase
{
    private const CONTENT = '<pre class="language-php"><code>&lt;?php echo "hi"; &lt;/textarea&gt;</code></pre><p>끝</p>';

    #[DataProvider('provideForms')]
    public function testEditFormKeepsStoredContent(string $form): void
    {
        $body = $this->withSession($this->adminSession)->get($this->createAndGetUrl($form))->getBody();

        $this->assertSame(self::CONTENT, $this->textareaValue($body));
    }

    #[DataProvider('provideForms')]
    public function testFormKeepsContentAfterValidationError(string $form): void
    {
        $typed   = str_replace('끝', '다시 입력', self::CONTENT);
        $session = $this->adminSession + ['_ci_old_input' => ['get' => [], 'post' => ['content' => $typed]]];

        $body = $this->withSession($session)->get($this->createAndGetUrl($form))->getBody();

        $this->assertSame($typed, $this->textareaValue($body));
    }

    #[DataProvider('provideForms')]
    public function testEditorStoresRootRelativeUrls(string $form): void
    {
        $body = $this->withSession($this->adminSession)->get($this->createAndGetUrl($form))->getBody();

        // 상대 경로로 저장하면 주소 깊이가 다른 화면에서 이미지가 깨진다
        $this->assertStringContainsString('relative_urls: false', $body);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideForms(): iterable
    {
        yield 'board' => ['board'];

        yield 'page' => ['page'];

        yield 'popup' => ['popup'];

        yield 'signature' => ['signature'];
    }

    private function createAndGetUrl(string $form): string
    {
        return match ($form) {
            'board' => 'board/notice/' . (new PostModel())->insert([
                'board_id' => (int) (new BoardModel())->getBySlug('notice')['id'],
                'title'    => '코드 글', 'content' => self::CONTENT, 'author_name' => '관리자', 'user_id' => 1,
            ]) . '/edit',
            'page' => 'admin/pages/' . (new PageModel())->insert([
                'slug' => 'editor-form', 'title' => '코드 페이지', 'content' => self::CONTENT,
            ]) . '/edit',
            'popup' => 'admin/popups/' . (new PopupModel())->insert([
                'title' => '코드 팝업', 'content' => self::CONTENT, 'show_scope' => 'all', 'priority' => 0, 'is_active' => 1,
            ]) . '/edit',
            default => 'admin/settings/signatures?edit=' . (new SignatureModel())->insert([
                'user_id' => 1, 'name' => '코드 서명', 'content' => self::CONTENT,
            ]),
        };
    }

    private function textareaValue(string $body): string
    {
        $this->assertSame(1, preg_match('/<textarea name="content"[^>]*>(.*?)<\/textarea>/s', $body, $match));

        // 브라우저가 textarea 값을 읽는 것처럼 엔티티를 한 번만 푼다
        return html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
