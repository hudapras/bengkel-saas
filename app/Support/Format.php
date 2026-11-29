<?php

namespace App\Support;

use Carbon\CarbonInterface;

class Format
{
    public static function rupiah(float|int|string|null $amount): string
    {
        $numeric = (float) ($amount ?? 0);

        return 'Rp '.number_format($numeric, 0, ',', '.');
    }

    public static function tanggal(?CarbonInterface $date, ?string $timezone = null): string
    {
        if (! $date) {
            return '-';
        }

        $tz = $timezone ?? app(TenantContext::class)->branch()?->timezone
            ?? app(TenantContext::class)->tenant()?->timezone
            ?? config('bms.default_timezone', 'Asia/Jakarta');

        return $date->copy()->timezone($tz)->locale('id')->translatedFormat('d M Y');
    }

    public static function tanggalWaktu(?CarbonInterface $date, ?string $timezone = null): string
    {
        if (! $date) {
            return '-';
        }

        $tz = $timezone ?? app(TenantContext::class)->branch()?->timezone
            ?? app(TenantContext::class)->tenant()?->timezone
            ?? config('bms.default_timezone', 'Asia/Jakarta');

        return $date->copy()->timezone($tz)->locale('id')->translatedFormat('d M Y, H:i');
    }
}
