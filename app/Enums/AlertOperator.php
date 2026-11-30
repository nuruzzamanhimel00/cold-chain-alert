<?php

namespace App\Enums;

enum AlertOperator: string
{
    case Above = '>';
    case Below = '<';

    /**
     * Whether the value breaks a rule with this threshold.
     */
    public function isBroken(float $value, float $threshold): bool
    {
        return match ($this) {
            self::Above => $value > $threshold,
            self::Below => $value < $threshold,
        };
    }

    /**
     * The comparison that finds values which do not break the rule.
     */
    public function withinLimitComparison(): string
    {
        return match ($this) {
            self::Above => '<=',
            self::Below => '>=',
        };
    }
}
