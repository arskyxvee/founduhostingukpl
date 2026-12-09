<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Item;
use App\Models\PickupPoint;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClaimManagementTest extends TestCase
{
    use RefreshDatabase;

    private function createItemForUser(User $owner, string $status = 'tersedia'): Item
    {
        $category = Category::create(['name' => 'Aksesori']);
        $pickupPoint = PickupPoint::create([
            'name' => 'Pos Fakultas A',
            'location' => 'Lobby Fakultas A',
        ]);

        return Item::create([
            'name' => 'Jam Tangan Hitam',
            'description' => 'Ditemukan di ruang kelas',
            'category_id' => $category->id,
            'pickup_point_id' => $pickupPoint->id,
            'location_found' => 'Ruang 201',
            'status' => $status,
            'user_id' => $owner->id,
        ]);
    }

    public function test_finder_can_mark_their_item_as_claimed(): void
    {
        $owner = User::factory()->create(['role' => 'mahasiswa']);
        $item = $this->createItemForUser($owner);

        $response = $this->actingAs($owner)->post('/items/' . $item->id . '/claim', [
            'proof_text' => 'Sudah diambil pemilik atas nama Andi dengan menunjukkan KTM.',
        ]);

        $response->assertRedirect(route('items.show', $item));
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('claims', [
            'item_id' => $item->id,
            'claimed_by' => $owner->id,
        ]);
        $this->assertSame('terklaim', $item->fresh()->status);
    }

    public function test_claim_requires_proof_text(): void
    {
        $owner = User::factory()->create(['role' => 'mahasiswa']);
        $item = $this->createItemForUser($owner);

        $response = $this->actingAs($owner)->post('/items/' . $item->id . '/claim', [
            'proof_text' => '',
        ]);

        $response->assertSessionHasErrors('proof_text');
        $this->assertSame('tersedia', $item->fresh()->status);
    }

    public function test_other_user_cannot_mark_someone_elses_item_as_claimed(): void
    {
        $owner = User::factory()->create(['role' => 'mahasiswa']);
        $other = User::factory()->create(['role' => 'mahasiswa']);
        $item = $this->createItemForUser($owner);

        $response = $this->actingAs($other)->post('/items/' . $item->id . '/claim', [
            'proof_text' => 'Mengklaim barang orang lain',
        ]);

        $response->assertForbidden();
        $this->assertDatabaseCount('claims', 0);
    }

    public function test_already_claimed_item_cannot_be_claimed_again(): void
    {
        $owner = User::factory()->create(['role' => 'mahasiswa']);
        $item = $this->createItemForUser($owner, 'terklaim');

        $response = $this->actingAs($owner)->post('/items/' . $item->id . '/claim', [
            'proof_text' => 'Klaim kedua',
        ]);

        $response->assertRedirect(route('items.show', $item));
        $response->assertSessionHas('error');
        $this->assertDatabaseCount('claims', 0);
    }
}
