<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_seeder_refuses_to_run_without_a_password(): void
    {
        putenv('DEMO_PASSWORD=');
        $_ENV['DEMO_PASSWORD'] = '';
        $_SERVER['DEMO_PASSWORD'] = '';

        $this->expectException(\RuntimeException::class);
        $this->seed(DemoSeeder::class);
    }

    public function test_demo_seeder_creates_controlled_fictional_data_and_is_rerunnable(): void
    {
        putenv('DEMO_PASSWORD=Demo-only-1');
        $_ENV['DEMO_PASSWORD'] = 'Demo-only-1';
        $_SERVER['DEMO_PASSWORD'] = 'Demo-only-1';

        $this->seed(DemoSeeder::class);
        $this->seed(DemoSeeder::class);

        $this->assertSame(11, User::count());
        $this->assertSame(0, User::where('email', 'not like', '%@demo.test')->count());
        $this->assertSame('admin', User::where('email', 'coordinator@demo.test')->value('role'));
    }
}
