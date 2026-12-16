<?php

namespace App\Controllers\Front;

use App\Controllers\BaseController;
use App\Libraries\BrevoMailer;
use App\Libraries\InquiryForm;
use App\Libraries\InquirySpamGuard;
use App\Libraries\Seo\Alternates;
use App\Libraries\Seo\JsonLdBuilder;
use App\Libraries\SlackInquiryNotifier;
use App\Models\BoardModel;
use App\Models\InquiryFieldModel;
use App\Models\InquiryModel;
use App\Models\PageModel;
use App\Models\PostModel;
use App\Models\WebhookDeliveryModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;
use Throwable;

class PageController extends BaseController
{
    private const INQUIRY_IP_LIMIT = 5;

    private readonly PageModel $pageModel;

    public function __construct()
    {
        $this->pageModel = new PageModel();
    }

    /**
     * 슬러그 기반 동적 페이지 라우팅
     * layout 값에 따라 다른 뷰 파일 렌더링
     */
    public function show(string $slug): ResponseInterface|string
    {
        $page = $this->pageModel->getBySlug($slug, $this->request->getLocale());

        // 짧은 주소(/{게시글ID}) — 같은 슬러그의 페이지가 없을 때만 게시글로 보낸다.
        // 게시글이 다른 게시판으로 옮겨져도 깨지지 않게 301이 아닌 302를 쓴다.
        if (! $page && ctype_digit($slug)) {
            $post  = (new PostModel())->find((int) $slug);
            $board = $post ? (new BoardModel())->find($post['board_id']) : null;

            // 비공개·비밀·숨김 글은 ID 존재 여부가 드러나지 않도록 리다이렉트하지 않고 404로 둔다.
            if ($board && $board['is_active'] && $post['is_active'] && ! $post['is_secret'] && $board['read_permission'] === 'guest') {
                return redirect()->to('/board/' . $board['slug'] . '/' . $post['id']);
            }
        }

        if (! $page) {
            throw PageNotFoundException::forPageNotFound();
        }

        $viewFile = match ($page['layout']) {
            'contact' => 'pages/contact',
            'landing' => 'pages/landing',
            default   => 'pages/default',
        };

        $ld = new JsonLdBuilder();

        return $this->render($viewFile, [
            'page'          => $page + ['alternates' => Alternates::forPage((int) $page['id']), 'translatable' => true],
            'jsonLd'        => [$ld->webPage($page, locale_url($page['slug']))],
            'inquiryFields' => $page['layout'] === 'contact' ? model(InquiryFieldModel::class)->activeFields() : [],
        ]);
    }

