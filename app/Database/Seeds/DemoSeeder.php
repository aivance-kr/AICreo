<?php

declare(strict_types=1);

namespace App\Database\Seeds;

use App\Libraries\OgImageGenerator;
use App\Models\BannerModel;
use App\Models\BoardCategoryModel;
use App\Models\BoardModel;
use App\Models\InquiryModel;
use App\Models\MediaModel;
use App\Models\PopupModel;
use App\Models\PostCommentModel;
use App\Models\PostModel;
use App\Models\SeriesModel;
use App\Models\SettingModel;
use App\Models\SubscriberModel;
use App\Models\UserModel;
use CodeIgniter\Database\Seeder;
use Config\Demo;
use RuntimeException;

/**
 * 데모 컨테이너의 빈 DB 에 데모 회원·관리자와 예시 콘텐츠를 넣는다. 예시 글이 이미 있으면 콘텐츠는 건너뛴다.
 *
 * 계정은 로그인할 수 없는 상태로 만들고, 아이디와 비밀번호는 개방할 때 `demo:account issue` 가 발급한다.
 * 사람 이름은 지어낸 것이고 메일 주소는 배달되지 않는 `@demo.invalid` 만 쓴다.
 */
final class DemoSeeder extends Seeder
{
    /**
     * 외부 키나 메일이 있어야 도는 기능은 화면에서도 내린다.
     */
    private const array SETTINGS = [
        'site_name'              => 'AICreo 데모',
        'email'                  => 'contact@demo.invalid',
        'signup_enabled'         => '0',
        'oauth_naver_enabled'    => '0',
        'oauth_kakao_enabled'    => '0',
        'oauth_google_enabled'   => '0',
        'show_footer_newsletter' => '0',
        'webhook_on_inquiry'     => '0',
        'webhook_on_comment'     => '0',
        'webhook_on_subscriber'  => '0',
    ];

    /**
     * 게시판 슬러그, 작성 계정, 제목, 본문, 태그, 며칠 전, 공지 여부.
     */
    private const array POSTS = [
        ['notice', 'demo-admin', '데모 사이트 이용 안내', '글, 페이지, 메뉴, 배너, 팝업, 미디어를 자유롭게 고쳐 볼 수 있습니다. 설정, 회원, 보안 화면은 보기만 됩니다.', '안내,데모', 1, 1],
        ['notice', 'demo-admin', '홈페이지를 새로 열었습니다', '회사 소개와 서비스 안내를 새로 정리했습니다. 궁금한 점은 문의하기에 남겨 주세요.', '안내,소식', 20, 0],
        ['notice', 'demo-admin', '연말 고객센터 운영 시간 안내', '연말에는 오전 10시부터 오후 4시까지 상담합니다.', '안내,고객센터', 9, 0],
        ['free', 'demo-admin', '홈페이지 만들기 1편: 메뉴 구성하기', '방문자가 찾는 순서대로 메뉴를 놓습니다. 메뉴는 관리자 화면에서 끌어다 순서를 바꿀 수 있습니다.', '홈페이지,메뉴', 15, 0],
        ['free', 'demo-admin', '홈페이지 만들기 2편: 첫 페이지 쓰기', '첫 문장에 무엇을 하는 회사인지 적습니다. 그다음에 연락처와 대표 서비스를 보여 줍니다.', '홈페이지,글쓰기', 12, 0],
        ['free', 'demo-admin', '홈페이지 만들기 3편: 배너와 팝업 쓰기', '배너는 오래 알릴 내용에, 팝업은 기간이 정해진 소식에 씁니다.', '홈페이지,배너', 8, 0],
        ['free', 'demo-member', '글쓰기 화면이 편하네요', '표와 이미지를 넣어 봤는데 본문에 그대로 보입니다.', '후기', 5, 0],
        ['free', 'demo-member', '모바일에서도 잘 보입니다', '휴대폰으로 게시판과 메뉴를 확인했습니다.', '후기,모바일', 3, 0],
        ['qna', 'demo-member', '배너 순서는 어디에서 바꾸나요?', '메인 상단 배너가 두 개일 때 먼저 보일 배너를 고르고 싶습니다.', '배너,질문', 2, 0],
    ];

