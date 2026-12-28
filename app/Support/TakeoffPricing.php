<?php

namespace App\Support;

use App\Models\Takeoff;
use App\Models\TakeoffCost;
use App\Models\TakeoffGroup;
use App\Models\TakeoffOpening;
use App\Models\TakeoffOpeningInclusion;

class TakeoffPricing
{
    /**
     * @return array{
     *     cost: string,
     *     selling: string,
     *     profit: string,
     *     margin: ?string,
     *     openings: array<int, array{cost: string, selling: string, profit: string, margin: ?string}>,
     *     groups: array<int, array{cost: string, selling: string, profit: string, margin: ?string, quantity: string}>
     * }
     */
    public static function summarize(Takeoff $takeoff): array
    {
        $takeoff->loadMissing(['openings.costs', 'openings.inclusions', 'openings.supplierQuotations', 'groups.costs', 'groups.openings.inclusions', 'groups.openings.supplierQuotations']);

        $openings = [];
        $groups = [];
        $totalCost = '0.00';
        $totalSelling = '0.00';
        $groupedIds = [];

        foreach ($takeoff->groups as $group) {
            $estimate = self::group($takeoff, $group);
            $groups[$group->id] = $estimate;
            $totalCost = TakeoffMoney::add($totalCost, $estimate['cost']);
            $totalSelling = TakeoffMoney::add($totalSelling, $estimate['selling']);

            foreach ($group->openings as $opening) {
                $groupedIds[$opening->id] = true;
            }
        }

        foreach ($takeoff->openings as $opening) {
            $estimate = self::opening($takeoff, $opening);
            $openings[$opening->id] = $estimate;

            if (! isset($groupedIds[$opening->id]) && $opening->disposition === 'active') {
                $totalCost = TakeoffMoney::add($totalCost, $estimate['cost']);
                $totalSelling = TakeoffMoney::add($totalSelling, $estimate['selling']);
            }
        }

        $profit = TakeoffMoney::sub($totalSelling, $totalCost);

        return [
            'cost' => $totalCost,
            'selling' => $totalSelling,
            'profit' => $profit,
            'margin' => TakeoffMoney::marginRatio($profit, $totalSelling),
            'openings' => $openings,
            'groups' => $groups,
        ];
    }

    /**
     * @return array{cost: string, selling: string, profit: string, margin: ?string}
     */
    public static function opening(Takeoff $takeoff, TakeoffOpening $opening): array
    {
        $opening->loadMissing(['costs', 'inclusions', 'supplierQuotations']);
        $estimate = self::withProductTotal($takeoff, $opening, self::fromCosts($takeoff, $opening->costs, (string) $opening->quantity));

        if ($opening->price_override === null || $opening->price_override === '') {
            return $estimate;
        }

        $selling = TakeoffMoney::money($opening->price_override);
        $profit = TakeoffMoney::sub($selling, $estimate['cost']);

        return [
            'cost' => $estimate['cost'],
            'selling' => $selling,
            'profit' => $profit,
            'margin' => TakeoffMoney::marginRatio($profit, $selling),
        ];
    }

    /**
     * @return array{cost: string, selling: string, profit: string, margin: ?string, quantity: string}
     */
    public static function group(Takeoff $takeoff, TakeoffGroup $group): array
    {
        $quantity = '0.00';

        foreach ($group->openings as $opening) {
            if ($opening->disposition !== 'active') {
                continue;
            }

            $quantity = TakeoffMoney::add($quantity, $opening->quantity);
        }

        if ($group->costs->isNotEmpty()) {
            $estimate = self::fromCosts($takeoff, $group->costs, $quantity);

            foreach ($group->openings as $opening) {
                if ($opening->disposition !== 'active') {
                    continue;
                }

                $opening->loadMissing(['inclusions', 'supplierQuotations']);
                $estimate = self::withProductTotal($takeoff, $opening, $estimate);
            }
        } else {
            $cost = '0.00';
            $selling = '0.00';

            foreach ($group->openings as $opening) {
                if ($opening->disposition !== 'active') {
                    continue;
                }

                $member = self::opening($takeoff, $opening);
                $cost = TakeoffMoney::add($cost, $member['cost']);
                $selling = TakeoffMoney::add($selling, $member['selling']);
            }

            $profit = TakeoffMoney::sub($selling, $cost);
            $estimate = [
                'cost' => $cost,
                'selling' => $selling,
                'profit' => $profit,
                'margin' => TakeoffMoney::marginRatio($profit, $selling),
            ];
        }

        $estimate['quantity'] = $quantity;

        return $estimate;
    }

