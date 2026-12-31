<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * 예약 발행됐지만 저장 시각이 표시 날짜로 남은 글(up0/2009)을 예약 시각으로 보정한다(#817).
 * 다른 설치본의 2009번 글을 건드리지 않도록 게시판과 저장 시각까지 맞을 때만 바꾼다.
 * 모델을 거치지 않으므로 뉴스레터 훅이 돌지 않고 updated_at 도 그대로다.
 */
class FixScheduledPostDisplayDate extends Migration
{
    public function up(): void
    {
        $board = $this->db->table('boards')->select('id')->where('slug', 'up0')->get()->getRowArray();
        if ($board === null) {
            return;
        }

        $this->db->table('posts')
            ->where('id', 2009)
            ->where('board_id', $board['id'])
            ->where('created_at >=', '2026-12-31 21:59:00')
            ->where('created_at <', '2026-12-31 22:00:00')
            ->update(['created_at' => '2027-01-01 00:10:00']);
    }

    public function down(): void
    {
        // 잘못된 날짜로 되돌리지 않는다
    }
}
