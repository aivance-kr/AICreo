<?php use App\Libraries\VideoFile; ?>
<?= $this->extend('layouts/admin') ?>
<?php $this->setVar('pageTitle', '미디어 라이브러리') ?>
<?= $this->section('content') ?>
<?php $isBoard = ($source ?? 'media') === 'board'; ?>

<ul class="nav nav-tabs mb-3">
    <li class="nav-item"><a class="nav-link <?= $isBoard ? '' : 'active' ?>" <?= $isBoard ? '' : 'aria-current="page"' ?> href="/admin/media">미디어</a></li>
    <li class="nav-item"><a class="nav-link <?= $isBoard ? 'active' : '' ?>" <?= $isBoard ? 'aria-current="page"' : '' ?> href="/admin/media?source=board">게시판 이미지·동영상</a></li>
</ul>

<?php if ($isBoard): ?>
<p class="small text-muted">게시글 첨부 이미지와 글 본문(에디터)에 넣은 이미지·동영상입니다. 글·페이지·배너·팝업·설정에서 사용 중인 파일은 삭제할 수 없습니다.</p>
<div class="row g-3" id="boardImageGrid">
    <?php if ($boardImages === []): ?>
    <div class="col-12 text-muted text-center py-5">게시판 이미지·동영상이 없습니다.</div>
    <?php endif; ?>
    <?php foreach ($boardImages as $i => $img): ?>
    <div class="col-6 col-sm-4 col-md-3 col-xl-2">
        <div class="card border-0 shadow-sm h-100">
            <div class="ratio ratio-1x1">
                <?php if (VideoFile::isVideoPath($img['file_path'])): ?>
                <video src="/<?= esc($img['file_path']) ?>" class="object-fit-cover rounded-top bg-dark" controls preload="metadata" muted playsinline></video>
                <?php else: ?>
                <img loading="lazy" src="<?= esc(thumb_url($img['file_path'])) ?>" class="img-fluid object-fit-cover rounded-top" alt="">
                <?php endif; ?>
            </div>
            <div class="card-body p-2">
                <div class="small text-truncate text-muted mb-1" title="<?= esc($img['name']) ?>"><?= esc($img['name']) ?></div>
                <div class="small mb-1">
                    <?php if ($img['post_id'] !== null): ?>
                    <span class="badge text-bg-primary">첨부</span> <span class="text-muted">글 #<?= (int) $img['post_id'] ?></span>
                    <?php else: ?>
                    <span class="badge text-bg-secondary">본문</span>
                    <?php endif; ?>
                </div>
                <div class="input-group input-group-sm">
                    <label class="visually-hidden" for="board-path-<?= $i ?>"><?= esc($img['name']) ?> 경로</label>
                    <input type="text" id="board-path-<?= $i ?>" class="form-control form-control-sm" value="/<?= esc($img['file_path']) ?>"
                           onclick="this.select()" readonly title="클릭하여 경로 복사">
                </div>
                <div class="d-flex gap-1 mt-1">
                    <button class="btn btn-xs btn-outline-secondary btn-sm flex-fill"
                            onclick="copyPath('/<?= esc($img['file_path'], 'js') ?>')">
                        <i class="bi bi-clipboard" aria-hidden="true"></i><span class="visually-hidden">경로 복사 — <?= esc($img['name']) ?></span>
                    </button>
                    <form method="post" action="/admin/media/board/delete" onsubmit="return confirm('<?= esc($img['name'], 'js') ?> 파일을 삭제하시겠습니까?')" class="flex-fill">
                        <?= csrf_field() ?>
                        <input type="hidden" name="path" value="<?= esc($img['file_path']) ?>">
                        <button class="btn btn-xs btn-outline-danger btn-sm w-100">
                            <i class="bi bi-trash" aria-hidden="true"></i><span class="visually-hidden">삭제 — <?= esc($img['name']) ?></span>
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>
<?php else: ?>

<!-- 업로드 영역 -->
<div class="card border-0 shadow-sm mb-4">
    <div class="card-body">
        <div id="dropZone" class="border border-dashed rounded p-4 text-center text-muted"
             style="border-style:dashed!important; cursor:pointer">
            <i class="bi bi-cloud-upload fs-2" aria-hidden="true"></i>
            <div>이미지·동영상을 드래그하거나 클릭하여 업로드</div>
            <div class="small text-muted">jpg, png, gif, webp, svg / 최대 5MB · mp4 / 최대 10MB</div>
            <input type="file" id="fileInput" multiple accept="image/*,video/mp4" class="d-none">
        </div>
        <div id="uploadProgress" class="mt-2"></div>
    </div>
</div>

