<?php
namespace Vendor\UserDiscounts\Models;

use Illuminate\Database\Eloquent\Model;

class UserDiscount extends Model
{
    protected $guarded = [];

    public function discount()
    {
        return $this->belongsTo(Discount::class);
    }
}
