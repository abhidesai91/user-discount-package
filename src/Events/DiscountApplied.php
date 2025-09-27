<?php
namespace Vendor\UserDiscounts\Events;

use Vendor\UserDiscounts\Models\Discount;

class DiscountApplied
{
    public function __construct(public Discount $discount, public $user, public array $meta = []) {}
}
