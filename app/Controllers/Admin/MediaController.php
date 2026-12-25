<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Libraries\BoardImageLibrary;
use App\Libraries\ImageUsage;
use App\Libraries\MediaUploader;
use App\Models\MediaModel;
use CodeIgniter\HTTP\ResponseInterface;

class MediaController extends BaseController
{
    private readonly MediaModel $mediaModel;
    private readonly MediaUploader $uploader;

    public function __construct()
    {
        $this->mediaModel = new MediaModel();
        $this->uploader   = new MediaUploader();
    }

    public function index(): string
    {
        $page   = max(1, (int) ($this->request->getGet('page') ?? 1));
        $limit  = 24;
        $offset = ($page - 1) * $limit;

        // 게시판 탭: 글 첨부 이미지 + 에디터 본문 이미지
        if ($this->request->getGet('source') === 'board') {
            $result = (new BoardImageLibrary())->paginate($limit, $offset);

            return $this->render('admin/media/index', [
                'source'      => 'board',
                'boardImages' => $result['items'],
                'mediaList'   => [],
                'totalPages'  => (int) ceil($result['total'] / $limit),
                'currentPage' => $page,
            ]);
        }

        $total = $this->mediaModel->countAllResults();

        return $this->render('admin/media/index', [
            'source'      => 'media',
            'boardImages' => [],
            'mediaList'   => $this->mediaModel->getList($limit, $offset),
            'totalPages'  => (int) ceil($total / $limit),
            'currentPage' => $page,
        ]);
    }

    /**
     * 다른 관리자 화면(사이트 설정 등)에서 쓰는 이미지 선택 모달용 목록 API. 동영상은 뺀다.
     */
    public function pickerList(): ResponseInterface
    {
        $page   = (int) ($this->request->getGet('page') ?? 1);
        $limit  = 24;
        $offset = ($page - 1) * $limit;
        $total  = $this->mediaModel->imagesOnly()->countAllResults();

        $items = array_map(static fn (array $m): array => [
            'id'   => $m['id'],
            'path' => $m['file_path'],
            'name' => $m['original_name'],
            'alt'  => $m['alt'],
        ], $this->mediaModel->imagesOnly()->getList($limit, $offset));

        return $this->response->setJSON([
            'items'       => $items,
            'currentPage' => $page,
            'totalPages'  => (int) ceil($total / $limit),
        ]);
    }

    public function upload(): ResponseInterface|string
    {
        $file = $this->request->getFile('file');
        if ($file !== null && $file->getError() === UPLOAD_ERR_INI_SIZE) {
            return $this->response->setJSON(['success' => false, 'error' => '파일이 서버 업로드 제한보다 큽니다.']);
        }
        if (! $file || ! $file->isValid()) {
            return $this->response->setJSON(['success' => false, 'error' => '파일 없음']);
        }

        $alt    = $this->request->getPost('alt') ?? '';
        $result = $this->uploader->upload($file, $alt, $this->request->getPost('allow_video') === '1');

        return $this->response->setJSON($result);
    }

    public function updateAlt(int $id): ResponseInterface|string
    {
        $this->mediaModel->update($id, ['alt' => $this->request->getPost('alt')]);

        return $this->response->setJSON(['success' => true]);
    }

    public function delete(int $id): ResponseInterface|string
    {
        $media = $this->mediaModel->find($id);
        if ($media !== null) {
            $usages = (new ImageUsage())->find((string) $media['file_path']);
            if ($usages !== []) {
                return redirect()->to('/admin/media')->with('error', self::inUseMessage($usages));
            }
            if (! $this->mediaModel->deleteWithFile($id)) {
                return redirect()->to('/admin/media')->with('error', '파일을 삭제하지 못했습니다. 서버의 업로드 폴더 권한을 확인해 주세요.');
            }
        }

        return redirect()->to('/admin/media')->with('success', '삭제되었습니다.');
    }

    /**
     * 게시판 이미지(첨부·본문) 삭제 — DB id 가 없어 경로로 지정한다.
     */
    public function deleteBoard(): ResponseInterface
    {
        $result   = (new BoardImageLibrary())->delete((string) $this->request->getPost('path'));
        $redirect = redirect()->to('/admin/media?source=board');

        if ($result['deleted']) {
            return $redirect->with('success', '삭제되었습니다.');
        }

        return $redirect->with('error', isset($result['usages'])
            ? self::inUseMessage($result['usages'])
            : ($result['error'] ?? '삭제하지 못했습니다.'));
    }

    /**
     * @param list<string> $usages
     */
    private static function inUseMessage(array $usages): string
    {
        $shown = array_slice($usages, 0, 5);
        $more  = count($usages) > 5 ? ' 외 ' . (count($usages) - 5) . '곳' : '';

        return '사용 중인 파일이라 삭제할 수 없습니다: ' . implode(', ', $shown) . $more;
    }
}
