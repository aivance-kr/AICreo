<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Models\AdminLogModel;
use App\Models\BlockedIpModel;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Demo;

class BlockedIpController extends BaseController
{
    private readonly BlockedIpModel $blockedIpModel;

    public function __construct()
    {
        $this->blockedIpModel = new BlockedIpModel();
    }

    public function index(): string
    {
        // 데모에서는 IP 를 가리므로 검색으로 맞춰 보지도 못하게 한다
        $keyword = config(Demo::class)->enabled ? '' : trim((string) $this->request->getGet('q'));
        $page    = max(1, (int) ($this->request->getGet('page') ?? 1));
        $perPage = 20;
        $result  = $this->blockedIpModel->searchActive($keyword, $page, $perPage);

        return $this->render('admin/blocked_ips/list', [
            'items'       => $result['items'],
            'total'       => $result['total'],
            'keyword'     => $keyword,
            'currentPage' => $page,
            'totalPages'  => (int) ceil($result['total'] / $perPage),
        ]);
    }

    public function delete(int $id): ResponseInterface
    {
        $row = $this->blockedIpModel->find($id);
        if ($row === null) {
            return redirect()->back()->with('error', '차단 내역을 찾을 수 없습니다.');
        }

        $this->blockedIpModel->delete($id);
        model(AdminLogModel::class)->record('unblock', 'blocked_ip', $id, (string) $row['ip_address']);

        return redirect()->back()->with('success', "{$row['ip_address']} 차단을 해제했습니다.");
    }
}
