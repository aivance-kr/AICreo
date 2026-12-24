<?= $this->extend('layouts/admin') ?>
<?php $this->setVar('pageTitle', $page ? '페이지 수정' : '페이지 추가') ?>
<?= $this->section('content') ?>

<?= view('admin/partials/translations', ['translationRows' => $translationRows]) ?>
<div class="card border-0 shadow-sm" style="max-width:800px">
    <div class="card-body p-4">

        <form method="post" action="<?= $page ? "/admin/pages/{$page['id']}/edit" : '/admin/pages/create' ?>">
            <?= csrf_field() ?>
            <div class="row g-3">
                <?php if (! $page && count($locales) > 1): ?>
                <div class="col-md-6">
                    <label for="pages-form-locale" class="form-label small">언어</label>
                    <select id="pages-form-locale" name="locale" class="form-select form-select-sm">
                        <?php foreach ($locales as $l): ?>
                            <option value="<?= esc($l, 'attr') ?>" <?= old('locale') === $l ? 'selected' : '' ?>><?= esc(strtoupper($l)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
                <?php if (! $page): ?>
                <div class="col-md-6">
                    <label for="pages-form-slug" class="form-label small">슬러그 (영문, -, _) *</label>
                    <input id="pages-form-slug" type="text" name="slug" class="form-control form-control-sm"
                           value="<?= old('slug') ?>" required placeholder="예: about, service (홈은 home)">
                </div>
                <?php endif; ?>
                <div class="col-md-<?= $page ? '6' : '6' ?>">
                    <label for="pages-form-layout" class="form-label small">레이아웃</label>
                    <select id="pages-form-layout" name="layout" class="form-select form-select-sm">
                        <?php foreach (['default' => '기본', 'contact' => '문의폼', 'landing' => '랜딩'] as $v => $l): ?>
                            <option value="<?= $v ?>" <?= ($page['layout'] ?? 'default') === $v ? 'selected' : '' ?>><?= $l ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12">
                    <label for="pages-form-title" class="form-label small">제목 *</label>
                    <input id="pages-form-title" type="text" name="title" class="form-control" value="<?= esc(old('title', $page['title'] ?? '')) ?>" required>
                </div>
                <div class="col-12">
                    <label for="editor" class="form-label small">내용</label>
                    <textarea name="content" id="editor" class="form-control" rows="12"><?= esc(old('content', $page['content'] ?? '', false)) ?></textarea>
                </div>
                <div class="col-12"><hr class="my-1"><p class="text-muted small mb-2">SEO 설정</p></div>
                <div class="col-md-6">
                    <label for="pages-form-meta_title" class="form-label small">메타 타이틀</label>
                    <input id="pages-form-meta_title" type="text" name="meta_title" class="form-control form-control-sm" value="<?= esc(old('meta_title', $page['meta_title'] ?? '')) ?>">
                </div>
                <div class="col-md-6">
                    <label for="pages-form-meta_desc" class="form-label small">메타 설명</label>
                    <input id="pages-form-meta_desc" type="text" name="meta_desc" class="form-control form-control-sm" value="<?= esc(old('meta_desc', $page['meta_desc'] ?? '')) ?>">
                </div>
                <div class="col-md-4">
                    <label for="pages-form-sort_order" class="form-label small">순서</label>
                    <input id="pages-form-sort_order" type="number" name="sort_order" class="form-control form-control-sm" value="<?= $page['sort_order'] ?? 0 ?>">
                </div>
                <div class="col-md-4">
                    <label for="pages-form-status" class="form-label small">상태</label>
                    <select id="pages-form-status" name="status" class="form-select form-select-sm">
                        <option value="published" <?= ($page['status'] ?? 'published') === 'published' ? 'selected' : '' ?>>공개</option>
                        <option value="draft"     <?= ($page['status'] ?? '') === 'draft' ? 'selected' : '' ?>>초안</option>
                    </select>
                </div>
            </div>
            <div class="d-flex gap-2 justify-content-end mt-4">
                <a href="/admin/pages" class="btn btn-outline-secondary btn-sm">취소</a>
                <button type="submit" class="btn btn-primary btn-sm">저장</button>
            </div>
        </form>
    </div>
</div>

<?= $this->endSection() ?>
<?= $this->section('scripts') ?>
<!-- HugeRTE 에디터 (자체 호스팅) -->
<script src="<?= asset_url('hugerte/hugerte.min.js') ?>"></script>
<script>
hugerte.init({
    selector: '#editor',
    language: 'ko_KR',
    height: 400,
    plugins: 'lists link image table code codesample',
    toolbar: 'undo redo | blocks fontsize | bold italic underline strikethrough | alignleft aligncenter alignright | bullist numlist outdent indent | blockquote hr | link image table | removeformat | codesample code',
    toolbar_mode: 'wrap',
    blocks_formats: '문단=p; 제목 2=h2; 제목 3=h3; 제목 4=h4; 인용=blockquote; 코드 블록=pre',
    font_size_formats: '12px 14px 16px 18px 20px 24px 28px 32px',
    menubar: 'edit insert format table',
    // 루트 기준 절대 경로로 저장하고, 예전에 상대 경로로 저장된 이미지도 사이트 루트 기준으로 읽는다
    document_base_url: <?= json_encode(base_url(), JSON_HEX_TAG | JSON_HEX_AMP) ?>,
    relative_urls: false,
    remove_script_host: true,
    images_upload_url: '/admin/media/upload',
    automatic_uploads: true,
});
</script>
<?= $this->endSection() ?>
