<?php
namespace Vendor\UserDiscounts\Tests;

use Orchestra\Testbench\TestCase;
use Vendor\UserDiscounts\DiscountsServiceProvider;
use Vendor\UserDiscounts\Models\Discount;
use Vendor\UserDiscounts\Services\DiscountManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

class DiscountUsageTest extends TestCase
{
    use RefreshDatabase;

    protected function getPackageProviders($app)
    {
        return [DiscountsServiceProvider::class];
    }

    protected function defineDatabaseMigrations()
    {
        // Bring in Laravel's default users table + our package migrations
        $this->loadLaravelMigrations();
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
    }

    public function test_per_user_usage_limit_enforced_when_applying()
    {
        // Create a bare user row instead of relying on app factories
        $uid = DB::table('users')->insertGetId([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => bcrypt('secret'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $discount = Discount::create([
            'code' => 'TEST10',
            'type' => 'percent',
            'value' => 10,
            'active' => true,
            'per_user_limit' => 1,
        ]);

        $manager = new DiscountManager();
        $manager->assign($uid, $discount);

        $res1 = $manager->apply($uid, 100.00);
        $this->assertEquals(90.00, $res1['final']);

        $res2 = $manager->apply($uid, 100.00);
        $this->assertEquals(100.00, $res2['final']);
    }

    public function test_inactive_discount_is_ignored()
    {
        $uid = DB::table('users')->insertGetId([
            'name' => 'Inactive User',
            'email' => 'inactive@example.com',
            'password' => bcrypt('secret'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $discount = Discount::create([
            'code' => 'INACTIVE',
            'type' => 'percent',
            'value' => 50,
            'active' => false,
        ]);

        $manager = new DiscountManager();
        $manager->assign($uid, $discount);

        $res = $manager->apply($uid, 100.00);
        $this->assertEquals(100.00, $res['final']);
    }

    public function test_expired_discount_is_ignored()
    {
        $uid = DB::table('users')->insertGetId([
            'name' => 'Expired User',
            'email' => 'expired@example.com',
            'password' => bcrypt('secret'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $discount = Discount::create([
            'code' => 'EXPIRED',
            'type' => 'percent',
            'value' => 50,
            'active' => true,
            'expires_at' => now()->subDay(),
        ]);

        $manager = new DiscountManager();
        $manager->assign($uid, $discount);

        $res = $manager->apply($uid, 100.00);
        $this->assertEquals(100.00, $res['final']);
    }

    public function test_future_discount_is_ignored_until_started()
    {
        $uid = DB::table('users')->insertGetId([
            'name' => 'Future User',
            'email' => 'future@example.com',
            'password' => bcrypt('secret'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $discount = Discount::create([
            'code' => 'FUTURE',
            'type' => 'percent',
            'value' => 25,
            'active' => true,
            'starts_at' => now()->addDay(),
        ]);

        $manager = new DiscountManager();
        $manager->assign($uid, $discount);

        $res = $manager->apply($uid, 100.00);
        $this->assertEquals(100.00, $res['final']);
    }


    public function test_max_percentage_cap_limits_total_discount()
    {
        // Cap total percent at 25%
        config()->set('discounts.max_percentage', 25);

        $uid = DB::table('users')->insertGetId([
            'name' => 'Cap User',
            'email' => 'cap@example.com',
            'password' => bcrypt('secret'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Two percent discounts: 10% and 20% => capped at 25% total
        $d1 = Discount::create(['code' => 'P10', 'type' => 'percent', 'value' => 10, 'active' => true]);
        $d2 = Discount::create(['code' => 'P20', 'type' => 'percent', 'value' => 20, 'active' => true]);

        $manager = new DiscountManager();
        $manager->assign($uid, $d1);
        $manager->assign($uid, $d2);

        $res = $manager->apply($uid, 100.00);
        $this->assertEquals(75.00, $res['final']);
    }

}
