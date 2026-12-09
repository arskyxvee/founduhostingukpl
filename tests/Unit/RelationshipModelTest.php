<?php

namespace Tests\Unit;

use App\Models\Category;
use App\Models\Claim;
use App\Models\Item;
use App\Models\PickupPoint;
use App\Models\Report;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Tests\TestCase;

class RelationshipModelTest extends TestCase
{
    public function test_user_relationships(): void
    {
        $user = new User();

        $this->assertInstanceOf(HasMany::class, $user->items());
        $this->assertInstanceOf(HasMany::class, $user->claims());
    }

    public function test_item_relationships(): void
    {
        $item = new Item();

        $this->assertInstanceOf(BelongsTo::class, $item->user());
        $this->assertInstanceOf(BelongsTo::class, $item->category());
        $this->assertInstanceOf(BelongsTo::class, $item->pickupPoint());
        $this->assertInstanceOf(HasMany::class, $item->claims());
    }

    public function test_category_and_pickup_point_relationships(): void
    {
        $category = new Category();
        $pickupPoint = new PickupPoint();

        $this->assertInstanceOf(HasMany::class, $category->items());
        $this->assertInstanceOf(HasMany::class, $pickupPoint->items());
    }

    public function test_claim_and_report_relationships(): void
    {
        $claim = new Claim();
        $report = new Report();

        $this->assertInstanceOf(BelongsTo::class, $claim->item());
        $this->assertInstanceOf(BelongsTo::class, $claim->claimant());
        $this->assertInstanceOf(BelongsTo::class, $report->item());
        $this->assertInstanceOf(BelongsTo::class, $report->admin());
    }
}
