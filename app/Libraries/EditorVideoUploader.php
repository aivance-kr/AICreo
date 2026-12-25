<?php

declare(strict_types=1);

namespace App\Libraries;

use CodeIgniter\HTTP\Files\UploadedFile;

/**
 * 글쓰기 에디터(HugeRTE) 본문 동영상 업로드.
 *
 * 에디터 이미지와 같은 폴더에 둔다. 관리자 미디어의 게시판 탭이 그 폴더를 훑으므로 목록·사용 중 확인·삭제가 함께 된다.
 */
final class EditorVideoUploader
{
    /**
     * @return array{success: false, error: string}|array{success: true, path: string}
     */
    public function upload(UploadedFile $file): array
    {
        if (! VideoFile::isValidType($file)) {
            return ['success' => false, 'error' => lang('Board.videoOnly')];
        }

        if ($file->getSize() > VideoFile::MAX_SIZE) {
            return ['success' => false, 'error' => lang('Board.fileSizeLimit')];
        }

        $dir        = BoardImageLibrary::BASE_DIR . '/' . date('Y/m');
        $storedName = bin2hex(random_bytes(16)) . '.' . VideoFile::EXTENSION;

        UploadDir::ensure(FCPATH . $dir);
        $file->move(FCPATH . $dir, $storedName);

        return ['success' => true, 'path' => $dir . '/' . $storedName];
    }
}
