<?php

namespace Tests\Feature\Database;

use App\Models\Contact;
use App\Models\Sale;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A fresh database can be seeded while the installation is already set up as
 * a counter (a reset that erased its database and was set up again). The demo
 * books are still a master's books: the guest keeps id 1 and nothing waits
 * for a master.
 */
class DemoSeedInClientModeTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_demo_books_seed_the_same_when_the_installation_is_a_counter(): void
    {
        config(['pos.mode' => 'client']);

        $this->seed();

        $guest = Contact::find(1);
        $this->assertNotNull($guest, 'The guest customer keeps id 1.');
        $this->assertSame('Guest', $guest->name);
        $this->assertNull($guest->sync_id);

        $this->assertSame(50, Sale::count());
        $this->assertSame(0, Sale::whereNotNull('sync_id')->count());
    }
}
