<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class IndexPostsByCreatedAt extends Migration
{
    public function up(): void
    {
        // 게시판 목록 정렬이 id 에서 created_at, id 로 바뀌었다(#817)
        $this->db->query('ALTER TABLE `posts` ADD INDEX `idx_posts_board_notice_created` (`board_id`, `is_notice`, `created_at`, `id`), DROP INDEX `idx_posts_board_notice_id`');
    }

    public function down(): void
    {
        $this->db->query('ALTER TABLE `posts` ADD INDEX `idx_posts_board_notice_id` (`board_id`, `is_notice`, `id`), DROP INDEX `idx_posts_board_notice_created`');
    }
}