    /**
     * 문의폼 처리
     */
    public function inquirySubmit(): ResponseInterface|string
    {
        // 허니팟: 사람 눈에 안 보이는 입력란이 채워졌으면 봇이다. 저장·알림 없이 성공처럼 돌려보낸다.
        if ((string) $this->request->getPost('website') !== '') {
            return $this->dropSpam('honeypot');
        }

        // 같은 IP 의 반복 제출(업로드·Slack·메일 폭주)을 막는다
        if (! service('throttler')->check('inquiry_ip_' . md5($this->request->getIPAddress()), self::INQUIRY_IP_LIMIT, HOUR)) {
            return redirect()->back()->withInput()->with('error', lang('Newsletter.tooManyRequests'));
        }

        $rules = [
            'name'    => 'required|max_length[100]',
            'email'   => 'required|valid_email',
            'message' => 'required|min_length[10]',
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        // 첨부 저장·DB·알림보다 먼저 판정한다
        $spam = InquirySpamGuard::fromConfig()->check(
            (array) $this->request->getPost(),
            (string) $this->request->getPost(InquirySpamGuard::TOKEN_FIELD),
        );
        if ($spam !== null) {
            return $this->dropSpam($spam);
        }

        $fields = model(InquiryFieldModel::class)->activeFields();
        $files  = [];

        foreach ($fields as $field) {
            if ($field['field_type'] === 'file') {
                $files[(int) $field['id']] = $this->request->getFile('cf_file.' . $field['id']);
            }
        }
        $input = $this->request->getPost('cf');
        $extra = (new InquiryForm())->collect($fields, is_array($input) ? $input : [], $files, InquiryForm::uploadDir());
        if ($extra['errors'] !== []) {
            return redirect()->back()->withInput()->with('errors', $extra['errors']);
        }

        $inquiryId = (int) (new InquiryModel())->insert([
            'name'       => $this->request->getPost('name'),
            'email'      => $this->request->getPost('email'),
            'phone'      => $this->request->getPost('phone'),
            'subject'    => $this->request->getPost('subject'),
            'message'    => $this->request->getPost('message'),
            'extra_data' => $extra['extra'] === [] ? null : json_encode($extra['extra'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'ip_address' => $this->request->getIPAddress(),
        ]);

        // 운영 채널 Slack 알림 (실패해도 접수에는 영향 없음)
        $extraFields = [];

        foreach ($extra['extra'] as $item) {
            $extraFields[$item['label']] = $item['value'];
        }
        SlackInquiryNotifier::fromEnv('AiCreo')->notify($inquiryId, [
            '이름'      => (string) $this->request->getPost('name'),
            '이메일'    => (string) $this->request->getPost('email'),
            '연락처'    => (string) $this->request->getPost('phone'),
            '제목'      => (string) $this->request->getPost('subject'),
            '접수 시각' => date('Y-m-d H:i:s'),
            '요청 IP'   => $this->request->getIPAddress(),
        ] + $extraFields, (string) $this->request->getPost('message'), base_url('admin/inquiries/' . $inquiryId));

        // 웹훅 알림은 큐에만 올리고 webhook:send 가 보낸다(실패해도 접수에는 영향 없음)
        model(WebhookDeliveryModel::class)->enqueue(
            'inquiry',
            sprintf('#%d %s: %s', $inquiryId, (string) $this->request->getPost('name'), mb_substr((string) $this->request->getPost('subject'), 0, 100)),
            ['id' => $inquiryId, 'name' => (string) $this->request->getPost('name'), 'subject' => (string) $this->request->getPost('subject'), 'admin_url' => base_url('admin/inquiries/' . $inquiryId)],
        );

        // 클라이언트 이메일 발송 (설정에서 수신 이메일 읽기)
        $this->sendInquiryEmail($extra['extra']);

        return $this->received();
    }

    private function received(): ResponseInterface
    {
        return redirect()->back()->with('success', lang('Content.inquiryReceived'));
    }

    /**
     * 스팸은 봇에게 힌트를 주지 않도록 접수와 똑같이 응답하고 버린다. 로그에는 사유와 IP 만 남긴다.
     */
    private function dropSpam(string $reason): ResponseInterface
    {
        // 운영 로그 임계값(error 이상)에서도 남도록 error 로 기록한다
        log_message('error', '[InquirySpam] reason={reason} ip={ip}', ['reason' => $reason, 'ip' => $this->request->getIPAddress()]);

        return $this->received();
    }

    /**
     * @param list<array<string, string>> $extra
     */
    private function sendInquiryEmail(array $extra): void
    {
        $toEmail = $this->viewData['settings']['email'] ?? '';
        if (! $toEmail) {
            return;
        }

        $subject = '[문의] ' . ($this->request->getPost('subject') ?: '새 문의가 도착했습니다');
        $message = '이름: ' . $this->request->getPost('name') . "\n" .
            '이메일: ' . $this->request->getPost('email') . "\n" .
            '연락처: ' . $this->request->getPost('phone') . "\n" .
            implode('', array_map(static fn (array $item): string => $item['label'] . ': ' . $item['value'] . "\n", $extra)) . "\n" .
            $this->request->getPost('message');

        $brevo = new BrevoMailer();
        if ($brevo->isEnabled()) {
            // 실패는 BrevoMailer 가 로그로 남기고, 문의 저장은 이미 끝난 상태다
            $from = (string) config('Email')->fromEmail;
            $brevo->send($from !== '' ? $from : $toEmail, (string) ($this->viewData['settings']['site_name'] ?? ''), $toEmail, $subject, $message, false);

            return;
        }

        $email = Services::email();
        $email->setTo($toEmail);
        $email->setSubject($subject);
        $email->setMessage($message);

        try {
            $email->send();
        } catch (Throwable) {
            // 이메일 발송 실패해도 문의 저장은 완료된 상태
        }
    }
}
