<?php

namespace Tests\Feature;

use App\Models\Cheque;
use App\Models\Setting;
use App\Models\Store;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChequeFilterTest extends TestCase
{
    use RefreshDatabase;

    public function createApplication()
    {
        $app = require __DIR__.'/../../bootstrap/app.php';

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

    private function chequesIn($response): array
    {
        return collect($response->viewData('page')['props']['cheques']['data'])
            ->pluck('cheque_number')
            ->sort()
            ->values()
            ->all();
    }

    public function test_the_cheques_view_filters_by_status_search_and_dates(): void
    {
        $store = Store::create([
            'name' => 'Main Store',
            'address' => 'Somewhere',
            'contact_number' => '0000',
            'sale_prefix' => 'MS',
            'current_sale_number' => 0,
        ]);

        $admin = User::factory()->create([
            'user_name' => 'admin'.uniqid(),
            'user_role' => 'admin',
            'store_id' => $store->id,
        ]);

        $this->actingAs($admin);

        Setting::create([
            'meta_key' => 'misc_settings',
            'meta_value' => json_encode(['cheque_alert' => 3]),
        ]);

        $base = [
            'amount' => 100,
            'issued_date' => '2026-12-01',
            'direction' => 'issued',
            'store_id' => $store->id,
            'created_by' => $admin->id,
        ];

        Cheque::create($base + [
            'cheque_number' => '1001',
            'cheque_date' => '2026-12-30',
            'name' => 'Alice',
            'bank' => 'ABC Bank',
            'status' => 'pending',
            'remark' => 'rent',
        ]);

        Cheque::create($base + [
            'cheque_number' => '2002',
            'cheque_date' => '2026-12-01',
            'name' => 'Bob',
            'bank' => 'XYZ Bank',
            'status' => 'completed',
            'remark' => 'supplier',
        ]);

        $this->assertSame(
            ['1001', '2002'],
            $this->chequesIn($this->actingAs($admin)->get('/cheques?status=all'))
        );

        $this->assertSame(
            ['1001'],
            $this->chequesIn($this->actingAs($admin)->get('/cheques?status=pending'))
        );

        // Empty date inputs must not hide every cheque.
        $this->assertSame(
            ['1001', '2002'],
            $this->chequesIn($this->actingAs($admin)->get('/cheques?start_date=&end_date=&status=all'))
        );

        $this->assertSame(
            ['1001'],
            $this->chequesIn($this->actingAs($admin)->get('/cheques?start_date=2026-12-20&end_date=2026-12-31&status=all'))
        );

        $this->assertSame(
            ['2002'],
            $this->chequesIn($this->actingAs($admin)->get('/cheques?search_query=2002&status=all'))
        );

        $this->assertSame(
            ['1001'],
            $this->chequesIn($this->actingAs($admin)->get('/cheques?search_query=ABC&status=all'))
        );
    }
}
