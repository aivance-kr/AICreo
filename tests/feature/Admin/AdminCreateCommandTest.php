<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Database\Migrations\InvalidateDefaultAdminPassword;
use App\Libraries\TwoFactor;
use App\Models\PasskeyModel;
use App\Models\UserModel;
use CodeIgniter\Test\StreamFilterTrait;
use Config\Database;
use Tests\Support\AdminTestCase;

/**
 * 기본 관리자 비밀번호 무효화와 `admin:create`.
 *
 * @internal
 */
final class AdminCreateCommandTest extends AdminTestCase
{
    use StreamFilterTrait;

    private const LEAKED_PASSWORD = 'admin1234!';

    public function testCreatesAdminWithPrintedPassword(): void
    {
        command('admin:create new-admin@example.com');

        $user = (new UserModel())->findByEmail('new-admin@example.com');
        $this->assertSame('admin', $user['role']);
        $this->assertTrue(password_verify($this->printedPassword(), (string) $user['password']));
        $this->assertFalse(TwoFactor::isEnabled($user));
    }

    public function testExistingAdminNeedsResetOption(): void
    {
        $before = $this->admin()['password'];

        command('admin:create admin@example.com');

        $this->assertSame($before, $this->admin()['password']);
    }

    public function testResetReissuesPasswordAndClearsTwoFactor(): void
    {
        (new UserModel())->update(1, ['social_provider' => 'google', 'social_id' => 'intruder']);
        command('admin:create admin@example.com --reset');

        $this->assertTrue(password_verify($this->printedPassword(), (string) $this->admin()['password']));
        $this->assertFalse(TwoFactor::isEnabled($this->admin()));
        $this->assertNull($this->admin()['social_id'], '연결된 소셜 계정이 남아 있다');
    }

    public function testResetRemovesPasskeys(): void
    {
        (new PasskeyModel())->insert(['user_id' => 1, 'name' => '침입자', 'credential_hash' => PasskeyModel::hash('x'), 'credential' => '{}']);

        command('admin:create admin@example.com --reset');

        $this->assertSame([], (new PasskeyModel())->listForUser(1));
    }

    public function testMemberIsNeverPromoted(): void
    {
        (new UserModel())->update(1, ['role' => 'member']);
        $before = $this->admin()['password'];

        command('admin:create admin@example.com --reset');

        $this->assertSame('member', $this->admin()['role']);
        $this->assertSame($before, $this->admin()['password']);
    }

    public function testRejectsInvalidEmail(): void
    {
        command('admin:create not-an-email');

        $this->assertSame(1, (new UserModel())->where('role', 'admin')->countAllResults());
    }

    public function testMigrationInvalidatesOnlyLeakedPassword(): void
    {
        $users = new UserModel();
        $safe  = (int) $users->insert([
            'username' => 'safe', 'email' => 'safe@example.com', 'nickname' => '안전', 'role' => 'admin', 'is_active' => 1,
            'password' => password_hash('changed-already', PASSWORD_DEFAULT),
        ]);
        $users->update(1, ['password' => password_hash(self::LEAKED_PASSWORD, PASSWORD_DEFAULT)]);

        (new UserModel())->update(1, ['social_provider' => 'google', 'social_id' => 'intruder']);
        $this->runMigration();

        $this->assertFalse(password_verify(self::LEAKED_PASSWORD, (string) $this->admin()['password']));
        $this->assertTrue(password_verify('changed-already', (string) $users->find($safe)['password']));
        $this->assertNull($this->admin()['social_id'], '연결된 소셜 계정이 남아 있다');
    }

    private function runMigration(): void
    {
        require_once APPPATH . 'Database/Migrations/2026-12-23-000001_InvalidateDefaultAdminPassword.php';
        (new InvalidateDefaultAdminPassword(Database::forge($this->db)))->up();
    }

    private function printedPassword(): string
    {
        $this->assertSame(1, preg_match('/\(지금만 표시\): (\S+)/', $this->getStreamFilterBuffer(), $matches));

        return $matches[1];
    }

    /**
     * @return array<string, mixed>
     */
    private function admin(): array
    {
        return (new UserModel())->find(1);
    }
}
