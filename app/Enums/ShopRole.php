<?php

namespace App\Enums;

enum ShopRole: string
{
    case Owner = 'owner';
    case Manager = 'manager';
    case Cashier = 'cashier';
    case StockKeeper = 'stock_keeper';

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Owner',
            self::Manager => 'Manager',
            self::Cashier => 'Cashier',
            self::StockKeeper => 'Stock Keeper',
        };
    }

    /** Accept the enum itself (cast attribute) or its backing string (pivot). */
    public static function fromMixed(mixed $value): ?self
    {
        return match (true) {
            $value instanceof self => $value,
            is_string($value), is_int($value) => self::tryFrom($value),
            default => null,
        };
    }

    /** @return string[] */
    public function permissions(): array
    {
        return config('shop.roles.'.$this->value, []);
    }

    public function allows(string $permission): bool
    {
        $permissions = $this->permissions();

        return in_array('*', $permissions, true) || in_array($permission, $permissions, true);
    }

    /** @return self[] */
    public static function casesAllowing(string $permission): array
    {
        return array_values(array_filter(self::cases(), fn (self $r) => $r->allows($permission)));
    }
}
