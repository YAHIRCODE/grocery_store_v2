<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Los datos se guardan en UTC, pero "hoy" y "cada día" son los de la tienda.
 */
class BusinessDay
{
    public static function zone(): string
    {
        return config('app.business_timezone');
    }

    public static function now(): Carbon
    {
        return Carbon::now(self::zone());
    }

    public static function local(CarbonInterface $date): CarbonInterface
    {
        return $date->copy()->setTimezone(self::zone());
    }

    /** Inicio (en UTC) de una fecha de la tienda, 'Y-m-d'. */
    public static function startUtc(string $date): Carbon
    {
        return Carbon::parse($date, self::zone())->startOfDay()->utc();
    }

    /** Fin (en UTC) de una fecha de la tienda, 'Y-m-d'. */
    public static function endUtc(string $date): Carbon
    {
        return Carbon::parse($date, self::zone())->endOfDay()->utc();
    }

    /** Desde hace $daysBack días hasta el final de hoy, en UTC. */
    public static function range(int $daysBack = 0): array
    {
        return [
            self::startUtc(self::now()->subDays($daysBack)->toDateString()),
            self::endUtc(self::now()->toDateString()),
        ];
    }

    /**
     * Expresión SQL con la fecha de la tienda de una columna en UTC.
     * Usa el desfase actual para no depender de las tablas de zonas de MySQL
     * (México ya no tiene horario de verano).
     */
    public static function sqlDate(string $column): string
    {
        $offset = self::now()->format('P');

        return "DATE(CONVERT_TZ({$column}, '+00:00', '{$offset}'))";
    }
}
