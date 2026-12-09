<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Item;
use App\Models\PickupPoint;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ItemManagementTest extends TestCase
{
    use RefreshDatabase;

    private const TINY_PNG_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    private function createMasterData(): array
    {
        $category = Category::create(['name' => 'Elektronik']);
        $pickupPoint = PickupPoint::create([
            'name' => 'Pos Gerbang Utama',
            'location' => 'Gerbang Utama Kampus',
        ]);

        return [$category, $pickupPoint];
    }

    public function test_guest_cannot_access_items_index(): void
    {
        $response = $this->get('/items');

        $response->assertRedirect('/login');
    }

    public function test_authenticated_user_can_create_item_with_photo(): void
    {
        Storage::fake('public');
        $user = User::factory()->create(['role' => 'mahasiswa']);
        [$category, $pickupPoint] = $this->createMasterData();

        $photo = UploadedFile::fake()->createWithContent(
            'earphone.png',
            base64_decode(self::TINY_PNG_BASE64)
        );

        $response = $this->actingAs($user)->post('/items', [
            'name' => 'Earphone TWS Putih',
            'description' => 'Ditemukan di meja baca lantai 2',
            'category_id' => $category->id,
            'pickup_point_id' => $pickupPoint->id,
            'location_found' => 'Perpustakaan Pusat',
            'photo' => $photo,
        ]);

        $response->assertRedirect(route('items.index'));
        $response->assertSessionHas('success');

        $item = Item::where('name', 'Earphone TWS Putih')->first();
        $this->assertNotNull($item);
        $this->assertSame($user->id, $item->user_id);
        $this->assertNotNull($item->photo);
        Storage::disk('public')->assertExists($item->photo);
    }

    public function test_create_item_validates_required_fields_and_invalid_photo(): void
    {
        $user = User::factory()->create(['role' => 'mahasiswa']);

        $response = $this->actingAs($user)->post('/items', [
            'name' => '',
            'description' => '',
            'photo' => UploadedFile::fake()->create('document.pdf', 100, 'application/pdf'),
        ]);

        $response->assertSessionHasErrors([
            'name',
            'description',
            'category_id',
            'pickup_point_id',
            'location_found',
            'photo',
        ]);
    }

    public function test_items_can_be_searched_and_filtered_by_category_and_status(): void
    {
        $user = User::factory()->create(['role' => 'mahasiswa']);
        [$elektronik, $pickupPoint] = $this->createMasterData();
        $dokumen = Category::create(['name' => 'Dokumen']);

        Item::create([
            'name' => 'Powerbank Anker',
            'description' => 'Warna hitam',
            'category_id' => $elektronik->id,
            'pickup_point_id' => $pickupPoint->id,
            'location_found' => 'Gedung A',
            'status' => 'tersedia',
            'user_id' => $user->id,
        ]);

        Item::create([
            'name' => 'KTM Mahasiswa',
            'description' => 'Atas nama Budi',
            'category_id' => $dokumen->id,
            'pickup_point_id' => $pickupPoint->id,
            'location_found' => 'Kantin',
            'status' => 'terklaim',
            'user_id' => $user->id,
        ]);

        $response = $this->actingAs($user)->get('/items?search=Anker&category_id=' . $elektronik->id . '&status=tersedia');

        $response->assertOk();
        $response->assertSee('Powerbank Anker');
        $response->assertDontSee('KTM Mahasiswa');
    }

    public function test_owner_can_update_and_delete_their_item(): void
    {
        Storage::fake('public');
        $owner = User::factory()->create(['role' => 'mahasiswa']);
        [$category, $pickupPoint] = $this->createMasterData();

        $oldPhoto = UploadedFile::fake()->createWithContent(
            'old.png',
            base64_decode(self::TINY_PNG_BASE64)
        );
        $storedOldPath = $oldPhoto->store('items', 'public');

        $item = Item::create([
            'name' => 'Dompet Coklat',
            'description' => 'Berisi KTP',
            'category_id' => $category->id,
            'pickup_point_id' => $pickupPoint->id,
            'location_found' => 'Parkiran',
            'photo' => $storedOldPath,
            'user_id' => $owner->id,
        ]);

        $newPhoto = UploadedFile::fake()->createWithContent(
            'new.png',
            base64_decode(self::TINY_PNG_BASE64)
        );

        $updateResponse = $this->actingAs($owner)->put('/items/' . $item->id, [
            'name' => 'Dompet Kulit Coklat',
            'description' => 'Berisi KTP dan STNK',
            'category_id' => $category->id,
            'pickup_point_id' => $pickupPoint->id,
            'location_found' => 'Parkiran Timur',
            'photo' => $newPhoto,
        ]);

        $updateResponse->assertRedirect(route('items.show', $item));
        $item->refresh();
        $this->assertSame('Dompet Kulit Coklat', $item->name);
        Storage::disk('public')->assertMissing($storedOldPath);
        Storage::disk('public')->assertExists($item->photo);

        $deleteResponse = $this->actingAs($owner)->delete('/items/' . $item->id);
        $deleteResponse->assertRedirect(route('items.index'));
        $this->assertSoftDeleted('items', ['id' => $item->id]);
    }

    public function test_non_owner_mahasiswa_cannot_edit_update_or_delete_others_item(): void
    {
        $owner = User::factory()->create(['role' => 'mahasiswa']);
        $other = User::factory()->create(['role' => 'mahasiswa']);
        [$category, $pickupPoint] = $this->createMasterData();

        $item = Item::create([
            'name' => 'Jaket Almamater',
            'description' => 'Ukuran L',
            'category_id' => $category->id,
            'pickup_point_id' => $pickupPoint->id,
            'location_found' => 'Aula',
            'user_id' => $owner->id,
        ]);

        $this->actingAs($other)->get('/items/' . $item->id . '/edit')->assertForbidden();
        $this->actingAs($other)->put('/items/' . $item->id, [
            'name' => 'Changed',
            'description' => 'Changed',
            'category_id' => $category->id,
            'pickup_point_id' => $pickupPoint->id,
            'location_found' => 'Aula',
        ])->assertForbidden();
        $this->actingAs($other)->delete('/items/' . $item->id)->assertForbidden();
    }
}