    private const array IMAGES = [
        'uploads/banners/demo-main.png' => '필요한 기능만 골라 만드는 홈페이지',
        'uploads/media/demo-guide.png'  => '홈페이지 만들기 안내',
    ];

    public function run(): void
    {
        if (! config(Demo::class)->enabled) {
            throw new RuntimeException('데모 모드(demo.enabled)에서만 실행할 수 있습니다.');
        }

        $userIds = [];

        foreach (Demo::ACCOUNTS as $username => $profile) {
            $userIds[$username] = $this->resolveUserId($username, $profile);
        }

        model(SettingModel::class)->saveSettings(self::SETTINGS);
        service('pluginManager')->sync();

        if (model(PostModel::class)->whereIn('user_id', array_values($userIds))->countAllResults() > 0) {
            return;
        }

        $postIds = $this->seedPosts($userIds);
        $this->seedSeries(array_slice($postIds, 3, 3));
        $this->seedComments($postIds, $userIds);
        $this->seedImages();
        $this->seedVisitors();
        cache()->clean();
    }

    /**
     * @param array{label: string, nickname: string, role: string} $profile
     */
    private function resolveUserId(string $username, array $profile): int
    {
        $users = model(UserModel::class);

        /** @var array<string, mixed>|null $user */
        $user = $users->where('username', $username)->first();
        if ($user !== null) {
            return (int) $user['id'];
        }

        return (int) $users->insert([
            'username'  => $username,
            'email'     => $username . '@demo.invalid',
            'password'  => null, // 어떤 비밀번호와도 맞지 않는다
            'nickname'  => $profile['nickname'],
            'role'      => $profile['role'],
            'is_active' => 0,
        ]);
    }

    /**
     * @param array<string, int> $userIds
     *
     * @return list<int>
     */
    private function seedPosts(array $userIds): array
    {
        /** @var array<string, int|string> $boardIds */
        $boardIds   = array_column(model(BoardModel::class)->findAll(), 'id', 'slug');
        $categoryId = (int) model(BoardCategoryModel::class)->insert([
            'board_id' => $boardIds['free'], 'slug' => 'guide', 'name' => '제작 안내',
        ]);
        $postIds = [];

        foreach (self::POSTS as $index => [$slug, $username, $title, $body, $tags, $daysAgo, $isNotice]) {
            $createdAt = date('Y-m-d H:i:s', strtotime("-{$daysAgo} days"));
            $postIds[] = (int) model(PostModel::class)->insert([
                'board_id'    => $boardIds[$slug],
                'category_id' => $index >= 3 && $index <= 5 ? $categoryId : null,
                'user_id'     => $userIds[$username],
                'title'       => $title,
                'content'     => "<p>{$body}</p>",
                'tags'        => PostModel::normalizeTags($tags),
                'author_name' => Demo::ACCOUNTS[$username]['nickname'],
                'is_notice'   => $isNotice,
                'is_active'   => 1,
                'created_at'  => $createdAt,
                'updated_at'  => $createdAt,
            ]);
        }

        return $postIds;
    }

    /**
     * @param list<int> $postIds
     */
    private function seedSeries(array $postIds): void
    {
        $series   = model(SeriesModel::class);
        $seriesId = (int) $series->insert([
            'slug'        => 'website-guide',
            'title'       => '홈페이지 만들기',
            'description' => '메뉴부터 배너까지 차례로 따라 하는 안내입니다.',
            'status'      => 'completed',
        ]);
        $series->attachPosts($seriesId, $postIds);
    }

    /**
     * @param list<int>          $postIds
     * @param array<string, int> $userIds
     */
    private function seedComments(array $postIds, array $userIds): void
    {
        $comments = [
            [3, 'demo-member', '메뉴 순서를 바꿔 봤는데 바로 반영되네요.'],
            [6, 'demo-admin', '써 주셔서 고맙습니다.'],
            [8, 'demo-admin', '배너 관리에서 우선순위 숫자를 바꾸면 됩니다.'],
        ];

        foreach ($comments as [$index, $username, $content]) {
            model(PostCommentModel::class)->insert([
                'post_id'     => $postIds[$index],
                'user_id'     => $userIds[$username],
                'content'     => $content,
                'author_name' => Demo::ACCOUNTS[$username]['nickname'],
                'is_active'   => 1,
                'is_pending'  => 0,
            ]);
        }
    }