    /**
     * @param  iterable<int, TakeoffCost>  $costs
     * @return array{cost: string, selling: string, profit: string, margin: ?string}
     */
    public static function fromCosts(Takeoff $takeoff, iterable $costs, string $quantity): array
    {
        $costTotal = '0.00';
        $sellingTotal = '0.00';

        foreach ($costs as $cost) {
            $amount = self::rowAmount($cost);
            $extended = $cost->basis === 'per_unit'
                ? TakeoffMoney::mul($amount, $quantity)
                : $amount;
            $costTotal = TakeoffMoney::add($costTotal, $extended);

            if (self::isFee($cost)) {
                continue;
            }

            $sellingTotal = TakeoffMoney::add(
                $sellingTotal,
                TakeoffMoney::selling(
                    $extended,
                    self::method($takeoff, $cost),
                    self::markupRate($takeoff, $cost),
                    self::marginRate($takeoff, $cost),
                ),
            );
        }

        $profit = TakeoffMoney::sub($sellingTotal, $costTotal);

        return [
            'cost' => $costTotal,
            'selling' => $sellingTotal,
            'profit' => $profit,
            'margin' => TakeoffMoney::marginRatio($profit, $sellingTotal),
        ];
    }

    /**
     * @param  array{cost: string, selling: string, profit: string, margin: ?string}  $estimate
     * @return array{cost: string, selling: string, profit: string, margin: ?string}
     */
    private static function withProductTotal(Takeoff $takeoff, TakeoffOpening $opening, array $estimate): array
    {
        $extended = TakeoffMoney::mul(self::productTotal($opening), (string) $opening->quantity);

        if (TakeoffMoney::comp($extended, '0') === 0) {
            return $estimate;
        }

        $cost = TakeoffMoney::add($estimate['cost'], $extended);
        $selling = TakeoffMoney::add(
            $estimate['selling'],
            TakeoffMoney::selling(
                $extended,
                (string) ($takeoff->pricing_method ?: 'markup'),
                $takeoff->markup_rate !== null ? (string) $takeoff->markup_rate : null,
                $takeoff->margin_rate !== null ? (string) $takeoff->margin_rate : null,
            ),
        );
        $profit = TakeoffMoney::sub($selling, $cost);

        return [
            'cost' => $cost,
            'selling' => $selling,
            'profit' => $profit,
            'margin' => TakeoffMoney::marginRatio($profit, $selling),
        ];
    }

    private static function productTotal(TakeoffOpening $opening): string
    {
        $approved = $opening->supplierQuotations->first(
            fn ($quote): bool => ($quote->pivot->decision ?? null) === 'approved',
        );

        if ($approved === null) {
            return '0.00';
        }

        $total = '0.00';

        foreach ($opening->inclusions as $item) {
            if ($item->inclusion !== TakeoffOpeningInclusion::INCLUDED || (int) $item->supplier_quotation_id !== (int) $approved->id) {
                continue;
            }

            if ($item->unit_price === null || $item->unit_price === '') {
                continue;
            }

            $total = TakeoffMoney::add($total, $item->unit_price);
        }

        return $total;
    }

    /**
     * Keep the same profit percent when the cost changes.
     * A $100 cost sold at $103 stays a 3% profit when the cost becomes $110: $113.30.
     */
    public static function sellingKeptAtProfit(string $oldCost, string $oldSelling, string $newCost): ?string
    {
        if (TakeoffMoney::comp($oldCost, '0') <= 0 || TakeoffMoney::comp($newCost, $oldCost) === 0) {
            return null;
        }

        $ratio = bcdiv(TakeoffMoney::raw($oldSelling), TakeoffMoney::raw($oldCost), 8);

        return TakeoffMoney::money(bcmul(TakeoffMoney::raw($newCost), $ratio, 8));
    }

    public static function rowAmount(TakeoffCost $cost): string
    {
        if ($cost->kind === 'labor') {
            return TakeoffMoney::mul($cost->labor_hours ?? '0', $cost->hourly_rate ?? '0');
        }

        return TakeoffMoney::money($cost->amount ?? '0');
    }

    private static function isFee(TakeoffCost $cost): bool
    {
        return $cost->kind === 'transaction_fee' || $cost->price_scope === 'fee';
    }

    private static function method(Takeoff $takeoff, TakeoffCost $cost): string
    {
        if ($cost->price_scope !== 'install') {
            return (string) $takeoff->pricing_method;
        }

        $installMethod = $takeoff->install_pricing_method ?: 'markup';
        $hasInstallRate = $installMethod === 'margin'
            ? $takeoff->install_margin_rate !== null
            : $takeoff->install_markup_rate !== null;

        return $hasInstallRate ? (string) $installMethod : (string) $takeoff->pricing_method;
    }

    private static function markupRate(Takeoff $takeoff, TakeoffCost $cost): ?string
    {
        if ($cost->price_scope === 'install' && $takeoff->install_markup_rate !== null) {
            return (string) $takeoff->install_markup_rate;
        }

        return $takeoff->markup_rate !== null ? (string) $takeoff->markup_rate : null;
    }

    private static function marginRate(Takeoff $takeoff, TakeoffCost $cost): ?string
    {
        if ($cost->price_scope === 'install' && $takeoff->install_margin_rate !== null) {
            return (string) $takeoff->install_margin_rate;
        }

        return $takeoff->margin_rate !== null ? (string) $takeoff->margin_rate : null;
    }
}
