<?php
namespace Vendor\UserDiscounts\Events;

use Vendor\UserDiscounts\Models\Discount;

class DiscountAssigned
{
    public function __construct(public Discount $discount, public $user) {}
}
