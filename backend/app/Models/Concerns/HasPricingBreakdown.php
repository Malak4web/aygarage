<?php

namespace App\Models\Concerns;

trait HasPricingBreakdown
{
    public static function bootHasPricingBreakdown(): void
    {
        static::saving(function ($model) {
            $model->place_fee_type = $model->place_fee_type ?: 'fixed';
            $model->place_fee_value = ($model->place_fee_value === null || $model->place_fee_value === '') ? 0 : $model->place_fee_value;
            $model->maintenance_fee_type = $model->maintenance_fee_type ?: 'fixed';
            $model->maintenance_fee_value = ($model->maintenance_fee_value === null || $model->maintenance_fee_value === '') ? 0 : $model->maintenance_fee_value;

            if ($model->original_price !== null && $model->original_price !== '') {
                $breakdown = static::calculatePricingBreakdown(
                    (float) $model->original_price,
                    (string) ($model->place_fee_type ?: 'fixed'),
                    (float) ($model->place_fee_value ?? 0),
                    (string) ($model->maintenance_fee_type ?: 'fixed'),
                    (float) ($model->maintenance_fee_value ?? 0),
                );
                $model->price = (int) round($breakdown['final_price']);
            }
        });
    }

    /**
     * Calculate customer price and share breakdown from original price + place fee + maintenance fee.
     *
     * @return array{original: float, place_share: float, maintenance_share: float, final_price: float}
     */
    public static function calculatePricingBreakdown(
        float $originalPrice,
        string $placeFeeType = 'fixed',
        float $placeFeeValue = 0,
        string $maintenanceFeeType = 'fixed',
        float $maintenanceFeeValue = 0,
    ): array {
        $base = max(0, $originalPrice);
        $placeVal = max(0, $placeFeeValue);
        $maintVal = max(0, $maintenanceFeeValue);

        $placeShare = $placeFeeType === 'percent'
            ? round($base * ($placeVal / 100), 2)
            : round($placeVal, 2);

        $maintenanceShare = $maintenanceFeeType === 'percent'
            ? round($base * ($maintVal / 100), 2)
            : round($maintVal, 2);

        return [
            'original' => round($base, 2),
            'place_share' => $placeShare,
            'maintenance_share' => $maintenanceShare,
            'final_price' => round($base + $placeShare + $maintenanceShare, 2),
        ];
    }

    /**
     * Get the resolved unit pricing breakdown for this model (falls back cleanly if original_price is null).
     *
     * @return array{original: float, place_share: float, maintenance_share: float, final_price: float}
     */
    public function getPricingBreakdown(?float $overrideUnitPrice = null): array
    {
        if ($this->original_price !== null) {
            $breakdown = static::calculatePricingBreakdown(
                (float) $this->original_price,
                (string) ($this->place_fee_type ?: 'fixed'),
                (float) ($this->place_fee_value ?? 0),
                (string) ($this->maintenance_fee_type ?: 'fixed'),
                (float) ($this->maintenance_fee_value ?? 0),
            );

            // If an option overrides unit price (e.g., 4L oil option), scale proportionally
            if ($overrideUnitPrice !== null && $breakdown['final_price'] > 0 && abs($overrideUnitPrice - $breakdown['final_price']) > 0.01) {
                $ratio = $overrideUnitPrice / $breakdown['final_price'];
                return [
                    'original' => round($breakdown['original'] * $ratio, 2),
                    'place_share' => round($breakdown['place_share'] * $ratio, 2),
                    'maintenance_share' => round($breakdown['maintenance_share'] * $ratio, 2),
                    'final_price' => round($overrideUnitPrice, 2),
                ];
            }

            return $breakdown;
        }

        $unit = $overrideUnitPrice ?? (float) ($this->price ?? 0);

        return [
            'original' => round($unit, 2),
            'place_share' => 0.0,
            'maintenance_share' => 0.0,
            'final_price' => round($unit, 2),
        ];
    }

    public function getPlaceFeeAmountAttribute(): float
    {
        return $this->getPricingBreakdown()['place_share'];
    }

    public function getMaintenanceFeeAmountAttribute(): float
    {
        return $this->getPricingBreakdown()['maintenance_share'];
    }
}
