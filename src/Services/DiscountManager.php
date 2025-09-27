<?php
namespace Vendor\UserDiscounts\Services;

use Vendor\UserDiscounts\Models\Discount;
use Vendor\UserDiscounts\Models\UserDiscount;
use Vendor\UserDiscounts\Models\DiscountAudit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

class DiscountManager
{
    public function assign($user, Discount $discount): UserDiscount
    {
        $userId = is_object($user) ? $user->getAuthIdentifier() : $user;
        $ud = UserDiscount::firstOrCreate(
            ['user_id' => $userId, 'discount_id' => $discount->id],
            ['used_count' => 0]
        );

        DiscountAudit::create([
            'user_id' => $userId,
            'discount_id' => $discount->id,
            'action' => 'assigned'
        ]);

        Event::dispatch(new \Vendor\UserDiscounts\Events\DiscountAssigned($discount, $user));
        return $ud;
    }

    public function revoke($user, Discount $discount): void
    {
        $userId = is_object($user) ? $user->getAuthIdentifier() : $user;
        UserDiscount::where('user_id', $userId)
            ->where('discount_id', $discount->id)
            ->delete();

        DiscountAudit::create([
            'user_id' => $userId,
            'discount_id' => $discount->id,
            'action' => 'revoked'
        ]);

        Event::dispatch(new \Vendor\UserDiscounts\Events\DiscountRevoked($discount, $user));
    }

    public function eligibleFor($user, Discount $discount): bool
    {
        if (!$discount->isValid()) return false;
        $userId = is_object($user) ? $user->getAuthIdentifier() : $user;
        $ud = UserDiscount::where('user_id', $userId)
            ->where('discount_id', $discount->id)
            ->first();

        if (!$ud) return false;
        if ($discount->per_user_limit && $ud->used_count >= $discount->per_user_limit) return false;

        return true;
    }

    public function apply($user, $baseAmount): array
    {
        $userId = is_object($user) ? $user->getAuthIdentifier() : $user;

        $assigned = UserDiscount::with('discount')
            ->where('user_id', $userId)
            ->get()
            ->map(fn($ud) => $ud->discount)
            ->filter();

        $valid = $assigned->filter(fn(Discount $d) => $d->isValid());
        $order = config('discounts.stacking_order', ['percent','fixed']);
        $sorted = $valid->sortBy(fn(Discount $d) => (array_search($d->type, $order) ?: 999) * 100000 + $d->id)->values();

        $remaining = (float) $baseAmount;
        $applied = [];
        $totalPercent = 0.0;
        $maxPercentage = config('discounts.max_percentage');

        return DB::transaction(function () use ($userId, $sorted, $baseAmount, &$applied, &$remaining, &$totalPercent, $maxPercentage) {
            foreach ($sorted as $discount) {
                if (!$discount->isValid()) continue;

                $ud = UserDiscount::where('user_id', $userId)
                    ->where('discount_id', $discount->id)
                    ->lockForUpdate()
                    ->first();

                if (!$ud) continue;
                if ($discount->per_user_limit && $ud->used_count >= $discount->per_user_limit) continue;

                $appliedAmount = 0.0;
                if ($discount->type === 'percent') {
                    $allowedPercent = $discount->value;
                    if (is_numeric($maxPercentage)) {
                        if ($totalPercent >= $maxPercentage) continue;
                        $space = $maxPercentage - $totalPercent;
                        $allowedPercent = min($allowedPercent, $space);
                    }
                    $appliedAmount = round($baseAmount * ($allowedPercent / 100), 8);
                    $totalPercent += $allowedPercent;
                } else {
                    $appliedAmount = min($remaining, (float)$discount->value);
                }

                if ($appliedAmount <= 0) continue;

                $roundMode = config('discounts.rounding.mode', 'nearest');
                $precision = config('discounts.rounding.precision', 2);
                $appliedAmount = $this->roundAmount($appliedAmount, $roundMode, $precision);

                $remaining -= $appliedAmount;

                $updated = UserDiscount::where('id', $ud->id)
                    ->where('used_count', '<', $discount->per_user_limit ?? PHP_INT_MAX)
                    ->lockForUpdate()
                    ->update(['used_count' => DB::raw('used_count + 1')]);

                if ($discount->per_user_limit && !$updated) continue;

                DiscountAudit::create([
                    'user_id' => $userId,
                    'discount_id' => $discount->id,
                    'action' => 'applied',
                    'payload' => ['applied_amount' => $appliedAmount, 'base' => $baseAmount],
                ]);

                Event::dispatch(new \Vendor\UserDiscounts\Events\DiscountApplied($discount, $userId, ['applied_amount' => $appliedAmount]));
                $applied[$discount->id] = $appliedAmount;

                if ($remaining <= 0) break;
            }

            $final = max(0, $baseAmount - array_sum($applied));
            return ['final' => $final, 'applied' => $applied, 'base' => $baseAmount];
        });
    }

    protected function roundAmount(float $value, string $mode, int $precision): float
    {
        $factor = pow(10, $precision);
        switch ($mode) {
            case 'up': return ceil($value * $factor) / $factor;
            case 'down': return floor($value * $factor) / $factor;
            case 'nearest':
            default: return round($value, $precision);
        }
    }
}
