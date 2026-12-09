<?php

namespace Tests\Unit;

use App\Http\Requests\StoreItemRequest;
use App\Http\Requests\UpdateItemRequest;
use PHPUnit\Framework\TestCase;

class ItemValidationTest extends TestCase
{
    public function test_store_item_request_is_authorized(): void
    {
        $request = new StoreItemRequest();

        $this->assertTrue($request->authorize());
    }

    public function test_store_item_request_defines_expected_rules(): void
    {
        $request = new StoreItemRequest();
        $rules = $request->rules();

        $this->assertArrayHasKey('name', $rules);
        $this->assertArrayHasKey('description', $rules);
        $this->assertArrayHasKey('category_id', $rules);
        $this->assertArrayHasKey('pickup_point_id', $rules);
        $this->assertArrayHasKey('location_found', $rules);
        $this->assertArrayHasKey('photo', $rules);

        $this->assertContains('mimes:jpg,jpeg,png', $rules['photo']);
        $this->assertContains('max:2048', $rules['photo']);
    }

    public function test_update_item_request_is_authorized_and_matches_photo_limits(): void
    {
        $request = new UpdateItemRequest();
        $rules = $request->rules();

        $this->assertTrue($request->authorize());
        $this->assertContains('mimes:jpg,jpeg,png', $rules['photo']);
        $this->assertContains('max:2048', $rules['photo']);
    }

    public function test_store_item_request_has_indonesian_validation_messages(): void
    {
        $request = new StoreItemRequest();
        $messages = $request->messages();

        $this->assertSame('Nama barang wajib diisi.', $messages['name.required']);
        $this->assertSame('Ukuran foto maksimal 2MB.', $messages['photo.max']);
    }
}
