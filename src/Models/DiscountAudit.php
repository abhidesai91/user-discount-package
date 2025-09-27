<?php
namespace Vendor\UserDiscounts\Models;

use Illuminate\Database\Eloquent\Model;

class DiscountAudit extends Model
{
    protected $guarded = [];
    protected $casts = ['payload' => 'array'];
}
