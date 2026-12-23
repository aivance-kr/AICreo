<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * 계정의 기존 로그인 세션을 한꺼번에 끊기 위한 버전. 값을 올리면 이전 버전의 세션은 무효가 된다.
 */
class AddSessionVersionToUsers extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('users', [
            'session_version' => ['type' => 'INT', 'unsigned' => true, 'null' => false, 'default' => 0],
        ]);
    }

    public function down(): void
    {
        $this->forge->dropColumn('users', 'session_version');
    }
}
