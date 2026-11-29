<?php

namespace App\Contracts;

interface AiAssistantProviderInterface
{
    public function providerName(): string;

    /**
     * Menghasilkan ringkasan keluhan, ringkasan riwayat servis, dan saran pemeriksaan awal
     * HANYA dari konteks teknis ter-sanitasi (bebas PII pelanggan).
     *
     * @param  array<string, mixed>  $sanitizedContext
     * @return array{complaint_summary: string, service_history_summary: string, initial_inspection_suggestions: list<string>}
     */
    public function generateWorkOrderAdvisory(array $sanitizedContext): array;
}
