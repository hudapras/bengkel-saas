<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class NormalizeIndonesianNumbers
{
    /**
     * Daftar field numerik form Web yang mendukung normalisasi pemisah ribuan titik (.) & desimal koma (,) Indonesia.
     *
     * @var list<string>
     */
    private const NUMERIC_FIELDS = [
        'amount',
        'price',
        'unit_price',
        'base_price',
        'fixed_amount',
        'discount_amount',
        'cost_price',
        'selling_price',
        'default_min_stock',
        'min_stock',
        'unit_cost',
        'physical_qty',
        'qty_ordered',
        'qty_requested',
        'qty_dispatched',
        'qty_received',
        'percentage_value',
        'tax_percentage',
        'tax_rate',
        'qty',
        'finding_qty',
        'finding_unit_price',
        'odometer',
        'odometer_out',
        'odometer_value',
        'current_odometer',
        'approval_limit_amount',
        'approval_limit',
        'credit_limit',
        'payment_term_days',
        'service_interval_km',
        'service_interval_months',
        'standard_duration_minutes',
        'estimated_minutes',
        'duration_minutes',
        'payment_deadline_minutes',
        'refundable_before_hours',
        'slot_capacity_per_hour',
        'max_branches',
        'max_branches_override',
        'trial_days',
        'duration_months',
        'production_year',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isJson() || $request->is('api/*') || $request->isMethodSafe()) {
            return $next($request);
        }

        $inputs = $request->all();
        $modified = false;

        $inputs = $this->normalizeRecursive($inputs, $modified);

        if ($modified) {
            $request->merge($inputs);
        }

        return $next($request);
    }

    /**
     * @param  array<int|string, mixed>  $data
     * @return array<int|string, mixed>
     */
    private function normalizeRecursive(array $data, bool &$modified): array
    {
        foreach ($data as $key => $val) {
            if (is_array($val)) {
                $data[$key] = $this->normalizeRecursive($val, $modified);
            } elseif (is_string($key) && is_string($val) && in_array($key, self::NUMERIC_FIELDS, true)) {
                $normalized = $this->normalizeIndonesianNumericString($val);
                if ($normalized !== $val) {
                    $data[$key] = $normalized;
                    $modified = true;
                }
            }
        }

        return $data;
    }

    private function normalizeIndonesianNumericString(string $value): string
    {
        $trimmed = trim($value);
        if ($trimmed === '') {
            return $value;
        }

        // Hapus awalan Rp / spasi jika pengguna menempelkan teks seperti "Rp 150.000"
        $cleaned = preg_replace('/^Rp\.?\s*/i', '', $trimmed) ?? $trimmed;
        $cleaned = str_replace(' ', '', $cleaned);

        // Pola ribuan Indonesia: mis. "150.000", "1.250.000", atau "1.250.000,50"
        if (preg_match('/^-?\d{1,3}(?:\.\d{3})+(?:,\d+)?$/', $cleaned) === 1) {
            return str_replace(['.', ','], ['', '.'], $cleaned);
        }

        // Pola desimal koma Indonesia tanpa ribuan: mis. "11,5" atau "0,75"
        if (preg_match('/^-?\d+,\d+$/', $cleaned) === 1) {
            return str_replace(',', '.', $cleaned);
        }

        return $cleaned;
    }
}
