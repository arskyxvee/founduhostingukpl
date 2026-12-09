<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get('/register');

        $response->assertStatus(200);
    }

    public function test_new_users_can_register_with_campus_email(): void
    {
        $response = $this->post('/register', [
            'name' => 'Test Mahasiswa',
            'email' => 'mahasiswa@mhs.unsoed.ac.id',
            'whatsapp' => '081234567890',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));

        $user = User::where('email', 'mahasiswa@mhs.unsoed.ac.id')->first();
        $this->assertNotNull($user);
        $this->assertSame('mahasiswa', $user->role);
        $this->assertSame('081234567890', $user->whatsapp);
    }

    public function test_registration_rejects_non_campus_email(): void
    {
        $response = $this->post('/register', [
            'name' => 'Non Campus User',
            'email' => 'someone@gmail.com',
            'whatsapp' => '081234567890',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $this->assertGuest();
        $response->assertSessionHasErrors('email');
    }

    public function test_registration_rejects_short_password(): void
    {
        $response = $this->post('/register', [
            'name' => 'Test Mahasiswa',
            'email' => 'shortpass@mhs.unsoed.ac.id',
            'whatsapp' => '081234567890',
            'password' => '1234567',
            'password_confirmation' => '1234567',
        ]);

        $this->assertGuest();
        $response->assertSessionHasErrors('password');
    }
}
