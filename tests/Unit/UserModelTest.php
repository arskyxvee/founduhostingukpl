<?php

namespace Tests\Unit;

use App\Models\User;
use PHPUnit\Framework\TestCase;

class UserModelTest extends TestCase
{
    public function test_is_admin_returns_true_for_admin_role(): void
    {
        $user = new User(['role' => 'admin']);

        $this->assertTrue($user->isAdmin());
    }

    public function test_is_admin_returns_false_for_mahasiswa_role(): void
    {
        $user = new User(['role' => 'mahasiswa']);

        $this->assertFalse($user->isAdmin());
    }

    public function test_user_fillable_attributes_include_role_and_whatsapp(): void
    {
        $user = new User();

        $this->assertSame(
            ['name', 'email', 'password', 'role', 'whatsapp'],
            $user->getFillable()
        );
    }

    public function test_user_hidden_attributes_protect_password_and_token(): void
    {
        $user = new User();

        $this->assertSame(['password', 'remember_token'], $user->getHidden());
    }
}
