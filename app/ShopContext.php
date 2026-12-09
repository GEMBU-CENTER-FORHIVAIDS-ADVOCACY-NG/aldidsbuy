<?php

namespace App;

use App\Models\Team;
use Illuminate\Support\Facades\Auth;

/**
 * Holds the "current shop" for the request/job. Set by ResolveCurrentShop
 * middleware during HTTP requests, explicitly in console/tests/seeders.
 */
class ShopContext
{
    private ?Team $shop = null;

    public function set(?Team $shop): void
    {
        $this->shop = $shop;
    }

    public function get(): ?Team
    {
        return $this->shop;
    }

    public function id(): ?int
    {
        return $this->shop?->id;
    }

    public function clear(): void
    {
        $this->shop = null;
    }

    /** Resolve from the authenticated user's current_team_id / first membership. */
    public function resolveForUser(): ?Team
    {
        $user = Auth::user();
        if (! $user) {
            return $this->shop;
        }
        if ($user->current_team_id && $user->teams->contains('id', $user->current_team_id)) {
            return $user->teams->firstWhere('id', $user->current_team_id);
        }
        $first = $user->teams->first();
        if ($first && $user->current_team_id !== $first->id) {
            $user->forceFill(['current_team_id' => $first->id])->saveQuietly();
        }

        return $first;
    }
}
