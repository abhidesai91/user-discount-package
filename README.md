# Laravel User Discounts

A reusable Laravel package for user-level discounts with deterministic stacking, per-user usage caps, and auditing.

Features:
- Assign and revoke discounts per user
- Apply discounts deterministically (configurable stacking order)
- Enforce per-user usage caps
- Ignore inactive/expired/not-yet-started discounts
- Rounding configuration
- Audit trail + events for assign/revoke/apply
- Ready-to-run package test suite with Orchestra Testbench

## Requirements
- PHP >= 8.2
- Laravel 10 or 11

## Installation

```bash
composer require vendor/laravel-user-discounts
```

The service provider is auto-discovered.

### Migrations
This package auto-loads its migrations. Just run:

```bash
php artisan migrate
```

### Publish config (optional)

```bash
php artisan vendor:publish --provider="Vendor\UserDiscounts\DiscountsServiceProvider" --tag=config
```

This will publish `config/discounts.php`:

```php
return [
    'stacking_order' => ['percent', 'fixed'], // Order of operations
    'max_percentage' => 50,                   // Cap total percent applied (0..100)
    'rounding' => [
        'mode' => 'nearest',                  // nearest | up | down
        'precision' => 2,                     // decimal precision
    ],
];
```

## Data model
Tables created by the package migrations:
- `discounts`: code, type (percent|fixed), value (decimal), active (bool), starts_at, expires_at, per_user_limit, meta
- `user_discounts`: user_id, discount_id, used_count
- `discount_audits`: user_id, discount_id, action (assigned|revoked|applied), payload JSON

## Usage

Resolve the manager from the container (either binding works):

```php
$manager = app('user-discounts');
// or
$manager = app(\Vendor\UserDiscounts\Services\DiscountManager::class);
```

### Create discounts
You can seed or create discounts anywhere (e.g., tinker):

```php
use Vendor\UserDiscounts\Models\Discount;

$tenPercent = Discount::create([
    'code' => 'TENOFF',
    'type' => 'percent',
    'value' => 10,
    'active' => true,
]);

$fixed5 = Discount::create([
    'code' => 'LESS5',
    'type' => 'fixed',
    'value' => 5,
    'active' => true,
]);
```

### Assign a discount to a user
`$user` can be a User model or just the user ID.

```php
$manager->assign($user, $tenPercent);
$manager->assign($user, $fixed5);
```

An `assigned` audit row is recorded and `DiscountAssigned` event is fired.

### Check eligibility
Returns `true` if assigned, active, within dates, and under per-user limit.

```php
$eligible = $manager->eligibleFor($user, $tenPercent);
```

### Apply discounts
Deterministic stacking based on `config('discounts.stacking_order')`.
Respects `max_percentage` for percent-type discounts (total cap), applies rounding, and increments usage atomically per discount.

```php
$result = $manager->apply($user, 100.00);
// [
//   'final'   => 85.00,       // example
//   'applied' => [discountId => amountApplied, ...],
//   'base'    => 100.00,
// ]
```

An `applied` audit row is recorded per discount applied and `DiscountApplied` is fired.

### Revoke a discount
Removes the user->discount link, records an audit, and fires `DiscountRevoked`.

```php
$manager->revoke($user, $tenPercent);
```

## Events
You can listen to these events in your app (e.g., `app/Providers/EventServiceProvider.php`):

- `Vendor\UserDiscounts\Events\DiscountAssigned`
- `Vendor\UserDiscounts\Events\DiscountRevoked`
- `Vendor\UserDiscounts\Events\DiscountApplied`

Example listener registration:

```php
protected $listen = [
    Vendor\UserDiscounts\Events\DiscountApplied::class => [
        App\Listeners\LogDiscountApplication::class,
    ],
];
```

## Concurrency and determinism
- The `apply` method runs inside a DB transaction.
- Assigned records are locked (`FOR UPDATE`) before usage is incremented.
- Application order is deterministic: first by type order from config, then by ID.
- Per-user usage limits are enforced atomically.

Note: If you require idempotent application keyed by an external context (e.g., an order ID), you can extend `discount_audits` with a unique constraint like `(user_id, context_key)` and check it before applying.

## Testing the package (package repo)
This repository is set up with Orchestra Testbench and in-memory SQLite.

1. Install dev dependencies:
```bash
composer install
```
2. Run tests:
```bash
php vendor/bin/phpunit -v
```

Run a single test or method:
```bash
php vendor/bin/phpunit tests/DiscountUsageTest.php -v
php vendor/bin/phpunit --filter test_max_percentage_cap_limits_total_discount
```

If you see an SQLite driver error, enable `sqlite3` and `pdo_sqlite` in your `php.ini`.

## Using in your Laravel app
- Require the package via Composer
- Run `php artisan migrate`
- Optionally publish config and adjust stacking, caps, and rounding
- Create discounts, assign to users, and call `apply($user, $amount)` where you price orders

## License
MIT