<!-- 미디어 그리드 -->
<div class="row g-3" id="mediaGrid">
    <?php foreach ($mediaList as $m): ?>
    <div class="col-6 col-sm-4 col-md-3 col-xl-2" id="media-<?= $m['id'] ?>">
        <div class="card border-0 shadow-sm h-100">
            <div class="ratio ratio-1x1">
                <?php if (VideoFile::isVideoPath($m['file_path'])): ?>
                <video src="/<?= esc($m['file_path']) ?>" class="object-fit-cover rounded-top bg-dark" controls preload="metadata" muted playsinline></video>
                <?php else: ?>
                <img loading="lazy" src="<?= esc(thumb_url($m['file_path'])) ?>" class="img-fluid object-fit-cover rounded-top" alt="<?= esc($m['alt']) ?>">
                <?php endif; ?>
            </div>
            <div class="card-body p-2">
                <div class="small text-truncate text-muted mb-1" title="<?= esc($m['original_name']) ?>"><?= esc($m['original_name']) ?></div>
                <div class="input-group input-group-sm">
                    <label class="visually-hidden" for="media-path-<?= $m['id'] ?>"><?= esc($m['original_name']) ?> 경로</label>
                    <input type="text" id="media-path-<?= $m['id'] ?>" class="form-control form-control-sm" value="/<?= esc($m['file_path']) ?>"
                           onclick="this.select()" readonly title="클릭하여 경로 복사">
                </div>
                <div class="d-flex gap-1 mt-1">
                    <button class="btn btn-xs btn-outline-secondary btn-sm flex-fill"
                            onclick="copyPath('/<?= esc($m['file_path']) ?>')">
                        <i class="bi bi-clipboard" aria-hidden="true"></i><span class="visually-hidden">경로 복사 — <?= esc($m['original_name']) ?></span>
                    </button>
                    <form method="post" action="/admin/media/<?= $m['id'] ?>/delete" onsubmit="return confirm('<?= esc($m['original_name'], 'js') ?> 파일을 삭제하시겠습니까?')" class="flex-fill">
                        <?= csrf_field() ?>
                        <button class="btn btn-xs btn-outline-danger btn-sm w-100">
                            <i class="bi bi-trash" aria-hidden="true"></i><span class="visually-hidden">삭제 — <?= esc($m['original_name']) ?></span>
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- 페이지네이션 -->
<?php if ($totalPages > 1): ?>
<nav class="mt-4 d-flex justify-content-center">
    <ul class="pagination pagination-sm">
        <?php
        // 현재 페이지가 속한 10개 단위 블록만 노출
        $blockSize = 10;
        $startPage = intdiv($currentPage - 1, $blockSize) * $blockSize + 1;
        $endPage   = min($startPage + $blockSize - 1, $totalPages);
        $sourceQs  = $isBoard ? 'source=board&' : '';
        ?>
        <?php if ($startPage > 1): ?>
        <li class="page-item">
            <a class="page-link" href="?<?= $sourceQs ?>page=<?= $startPage - 1 ?>">&laquo;</a>
        </li>
        <?php endif; ?>
        <?php for ($p = $startPage; $p <= $endPage; $p++): ?>
        <li class="page-item <?= $p === $currentPage ? 'active' : '' ?>">
            <a class="page-link" href="?<?= $sourceQs ?>page=<?= $p ?>"><?= $p ?></a>
        </li>
        <?php endfor; ?>
        <?php if ($endPage < $totalPages): ?>
        <li class="page-item">
            <a class="page-link" href="?<?= $sourceQs ?>page=<?= $endPage + 1 ?>">&raquo;</a>
        </li>
        <?php endif; ?>
    </ul>
</nav>
<?php endif; ?>

<?= $this->endSection() ?>
<?= $this->section('scripts') ?>
<script>
const dropZone  = document.getElementById('dropZone');
const fileInput = document.getElementById('fileInput');

if (dropZone) {
dropZone.addEventListener('click', () => fileInput.click());
dropZone.addEventListener('dragover', e => { e.preventDefault(); dropZone.classList.add('border-primary'); });
dropZone.addEventListener('dragleave', () => dropZone.classList.remove('border-primary'));
dropZone.addEventListener('drop', e => { e.preventDefault(); dropZone.classList.remove('border-primary'); uploadFiles(e.dataTransfer.files); });
fileInput.addEventListener('change', () => uploadFiles(fileInput.files));
}

async function uploadFiles(files) {
    for (const file of files) {
        const fd = new FormData();
        fd.append('file', file);
        fd.append('allow_video', '1');
        const res  = await fetch('/admin/media/upload', { method: 'POST', body: fd, credentials: 'same-origin' });
        const data = await res.json();
        if (data.success) {
            document.getElementById('uploadProgress').innerHTML =
                `<div class="alert alert-success alert-sm py-1 small">업로드 완료: <code>${data.path}</code></div>`;
            setTimeout(() => location.reload(), 800);
        } else {
            alert(data.error);
        }
    }
}

function copyPath(path) {
    navigator.clipboard.writeText(path).then(() => alert('경로가 복사되었습니다:\n' + path));
}
</script>
<?= $this->endSection() ?>
