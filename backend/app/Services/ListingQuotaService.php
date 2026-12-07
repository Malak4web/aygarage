<?php

namespace App\Services;

use App\Models\Product;
use App\Models\UsedBike;
use App\Models\User;
use App\Models\UserSubscription;

class ListingQuotaService
{
    public const FREE_LIMIT = 1;

    public static function forUser(User $user): array
    {
        $productsCount = Product::where('user_id', $user->id)
            ->where('approval_status', '!=', 'rejected')
            ->count();

        $bikesCount = UsedBike::where('user_id', $user->id)
            ->where('approval_status', '!=', 'rejected')
            ->count();

        $usedCount = $productsCount + $bikesCount;

        $activeSubscriptions = UserSubscription::where('user_id', $user->id)
            ->where('status', 'active')
            ->where(function ($q) {
                $q->whereNull('ends_at')->orWhere('ends_at', '>', now());
            })
            ->with('package')
            ->orderByDesc('ends_at')
            ->get();

        $isUnlimited = false;
        $bonusLimit = 0;

        foreach ($activeSubscriptions as $sub) {
            if (!$sub->package) {
                continue;
            }
            if ((int) $sub->package->max_listings === 0) {
                $isUnlimited = true;
            } else {
                $bonusLimit += (int) $sub->package->max_listings;
            }
        }

        $totalLimit = $isUnlimited ? null : (self::FREE_LIMIT + $bonusLimit);
        $remainingCount = $isUnlimited ? null : max(0, $totalLimit - $usedCount);
        $canCreate = $isUnlimited || ($usedCount < $totalLimit);

        $latestActive = $activeSubscriptions->first();
        $pendingSub = UserSubscription::where('user_id', $user->id)
            ->where('status', 'pending')
            ->with('package')
            ->latest()
            ->first();

        return [
            'freeLimit' => self::FREE_LIMIT,
            'bonusLimit' => $bonusLimit,
            'totalLimit' => $totalLimit,
            'isUnlimited' => $isUnlimited,
            'usedCount' => $usedCount,
            'productsCount' => $productsCount,
            'bikesCount' => $bikesCount,
            'remainingCount' => $remainingCount,
            'canCreate' => $canCreate,
            'requiresPackage' => !$canCreate,
            'activeSubscription' => $latestActive ? [
                'id' => $latestActive->id,
                'packageName' => $latestActive->package?->name,
                'quotaLabel' => $latestActive->package?->quota_label,
                'endsAt' => $latestActive->ends_at?->format('Y-m-d'),
            ] : null,
            'pendingSubscription' => $pendingSub ? [
                'id' => $pendingSub->id,
                'packageName' => $pendingSub->package?->name,
                'statusLabel' => $pendingSub->status_label,
                'createdAt' => $pendingSub->created_at?->format('Y-m-d'),
            ] : null,
        ];
    }
}
