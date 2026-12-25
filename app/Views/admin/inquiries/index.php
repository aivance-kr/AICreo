<?= $this->extend('layouts/admin') ?>
<?php $this->setVar('pageTitle', '문의 수신함') ?>
<?= $this->section('content') ?>

<ul class="nav nav-tabs mb-3">
    <li class="nav-item">
        <a class="nav-link <?= $filter === '' ? 'active' : '' ?>" href="/admin/inquiries">
            전체 <span class="badge bg-secondary ms-1"><?= number_format($totalAll) ?></span>
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $filter === 'unread' ? 'active' : '' ?>" href="/admin/inquiries?filter=unread">
            미읽음
            <?php if ($unreadCount > 0): ?>
            <span class="badge bg-danger ms-1"><?= $unreadCount ?></span>
            <?php endif; ?>
        </a>
    </li>
    <li class="nav-item ms-auto d-flex gap-2 align-items-center">
        <?php if (! ($isDemo ?? false)): ?>
        <a class="btn btn-sm btn-outline-secondary" href="/admin/inquiries/export<?= $filter === 'unread' ? '?filter=unread' : '' ?>"><i class="bi bi-download me-1" aria-hidden="true"></i>CSV</a>
        <?php endif; ?>
        <a class="btn btn-sm btn-outline-secondary" href="/admin/inquiry-fields">폼 항목 설정</a>
    </li>
</ul>

<div class="card border-0 shadow-sm">
    <table class="table table-hover mb-0 small table-stack">
        <thead class="table-light">
            <tr><th scope="col"><span class="visually-hidden">읽음 상태</span></th><th scope="col">이름</th><th scope="col">이메일</th><th scope="col">제목</th><th scope="col">날짜</th><th scope="col"><span class="visually-hidden">관리</span></th></tr>
        </thead>
        <tbody>
            <?php foreach ($inquiries as $inq): ?>
            <tr class="<?= ! $inq['is_read'] ? 'fw-semibold' : '' ?>">
                <td data-label=""><?php if (! $inq['is_read']): ?><span class="badge bg-danger">NEW<span class="visually-hidden"> 읽지 않은 문의</span></span><?php endif; ?></td>
                <td data-label="이름"><?= esc($inq['name']) ?></td>
                <td data-label="이메일"><?= esc($inq['email']) ?></td>
                <td data-label="제목">
                    <a href="/admin/inquiries/<?= $inq['id'] ?>" class="text-decoration-none text-dark">
                        <?= esc($inq['subject'] ?: mb_substr($inq['message'], 0, 30)) ?>
                    </a>
                </td>
                <td data-label="날짜"><?= esc(substr($inq['created_at'], 0, 10)) ?></td>
                <td data-label="" class="cell-actions">
                    <form method="post" action="/admin/inquiries/<?= $inq['id'] ?>/delete" class="d-inline" onsubmit="return confirm('<?= esc($inq['name'], 'js') ?>님의 문의를 삭제하시겠습니까?')">
                        <?= csrf_field() ?>
                        <button class="btn btn-sm btn-outline-danger">삭제</button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
            <?php if (empty($inquiries)): ?>
                <tr><td colspan="6" class="text-center py-5 text-muted">문의가 없습니다</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<?php if ($totalPages > 1): ?>
<nav class="mt-3 d-flex justify-content-center">
    <ul class="pagination pagination-sm">
        <?php
        $qs = $filter ? '&filter=' . $filter : '';
        // 현재 페이지가 속한 10개 단위 블록만 노출
        $blockSize = 10;
        $startPage = intdiv($currentPage - 1, $blockSize) * $blockSize + 1;
        $endPage   = min($startPage + $blockSize - 1, $totalPages);
        ?>
        <?php if ($startPage > 1): ?>
        <li class="page-item">
            <a class="page-link" href="?page=<?= $startPage - 1 ?><?= $qs ?>" aria-label="이전 페이지 묶음">&laquo;</a>
        </li>
        <?php endif; ?>
        <?php for ($p = $startPage; $p <= $endPage; $p++): ?>
        <li class="page-item <?= $p === $currentPage ? 'active' : '' ?>">
            <a class="page-link" href="?page=<?= $p ?><?= $qs ?>"><?= $p ?></a>
        </li>
        <?php endfor; ?>
        <?php if ($endPage < $totalPages): ?>
        <li class="page-item">
            <a class="page-link" href="?page=<?= $endPage + 1 ?><?= $qs ?>" aria-label="다음 페이지 묶음">&raquo;</a>
        </li>
        <?php endif; ?>
    </ul>
</nav>
<?php endif; ?>

<?= $this->endSection() ?>
