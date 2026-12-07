<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class QuotationRevisionResponsible
{
    /**
     * @return Builder<User>
     */
    public static function eligibleUsers(): Builder
    {
        return User::query()->superAdministrators();
    }

    /**
     * @return array<int, array{id: int, name: string}>
     */
    public static function options(): array
    {
        return self::eligibleUsers()
            ->visibleTo(auth()->user())
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (User $user): array => ['id' => $user->id, 'name' => $user->name])
            ->values()
            ->all();
    }
}
