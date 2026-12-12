<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

use Tests\Concerns\CreatesAds;
use Tests\Concerns\PlacesOrders;

uses(RefreshDatabase::class, CreatesAds::class, PlacesOrders::class);

beforeEach(function (): void {
    $this->withoutVite();
    config(['scout.driver' => null]);
    app()->setLocale('en');
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seedReferenceData();

    $this->seller = User::factory()->create(['full_name' => 'Maryam Seller']);
    $this->buyer = User::factory()->create(['full_name' => 'Omar Buyer']);
    $this->admin = User::factory()->create()->assignRole('super_admin');
});

it('shows the admin who accepted, who confirmed the handover and that the buyer confirmed receipt', function (): void {
    $order = $this->orderAwaitingHandover($this->seller, $this->buyer);
    actingAs($this->seller, 'sanctum')->postJson('/api/v1/orders/' . $order->id . '/confirm-handover')->assertOk();
    actingAs($this->buyer, 'sanctum')->postJson('/api/v1/orders/' . $order->id . '/confirm-receipt')->assertOk();

    actingAs($this->admin)->get(route('admin.finance.orders.show', $order))
        ->assertOk()
        ->assertSee(__('admin.deal.history.offer.accepted', [], 'ar'))
        ->assertSee(__('admin.deal.events.buyer_received', [], 'ar'))
        ->assertSee(__('admin.deal.events.completed', [], 'ar'))
        ->assertSee('Maryam Seller')
        ->assertSee('Omar Buyer');
});
