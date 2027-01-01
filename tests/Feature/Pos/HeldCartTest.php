<?php

namespace Tests\Feature\Pos;

use App\Models\HeldCart;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HeldCartTest extends TestCase
{
    use RefreshDatabase;

    public function createApplication()
    {
        $app = require __DIR__.'/../../../bootstrap/app.php';
        $app->make(Kernel::class)->bootstrap();

        $app['config']->set('database.default', 'sqlite');
        $app['config']->set('database.connections.sqlite', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => false,
        ]);

        return $app;
    }

    private function admin(): User
    {
        $user = User::factory()->create([
            'user_name' => 'admin'.uniqid(),
            'user_role' => 'admin',
            'store_id' => 1,
        ]);

        $this->actingAs($user);

        return $user;
    }

    private function cartItems(): array
    {
        return [[
            'id' => 1,
            'batch_id' => 1,
            'name' => 'Cola',
            'price' => 100,
            'quantity' => 2,
            'discount' => 5,
            'flat_discount' => 10,
        ]];
    }

    public function test_a_cart_can_be_held_and_loaded_again(): void
    {
        $this->admin();

        $response = $this->postJson('/pos/held-carts', [
            'label' => 'Table 5',
            'note' => 'Customer will return',
            'items' => $this->cartItems(),
        ]);

        $response->assertStatus(201)->assertJsonPath('held_cart.item_count', 2);

        $cart = HeldCart::firstOrFail();
        $this->assertSame('held', $cart->status);
        $this->assertSame(180.0, (float) $cart->total);
        $this->assertSame('Table 5', $cart->label);
        $this->assertSame(1, (int) $cart->store_id);

        $this->getJson('/pos/held-carts')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.note', 'Customer will return');

        $this->postJson("/pos/held-carts/{$cart->id}/resume")
            ->assertOk()
            ->assertJsonCount(1, 'items');

        $cart->refresh();
        $this->assertSame('resumed', $cart->status);
        $this->assertNotNull($cart->resumed_at);
    }

    public function test_a_held_cart_can_be_removed_and_an_empty_cart_is_rejected(): void
    {
        $this->admin();

        $this->postJson('/pos/held-carts', ['items' => []])->assertStatus(422);

        $this->postJson('/pos/held-carts', [
            'items' => $this->cartItems(),
        ])->assertStatus(201);

        $cart = HeldCart::firstOrFail();

        $this->deleteJson("/pos/held-carts/{$cart->id}")->assertOk();

        $this->assertNull(HeldCart::find($cart->id));
        $this->assertDatabaseHas('held_carts', [
            'id' => $cart->id,
            'status' => 'cancelled',
        ]);

        $this->getJson('/pos/held-carts')->assertOk()->assertJsonCount(0, 'data');
    }
}
