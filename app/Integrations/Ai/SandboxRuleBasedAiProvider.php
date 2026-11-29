<?php

namespace App\Integrations\Ai;

use App\Contracts\AiAssistantProviderInterface;

/**
 * Sandbox/Deterministic AI Assistant Provider untuk pengembangan, staging, & uji kelayakan keselamatan
 * tanpa mengirim data tenant ke layanan AI pihak ketiga sebelum DPA privasi & standar kualitas disetujui.
 */
class SandboxRuleBasedAiProvider implements AiAssistantProviderInterface
{
    public function providerName(): string
    {
        return 'sandbox_rule_based';
    }

    public function generateWorkOrderAdvisory(array $sanitizedContext): array
    {
        $vehicle = (array) ($sanitizedContext['vehicle'] ?? []);
        $complaint = trim((string) ($sanitizedContext['current_complaint'] ?? ''));
        $history = (array) ($sanitizedContext['prior_service_history'] ?? []);

        $vehLabel = trim(($vehicle['brand'] ?? '').' '.($vehicle['model'] ?? '').' '.($vehicle['production_year'] ?? ''));
        $odo = (int) ($vehicle['odometer'] ?? 0);

        $complaintSummary = $complaint !== ''
            ? "[SARAN RINGKASAN] Kendaraan {$vehLabel} (odometer {$odo} km) dilaporkan mengalami: {$complaint}."
            : "[SARAN RINGKASAN] Kendaraan {$vehLabel} belum memiliki deskripsi keluhan rinci; konfirmasi langsung dengan pelanggan/SA.";

        if ($history === []) {
            $historySummary = 'Riwayat servis terdahulu pada bengkel ini belum tersedia (data historis tidak lengkap).';
        } else {
            $lines = array_map(fn (array $h) => "{$h['wo_number']} ({$h['date']} @ {$h['odometer']} km): {$h['complaint']}", $history);
            $historySummary = 'Tercatat '.count($history).' kunjungan servis terdahulu: '.implode('; ', $lines).'.';
        }

        $lower = strtolower($complaint);
        $suggestions = [];
        if (str_contains($lower, 'rem') || str_contains($lower, 'brake') || str_contains($lower, 'berdecit')) {
            $suggestions[] = 'Periksa ketebalan kampas rem depan/belakang, kondisi piringan cakram, dan ketinggian minyak rem.';
        }
        if (str_contains($lower, 'oli') || str_contains($lower, 'mesin') || str_contains($lower, 'getar')) {
            $suggestions[] = 'Periksa level & kualitas oli mesin, filter oli, busi/koil, serta dudukan mesin (engine mounting).';
        }
        if (str_contains($lower, 'ac') || str_contains($lower, 'panas') || str_contains($lower, 'dingin')) {
            $suggestions[] = 'Periksa tekanan freon, kebersihan filter kabin, serta kerja kipas kondensor & kompresor AC.';
        }
        if (str_contains($lower, 'kopling') || str_contains($lower, 'transmisi')) {
            $suggestions[] = 'Periksa gerak bebas pedal kopling, kebocoran master kopling, serta kondisi oli transmisi.';
        }

        if ($suggestions === []) {
            $suggestions[] = 'Lakukan pemeriksaan visual menyeluruh & uji jalan singkat sesuai keluhan awal karena gejala belum spesifik.';
        }

        return [
            'complaint_summary' => $complaintSummary,
            'service_history_summary' => $historySummary,
            'initial_inspection_suggestions' => $suggestions,
        ];
    }
}
