<?php

declare(strict_types=1);

namespace App\Data;

/** Exact scale for validated ETB amounts and percentage inputs. */
final class Hundredths
{
    public static function parse(string $value): int
    {
        if (! preg_match('/^(0|[1-9][0-9]{0,12})(\.[0-9]{1,2})?$/D', $value)) {
            throw new \DomainException('Invalid decimal precision or range.');
        }
        [$whole,$fraction] = explode('.', $value.'.');

        return 100 * (int) $whole + (int) str_pad($fraction, 2, '0');
    }

    public static function format(?int $value): string
    {
        return $value === null ? '' : sprintf('%d.%02d', intdiv($value, 100), $value % 100);
    }
}
