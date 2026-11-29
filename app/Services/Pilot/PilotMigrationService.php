<?php

namespace App\Services\Pilot;

use App\Models\Booking;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\GoodsReceipt;
use App\Models\Invoice;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Sparepart;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleCheckin;
use App\Models\VehicleType;
use App\Models\WorkOrder;
use App\Models\WorkOrderItem;
use App\Services\AuditLogger;
use App\Services\Inventory\InventoryService;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PilotMigrationService
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly InventoryService $inventoryService,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Membaca berkas CSV sumber migrasi menjadi array asosiatif bersih per baris.
     *
     * @return array{checksum: string, rows: list<array<string, string>>}
     */
    public function parseCsvFile(string $filePath): array
    {
        if (! is_file($filePath) || ! is_readable($filePath)) {
            throw ValidationException::withMessages([
                'file' => ["Berkas sumber migrasi tidak ditemukan atau tidak dapat dibaca: {$filePath}"],
            ]);
        }

        $rawContent = (string) file_get_contents($filePath);
        $checksum = hash('sha256', $rawContent);

        $lines = preg_split('/\r\n|\r|\n/', trim($rawContent)) ?: [];
        if (count($lines) < 2) {
            return ['checksum' => $checksum, 'rows' => []];
        }

        $headerLine = preg_replace('/^\xEF\xBB\xBF/', '', (string) array_shift($lines)) ?? '';
        $headers = array_map(fn ($h) => strtolower(trim((string) $h)), str_getcsv($headerLine));

        $rows = [];
        foreach ($lines as $line) {
            if (trim($line) === '') {
                continue;
            }
            $values = str_getcsv($line);
            $assoc = [];
            foreach ($headers as $idx => $key) {
                if ($key !== '') {
                    $assoc[$key] = isset($values[$idx]) ? trim((string) $values[$idx]) : '';
                }
            }
            $rows[] = $assoc;
        }

        return ['checksum' => $checksum, 'rows' => $rows];
    }

    /**
     * Menjalankan Data Cleaning, Preview, Dry-Run, atau Commit Migrasi Data Pilot secara transaksional & idempoten.
     * Tidak pernah menggabungkan data meragukan secara diam-diam (dimasukkan ke manual_review_items).
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    public function executeMigration(
        Tenant $tenant,
        string $entityType,
        array $rows,
        string $sourceLabel,
        string $sourceChecksum,
        bool $dryRun = true,
        ?User $actor = null,
        bool $allowDuplicateChecksum = false,
    ): array {
        if (! $dryRun && ! $allowDuplicateChecksum) {
            $alreadyImported = DB::table('pilot_migration_batches')
                ->where('tenant_id', $tenant->id)
                ->where('entity_type', $entityType)
                ->where('source_checksum', $sourceChecksum)
                ->where('status', 'committed')
                ->exists();

            if ($alreadyImported) {
                throw ValidationException::withMessages([
                    'source_checksum' => ["Berkas '{$sourceLabel}' (checksum: ".substr($sourceChecksum, 0, 12)."...) sudah pernah diimpor sebelumnya untuk mencegah duplikasi data."],
                ]);
            }
        }

        $actorUser = $actor ?? User::withoutGlobalScopes()->where('tenant_id', $tenant->id)->orderBy('id')->first();

        return $this->tenantContext->runForTenant($tenant, function () use ($tenant, $entityType, $rows, $sourceLabel, $sourceChecksum, $dryRun, $actorUser): array {
            if ($actorUser) {
                $this->tenantContext->setUser($actorUser);
            }

            $errors = [];
            $manualReviews = [];
            $validRows = [];

            $seenPhones = [];
            $seenCustomerCodes = [];
            $seenPlates = [];
            $seenVins = [];
            $seenSkus = [];
            $seenSupplierCodes = [];
            $seenOpeningBalanceKeys = [];

            foreach ($rows as $idx => $row) {
                $lineNo = $idx + 2; // Baris CSV (setelah header)

                if ($entityType === 'customers') {
                    $name = trim((string) ($row['name'] ?? ''));
                    $phone = preg_replace('/[^\d+]/', '', (string) ($row['phone'] ?? '')) ?? '';
                    $code = strtoupper(trim((string) ($row['customer_code'] ?? '')));

                    if ($name === '') {
                        $errors[] = ['line' => $lineNo, 'reason' => 'Nama pelanggan wajib diisi.'];
                        continue;
                    }
                    if (strlen(preg_replace('/\D/', '', $phone) ?? '') < 8) {
                        $errors[] = ['line' => $lineNo, 'reason' => "Nomor telepon tidak valid: '{$row['phone']}'."];
                        continue;
                    }
                    if ($code !== '' && (isset($seenCustomerCodes[$code]) || Customer::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('customer_code', $code)->exists())) {
                        $manualReviews[] = [
                            'line' => $lineNo,
                            'identifier' => $code,
                            'reason' => "Kode pelanggan '{$code}' terdeteksi ganda; tidak digabung otomatis dan memerlukan pemeriksaan manual.",
                        ];
                        continue;
                    }
                    if (isset($seenPhones[$phone]) || Customer::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('phone', $phone)->exists()) {
                        $manualReviews[] = [
                            'line' => $lineNo,
                            'identifier' => $phone,
                            'reason' => "Pelanggan dengan nomor telepon '{$phone}' terdeteksi ganda; tidak digabung otomatis dan memerlukan pemeriksaan manual.",
                        ];
                        continue;
                    }
                    $seenPhones[$phone] = true;
                    if ($code !== '') {
                        $seenCustomerCodes[$code] = true;
                    }
                    $validRows[] = array_merge($row, ['line' => $lineNo, 'clean_phone' => $phone, 'clean_code' => $code]);
                } elseif ($entityType === 'vehicles') {
                    $plate = strtoupper(preg_replace('/\s+/', ' ', trim((string) ($row['plate_number'] ?? ''))) ?? '');
                    $vin = strtoupper(trim((string) ($row['vin'] ?? '')));
                    $custCode = strtoupper(trim((string) ($row['customer_code'] ?? '')));
                    $typeCode = strtolower(trim((string) ($row['vehicle_type'] ?? 'mobil')));

                    if ($plate === '' || strlen($plate) < 4 || ! preg_match('/^[A-Z]{1,2}\s?\d{1,4}\s?[A-Z]{1,3}$/', $plate)) {
                        $errors[] = ['line' => $lineNo, 'reason' => "Plat nomor kosong atau format tidak valid: '{$plate}'."];
                        continue;
                    }
                    if (isset($seenPlates[$plate]) || Vehicle::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('plate_number', $plate)->exists()) {
                        $manualReviews[] = ['line' => $lineNo, 'identifier' => $plate, 'reason' => "Kendaraan dengan plat '{$plate}' sudah terdaftar (duplikat)."];
                        continue;
                    }
                    if ($vin !== '' && (isset($seenVins[$vin]) || Vehicle::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('vin', $vin)->exists())) {
                        $errors[] = ['line' => $lineNo, 'reason' => "Nomor rangka (VIN) '{$vin}' duplikat."];
                        continue;
                    }
                    $customer = Customer::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('customer_code', $custCode)->first();
                    if (! $customer) {
                        $errors[] = ['line' => $lineNo, 'reason' => "Relasi customer_code '{$custCode}' tidak ditemukan di sistem."];
                        continue;
                    }
                    $vt = VehicleType::query()->where('code', $typeCode)->first();
                    if (! $vt) {
                        $errors[] = ['line' => $lineNo, 'reason' => "Jenis kendaraan '{$typeCode}' tidak dapat dipetakan."];
                        continue;
                    }

                    $seenPlates[$plate] = true;
                    if ($vin !== '') {
                        $seenVins[$vin] = true;
                    }
                    $validRows[] = array_merge($row, [
                        'line' => $lineNo,
                        'clean_plate' => $plate,
                        'clean_vin' => $vin ?: null,
                        'customer_id' => $customer->id,
                        'vehicle_type_id' => $vt->id,
                    ]);
                } elseif ($entityType === 'spareparts') {
                    $sku = strtoupper(trim((string) ($row['sku'] ?? '')));
                    $name = trim((string) ($row['name'] ?? ''));
                    $cost = (float) ($row['cost_price'] ?? 0);
                    $sell = (float) ($row['selling_price'] ?? 0);

                    if ($sku === '' || $name === '') {
                        $errors[] = ['line' => $lineNo, 'reason' => 'SKU dan nama suku cadang wajib diisi.'];
                        continue;
                    }
                    if ($cost < 0 || $sell < 0) {
                        $errors[] = ['line' => $lineNo, 'reason' => 'Harga pokok atau harga jual tidak boleh negatif.'];
                        continue;
                    }
                    if (isset($seenSkus[$sku]) || Sparepart::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('sku', $sku)->exists()) {
                        $manualReviews[] = ['line' => $lineNo, 'identifier' => $sku, 'reason' => "SKU '{$sku}' sudah terdaftar (duplikat)."];
                        continue;
                    }
                    $seenSkus[$sku] = true;
                    $validRows[] = array_merge($row, ['line' => $lineNo, 'clean_sku' => $sku]);
                } elseif ($entityType === 'opening_balances') {
                    $branchCode = strtoupper(trim((string) ($row['branch_code'] ?? '')));
                    $sku = strtoupper(trim((string) ($row['sku'] ?? '')));
                    $qtyRaw = $row['physical_qty'] ?? '';
                    $qty = is_numeric($qtyRaw) ? (float) $qtyRaw : -1;

                    if ($branchCode === '') {
                        $errors[] = ['line' => $lineNo, 'reason' => 'Data saldo awal tidak memiliki kode cabang (branch_code kosong).'];
                        continue;
                    }
                    $branch = Branch::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('branch_code', $branchCode)->first();
                    if (! $branch) {
                        $errors[] = ['line' => $lineNo, 'reason' => "Cabang '{$branchCode}' tidak ditemukan pada bengkel ini."];
                        continue;
                    }
                    $sparepart = Sparepart::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('sku', $sku)->first();
                    if (! $sparepart) {
                        $errors[] = ['line' => $lineNo, 'reason' => "Suku cadang SKU '{$sku}' tidak ditemukan."];
                        continue;
                    }
                    if ($qty <= 0) {
                        $errors[] = ['line' => $lineNo, 'reason' => "Kuantitas saldo stok awal tidak boleh negatif atau nol ({$qtyRaw})."];
                        continue;
                    }

                    $obKey = $branch->id.':'.$sparepart->id;
                    $existingObInLedger = StockMovement::withoutGlobalScopes()
                        ->where('tenant_id', $tenant->id)
                        ->where('branch_id', $branch->id)
                        ->where('sparepart_id', $sparepart->id)
                        ->where('movement_type', 'opening_balance')
                        ->exists();

                    if (isset($seenOpeningBalanceKeys[$obKey]) || $existingObInLedger) {
                        $manualReviews[] = [
                            'line' => $lineNo,
                            'identifier' => "{$branchCode}:{$sku}",
                            'reason' => "Saldo awal (opening_balance) untuk SKU '{$sku}' pada cabang '{$branchCode}' sudah ada atau duplikat; gunakan Stock Opname untuk koreksi saldo agar tidak terhitung ganda.",
                        ];
                        continue;
                    }
                    $seenOpeningBalanceKeys[$obKey] = true;

                    $validRows[] = array_merge($row, [
                        'line' => $lineNo,
                        'branch_id' => $branch->id,
                        'sparepart_id' => $sparepart->id,
                        'clean_qty' => $qty,
                        'clean_cost' => isset($row['unit_cost']) && $row['unit_cost'] !== '' ? (float) $row['unit_cost'] : (float) $sparepart->cost_price,
                    ]);
                } elseif ($entityType === 'suppliers') {
                    $code = strtoupper(trim((string) ($row['code'] ?? '')));
                    $name = trim((string) ($row['name'] ?? ''));
                    if ($code === '' || $name === '') {
                        $errors[] = ['line' => $lineNo, 'reason' => 'Kode dan nama pemasok wajib diisi.'];
                        continue;
                    }
                    if (isset($seenSupplierCodes[$code]) || Supplier::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('code', $code)->exists()) {
                        $manualReviews[] = ['line' => $lineNo, 'identifier' => $code, 'reason' => "Pemasok '{$code}' sudah ada atau duplikat dalam berkas."];
                        continue;
                    }
                    $seenSupplierCodes[$code] = true;
                    $validRows[] = array_merge($row, ['line' => $lineNo, 'clean_code' => $code]);
                } else {
                    throw ValidationException::withMessages([
                        'entity_type' => ["Tipe entitas migrasi '{$entityType}' tidak didukung."],
                    ]);
                }
            }

            $createdIds = [];
            $batchUuid = (string) Str::uuid7();

            if (! $dryRun && $validRows !== []) {
                DB::transaction(function () use ($tenant, $entityType, $validRows, $actorUser, &$createdIds): void {
                    foreach ($validRows as $vRow) {
                        if ($entityType === 'customers') {
                            $code = $vRow['clean_code'] ?: ('MIG-CUST-'.str_pad((string) (Customer::withoutGlobalScopes()->where('tenant_id', $tenant->id)->count() + 1), 4, '0', STR_PAD_LEFT));
                            $branchId = null;
                            if (! empty($vRow['branch_code'])) {
                                $branchId = Branch::withoutGlobalScopes()->where('tenant_id', $tenant->id)->where('branch_code', strtoupper((string) $vRow['branch_code']))->value('id');
                            }
                            $cust = Customer::withoutGlobalScopes()->create([
                                'tenant_id' => $tenant->id,
                                'branch_id' => $branchId,
                                'customer_code' => $code,
                                'customer_type' => $vRow['customer_type'] ?? 'individual',
                                'name' => trim((string) $vRow['name']),
                                'phone' => $vRow['clean_phone'],
                                'email' => ! empty($vRow['email']) ? $vRow['email'] : null,
                                'address' => $vRow['address'] ?? null,
                                'city' => $vRow['city'] ?? null,
                                'status' => 'active',
                                'pdp_consent_at' => now(),
                            ]);
                            $createdIds[] = $cust->id;
                        } elseif ($entityType === 'vehicles') {
                            $veh = Vehicle::withoutGlobalScopes()->create([
                                'tenant_id' => $tenant->id,
                                'customer_id' => $vRow['customer_id'],
                                'vehicle_type_id' => $vRow['vehicle_type_id'],
                                'plate_number' => $vRow['clean_plate'],
                                'vin' => $vRow['clean_vin'],
                                'brand' => trim((string) ($vRow['brand'] ?: 'Umum')),
                                'model' => trim((string) ($vRow['model'] ?: 'Standar')),
                                'production_year' => ! empty($vRow['production_year']) ? (int) $vRow['production_year'] : null,
                                'current_odometer' => ! empty($vRow['current_odometer']) ? max(0, (int) $vRow['current_odometer']) : 0,
                                'status' => 'active',
                            ]);
                            $createdIds[] = $veh->id;
                        } elseif ($entityType === 'spareparts') {
                            $sp = Sparepart::withoutGlobalScopes()->create([
                                'tenant_id' => $tenant->id,
                                'sku' => $vRow['clean_sku'],
                                'barcode' => ! empty($vRow['barcode']) ? $vRow['barcode'] : null,
                                'name' => trim((string) $vRow['name']),
                                'brand' => $vRow['brand'] ?? null,
                                'unit' => ! empty($vRow['unit']) ? $vRow['unit'] : 'pcs',
                                'cost_price' => (float) ($vRow['cost_price'] ?? 0),
                                'selling_price' => (float) ($vRow['selling_price'] ?? 0),
                                'default_min_stock' => (float) ($vRow['min_stock'] ?? 0),
                                'is_active' => true,
                            ]);
                            $createdIds[] = $sp->id;
                        } elseif ($entityType === 'opening_balances') {
                            // ATURAN WAJIB SECTION 5.4: Saldo awal dicatat khusus sebagai opening_balance!
                            $opnameDate = $vRow['opname_date'] ?? now()->toDateString();
                            $officer = $vRow['officer_name'] ?? ($actorUser?->name ?? 'Tim Migrasi Pilot');
                            $note = "Opening Balance Migrasi Pilot (Tgl Opname: {$opnameDate}, Petugas: {$officer})"
                                .(! empty($vRow['notes']) ? ' — '.$vRow['notes'] : '');

                            $mv = $this->inventoryService->recordStockIn(
                                branchId: (int) $vRow['branch_id'],
                                sparepartId: (int) $vRow['sparepart_id'],
                                qty: (float) $vRow['clean_qty'],
                                unitCost: (float) $vRow['clean_cost'],
                                movementType: 'opening_balance',
                                notes: $note,
                            );
                            $createdIds[] = $mv->id;
                        } elseif ($entityType === 'suppliers') {
                            $sup = Supplier::withoutGlobalScopes()->create([
                                'tenant_id' => $tenant->id,
                                'code' => $vRow['clean_code'],
                                'name' => trim((string) $vRow['name']),
                                'contact_person' => $vRow['contact_person'] ?? null,
                                'phone' => $vRow['phone'] ?? null,
                                'payment_term_days' => ! empty($vRow['payment_term_days']) ? (int) $vRow['payment_term_days'] : 30,
                                'is_active' => true,
                            ]);
                            $createdIds[] = $sup->id;
                        }
                    }
                });
            }

            $batchId = DB::table('pilot_migration_batches')->insertGetId([
                'uuid' => $batchUuid,
                'tenant_id' => $tenant->id,
                'entity_type' => $entityType,
                'source_label' => $sourceLabel,
                'source_checksum' => $sourceChecksum,
                'is_dry_run' => $dryRun,
                'status' => $dryRun ? 'dry_run_completed' : 'committed',
                'total_rows' => count($rows),
                'imported_count' => $dryRun ? count($validRows) : count($createdIds),
                'error_count' => count($errors),
                'manual_review_count' => count($manualReviews),
                'created_ids_payload' => json_encode($createdIds),
                'errors_payload' => json_encode($errors),
                'manual_review_payload' => json_encode($manualReviews),
                'executed_by' => $actorUser?->id,
                'executed_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->auditLogger->log(
                action: $dryRun ? 'pilot_migration.dry_run' : 'pilot_migration.committed',
                module: 'pilot_migration',
                newValues: [
                    'batch_uuid' => $batchUuid,
                    'entity_type' => $entityType,
                    'source_label' => $sourceLabel,
                    'imported_count' => $dryRun ? count($validRows) : count($createdIds),
                    'error_count' => count($errors),
                    'manual_review_count' => count($manualReviews),
                ],
            );

            return [
                'batch_id' => $batchId,
                'batch_uuid' => $batchUuid,
                'mode' => $dryRun ? 'dry_run' : 'committed',
                'entity_type' => $entityType,
                'total_rows' => count($rows),
                'valid_or_imported_count' => $dryRun ? count($validRows) : count($createdIds),
                'error_count' => count($errors),
                'manual_review_count' => count($manualReviews),
                'errors' => $errors,
                'manual_reviews' => $manualReviews,
                'created_ids' => $createdIds,
            ];
        });
    }

    /**
     * Rollback aman untuk batch migrasi master (customers, vehicles, spareparts, suppliers) yang belum memiliki transaksi WO/Invoice,
     * tanpa menghapus jejak audit_logs.
     */
    public function rollbackBatch(string $batchUuid): array
    {
        $batch = DB::table('pilot_migration_batches')->where('uuid', $batchUuid)->first();
        if (! $batch || $batch->status !== 'committed') {
            throw ValidationException::withMessages([
                'batch' => ['Batch migrasi tidak ditemukan atau bukan batch berstatus committed.'],
            ]);
        }

        if ($batch->entity_type === 'opening_balances') {
            throw ValidationException::withMessages([
                'batch' => ['Saldo stok awal (opening_balance) telah tercatat pada immutable stock ledger; gunakan prosedur koreksi Stock Opname untuk penyesuaian fisik agar histori audit tetap utuh.'],
            ]);
        }

        $ids = json_decode((string) $batch->created_ids_payload, true) ?: [];

        if ($ids !== []) {
            $hasActiveTransactions = match ($batch->entity_type) {
                'customers' => Booking::withoutGlobalScopes()->whereIn('customer_id', $ids)->exists()
                    || WorkOrder::withoutGlobalScopes()->whereIn('customer_id', $ids)->exists()
                    || Invoice::withoutGlobalScopes()->whereIn('customer_id', $ids)->exists()
                    || Vehicle::withoutGlobalScopes()->whereIn('customer_id', $ids)->exists(),
                'vehicles' => Booking::withoutGlobalScopes()->whereIn('vehicle_id', $ids)->exists()
                    || VehicleCheckin::withoutGlobalScopes()->whereIn('vehicle_id', $ids)->exists()
                    || WorkOrder::withoutGlobalScopes()->whereIn('vehicle_id', $ids)->exists()
                    || Invoice::withoutGlobalScopes()->whereIn('vehicle_id', $ids)->exists(),
                'spareparts' => StockMovement::withoutGlobalScopes()->whereIn('sparepart_id', $ids)->exists()
                    || WorkOrderItem::withoutGlobalScopes()->where('item_type', 'sparepart')->whereIn('source_item_id', $ids)->exists()
                    || PurchaseOrderItem::withoutGlobalScopes()->whereIn('sparepart_id', $ids)->exists(),
                'suppliers' => PurchaseOrder::withoutGlobalScopes()->whereIn('supplier_id', $ids)->exists()
                    || GoodsReceipt::withoutGlobalScopes()->whereIn('supplier_id', $ids)->exists(),
                default => false,
            };

            if ($hasActiveTransactions) {
                throw ValidationException::withMessages([
                    'batch' => ["Batch migrasi '{$batchUuid}' tidak dapat di-rollback karena sebagian data master sudah digunakan dalam transaksi atau relasi aktif."],
                ]);
            }
        }

        $tenant = Tenant::withoutGlobalScopes()->find($batch->tenant_id);

        DB::transaction(function () use ($batch, $ids, $tenant, $batchUuid): void {
            if ($ids !== []) {
                match ($batch->entity_type) {
                    'customers' => Customer::withoutGlobalScopes()->where('tenant_id', $batch->tenant_id)->whereIn('id', $ids)->forceDelete(),
                    'vehicles' => Vehicle::withoutGlobalScopes()->where('tenant_id', $batch->tenant_id)->whereIn('id', $ids)->forceDelete(),
                    'spareparts' => Sparepart::withoutGlobalScopes()->where('tenant_id', $batch->tenant_id)->whereIn('id', $ids)->delete(),
                    'suppliers' => Supplier::withoutGlobalScopes()->where('tenant_id', $batch->tenant_id)->whereIn('id', $ids)->delete(),
                    default => null,
                };
            }

            DB::table('pilot_migration_batches')->where('id', $batch->id)->update([
                'status' => 'rolled_back',
                'rolled_back_at' => now(),
                'updated_at' => now(),
            ]);

            if ($tenant) {
                $this->tenantContext->runForTenant($tenant, function () use ($batch, $batchUuid, $ids): void {
                    $this->auditLogger->log(
                        action: 'pilot_migration.rolled_back',
                        module: 'pilot_migration',
                        newValues: [
                            'batch_uuid' => $batchUuid,
                            'entity_type' => $batch->entity_type,
                            'reverted_count' => count($ids),
                        ],
                    );
                });
            }
        });

        return [
            'batch_uuid' => $batchUuid,
            'status' => 'rolled_back',
            'reverted_count' => count($ids),
        ];
    }
}
