<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Item;
use App\Models\PickupPoint;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminModerationTest extends TestCase
{
    use RefreshDatabase;

    public function test_mahasiswa_is_forbidden_from_admin_routes(): void
    {
        $mahasiswa = User::factory()->create(['role' => 'mahasiswa']);

        $this->actingAs($mahasiswa)->get('/admin/dashboard')->assertForbidden();
        $this->actingAs($mahasiswa)->get('/admin/categories')->assertForbidden();
        $this->actingAs($mahasiswa)->get('/admin/pickup-points')->assertForbidden();
        $this->actingAs($mahasiswa)->get('/admin/reports')->assertForbidden();
    }

    public function test_admin_can_view_dashboard_and_reports(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get('/admin/dashboard')->assertOk();
        $this->actingAs($admin)->get('/admin/reports')->assertOk();
    }

    public function test_admin_can_crud_categories_and_cannot_delete_used_category(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->post('/admin/categories', [
            'name' => 'Buku',
        ])->assertRedirect(route('categories.index'));

        $category = Category::where('name', 'Buku')->firstOrFail();

        $this->actingAs($admin)->put('/admin/categories/' . $category->id, [
            'name' => 'Buku & Alat Tulis',
        ])->assertRedirect(route('categories.index'));
        $this->assertSame('Buku & Alat Tulis', $category->fresh()->name);

        $pickupPoint = PickupPoint::create([
            'name' => 'Pos Perpustakaan',
            'location' => 'Lantai 1',
        ]);

        Item::create([
            'name' => 'Buku Kalkulus',
            'description' => 'Sampul biru',
            'category_id' => $category->id,
            'pickup_point_id' => $pickupPoint->id,
            'location_found' => 'Perpustakaan',
            'user_id' => $admin->id,
        ]);

        $this->actingAs($admin)->delete('/admin/categories/' . $category->id)
            ->assertRedirect(route('categories.index'))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('categories', ['id' => $category->id]);

        $unused = Category::create(['name' => 'Sementara']);
        $this->actingAs($admin)->delete('/admin/categories/' . $unused->id)
            ->assertRedirect(route('categories.index'))
            ->assertSessionHas('success');
        $this->assertDatabaseMissing('categories', ['id' => $unused->id]);
    }

    public function test_admin_can_crud_pickup_points_and_cannot_delete_used_point(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->post('/admin/pickup-points', [
            'name' => 'Pos Rektorat',
            'location' => 'Lobi Rektorat',
        ])->assertRedirect(route('pickup-points.index'));

        $point = PickupPoint::where('name', 'Pos Rektorat')->firstOrFail();

        $this->actingAs($admin)->put('/admin/pickup-points/' . $point->id, [
            'name' => 'Pos Rektorat Utama',
            'location' => 'Gedung Rektorat Lt 1',
        ])->assertRedirect(route('pickup-points.index'));
        $this->assertSame('Pos Rektorat Utama', $point->fresh()->name);

        $category = Category::create(['name' => 'Lainnya']);
        Item::create([
            'name' => 'Payung Lipat',
            'description' => 'Warna hitam',
            'category_id' => $category->id,
            'pickup_point_id' => $point->id,
            'location_found' => 'Taman',
            'user_id' => $admin->id,
        ]);

        $this->actingAs($admin)->delete('/admin/pickup-points/' . $point->id)
            ->assertRedirect(route('pickup-points.index'))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('pickup_points', ['id' => $point->id]);

        $unused = PickupPoint::create(['name' => 'Pos Lama', 'location' => 'Gerbang Belakang']);
        $this->actingAs($admin)->delete('/admin/pickup-points/' . $unused->id)
            ->assertRedirect(route('pickup-points.index'))
            ->assertSessionHas('success');
        $this->assertDatabaseMissing('pickup_points', ['id' => $unused->id]);
    }

    public function test_admin_can_moderate_and_soft_delete_spam_item(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $mahasiswa = User::factory()->create(['role' => 'mahasiswa']);
        $category = Category::create(['name' => 'Lainnya']);
        $pickupPoint = PickupPoint::create(['name' => 'Pos Utama', 'location' => 'Gerbang']);

        $item = Item::create([
            'name' => 'Promo Judi Spam',
            'description' => 'Konten spam tidak relevan',
            'category_id' => $category->id,
            'pickup_point_id' => $pickupPoint->id,
            'location_found' => 'Kampus',
            'user_id' => $mahasiswa->id,
        ]);

        $response = $this->actingAs($admin)->post('/admin/items/' . $item->id . '/report', [
            'reason' => 'Konten spam iklan tidak sesuai platform kampus.',
        ]);

        $response->assertRedirect(route('items.index'));
        $response->assertSessionHas('success');

        $this->assertSoftDeleted('items', ['id' => $item->id]);
        $this->assertDatabaseHas('reports', [
            'item_id' => $item->id,
            'admin_id' => $admin->id,
            'reason' => 'Konten spam iklan tidak sesuai platform kampus.',
        ]);
    }
}