    /**
     * 예시 이미지(PNG). 폰트가 없는 환경(CI 등)에서도 시딩이 되도록 배경만 그린다.
     */
    public static function exampleImage(string $title, ?string $font): string
    {
        if ($font !== null) {
            return (new OgImageGenerator($font))->render($title, 'AICreo 데모');
        }

        $image = imagecreatetruecolor(OgImageGenerator::WIDTH, OgImageGenerator::HEIGHT);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 31, 41, 55));
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    private function seedImages(): void
    {
        $font = OgImageGenerator::findFont();
        if ($font === null) {
            log_message('warning', '한글 폰트가 없어 데모 예시 이미지를 글자 없이 만듭니다.');
        }

        foreach (self::IMAGES as $path => $title) {
            $directory = dirname(FCPATH . $path);
            if (! is_dir($directory) && ! mkdir($directory, 0755, true) && ! is_dir($directory)) {
                throw new RuntimeException("업로드 폴더를 만들 수 없습니다: {$directory}");
            }
            if (file_put_contents(FCPATH . $path, self::exampleImage($title, $font)) === false) {
                throw new RuntimeException("예시 이미지를 저장할 수 없습니다: {$path}");
            }
        }

        [$banner, $media] = array_keys(self::IMAGES);
        model(BannerModel::class)->insert([
            'image_path'  => $banner, 'alt_text' => self::IMAGES[$banner], 'link_url' => '/service',
            'link_target' => '_self', 'position' => 'main_top', 'priority' => 1, 'is_active' => 1,
        ]);
        model(MediaModel::class)->insert([
            'original_name' => 'demo-guide.png', 'stored_name' => basename($media), 'file_path' => $media,
            'file_size'     => (int) filesize(FCPATH . $media), 'mime_type' => 'image/png', 'alt' => self::IMAGES[$media],
        ]);
        model(PopupModel::class)->insert([
            'title'      => '데모 사이트입니다',
            'content'    => '<p>저장한 내용은 다른 방문자에게도 보입니다. 실제 개인정보는 넣지 마세요.</p>',
            'show_scope' => 'home_only', 'pos_x' => 40, 'pos_y' => 120, 'priority' => 1, 'is_active' => 1,
        ]);
    }

    /**
     * 문의와 구독자 예시.
     */
    private function seedVisitors(): void
    {
        $inquiries = [
            ['김가온', 'gaon', '제작 기간 문의', '페이지 다섯 개짜리 홈페이지는 얼마나 걸리나요?', 1],
            ['이다솜', 'dasom', '게시판 추가 문의', '자료실 게시판을 하나 더 만들고 싶습니다.', 0],
            ['박누리', 'nuri', '유지보수 문의', '오픈한 뒤에 내용 수정도 맡길 수 있나요?', 0],
        ];

        foreach ($inquiries as [$name, $account, $subject, $message, $isRead]) {
            model(InquiryModel::class)->insert([
                'name'    => $name, 'email' => $account . '@demo.invalid', 'phone' => '010-0000-0000',
                'subject' => $subject, 'message' => $message, 'is_read' => $isRead,
            ]);
        }

        $statuses = [
            'reader1' => SubscriberModel::STATUS_CONFIRMED,
            'reader2' => SubscriberModel::STATUS_PENDING,
            'reader3' => SubscriberModel::STATUS_UNSUBSCRIBED,
        ];

        foreach ($statuses as $account => $status) {
            model(SubscriberModel::class)->insert([
                'email'             => $account . '@demo.invalid',
                'status'            => $status,
                'confirm_token'     => bin2hex(random_bytes(32)),
                'unsubscribe_token' => bin2hex(random_bytes(32)),
                'confirmed_at'      => $status === SubscriberModel::STATUS_PENDING ? null : date('Y-m-d H:i:s'),
                'unsubscribed_at'   => $status === SubscriberModel::STATUS_UNSUBSCRIBED ? date('Y-m-d H:i:s') : null,
            ]);
        }
    }
}
