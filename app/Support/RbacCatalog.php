<?php

namespace App\Support;

use App\Enums\RoleSlug;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Tenant;

class RbacCatalog
{
    /**
     * Daftar seluruh permission granular sistem (Platform & Tenant).
     *
     * @return list<array{slug: string, name: string, module: string, scope: string, description: string}>
     */
    public static function permissions(): array
    {
        return [
            // Platform Scope
            ['slug' => 'platform.dashboard', 'name' => 'Lihat Dashboard Platform', 'module' => 'platform', 'scope' => 'platform', 'description' => 'Akses metrik utama platform SaaS'],
            ['slug' => 'tenants.view', 'name' => 'Lihat Daftar Tenant', 'module' => 'tenants', 'scope' => 'platform', 'description' => 'Melihat daftar dan detail bengkel terdaftar'],
            ['slug' => 'tenants.manage', 'name' => 'Kelola & Aktivasi Tenant', 'module' => 'tenants', 'scope' => 'platform', 'description' => 'Membuat, mengaktifkan, atau menangguhkan tenant'],
            ['slug' => 'subscription_plans.manage', 'name' => 'Kelola Paket Langganan', 'module' => 'subscriptions', 'scope' => 'platform', 'description' => 'Mengelola master paket langganan SaaS'],
            ['slug' => 'platform.subscriptions.manage', 'name' => 'Aktivasi Manual Subscription', 'module' => 'subscriptions', 'scope' => 'platform', 'description' => 'Mengelola dan mengaktifkan subscription tenant'],
            ['slug' => 'platform.audit_logs.view', 'name' => 'Lihat Audit Log Platform', 'module' => 'audit_logs', 'scope' => 'platform', 'description' => 'Memantau log keamanan level platform'],

            // Tenant Scope — Phase 1 Foundation
            ['slug' => 'dashboard.view', 'name' => 'Lihat Dashboard Bengkel', 'module' => 'dashboard', 'scope' => 'tenant', 'description' => 'Melihat dashboard sesuai peran di bengkel'],
            ['slug' => 'tenant_profile.view', 'name' => 'Lihat Profil Bengkel', 'module' => 'tenant_profile', 'scope' => 'tenant', 'description' => 'Melihat identitas dan profil bengkel'],
            ['slug' => 'tenant_profile.update', 'name' => 'Ubah Profil Bengkel', 'module' => 'tenant_profile', 'scope' => 'tenant', 'description' => 'Memperbarui data profil, pajak, dan logo bengkel'],

            ['slug' => 'branches.view', 'name' => 'Lihat Cabang', 'module' => 'branches', 'scope' => 'tenant', 'description' => 'Melihat daftar dan detail cabang bengkel'],
            ['slug' => 'branches.create', 'name' => 'Tambah Cabang', 'module' => 'branches', 'scope' => 'tenant', 'description' => 'Menambahkan cabang bengkel baru'],
            ['slug' => 'branches.update', 'name' => 'Ubah Cabang', 'module' => 'branches', 'scope' => 'tenant', 'description' => 'Mengubah data atau status cabang'],
            ['slug' => 'branches.delete', 'name' => 'Hapus Cabang', 'module' => 'branches', 'scope' => 'tenant', 'description' => 'Menghapus/mengarsipkan cabang yang belum bertransaksi'],

            ['slug' => 'users.view', 'name' => 'Lihat Pengguna', 'module' => 'users', 'scope' => 'tenant', 'description' => 'Melihat daftar pengguna bengkel'],
            ['slug' => 'users.create', 'name' => 'Tambah & Undang Pengguna', 'module' => 'users', 'scope' => 'tenant', 'description' => 'Menambah atau mengirim undangan pengguna baru'],
            ['slug' => 'users.update', 'name' => 'Ubah Pengguna & Cabang', 'module' => 'users', 'scope' => 'tenant', 'description' => 'Mengubah data, role, status, atau penugasan cabang user'],
            ['slug' => 'users.delete', 'name' => 'Nonaktifkan / Arsip Pengguna', 'module' => 'users', 'scope' => 'tenant', 'description' => 'Menonaktifkan atau menghapus user tanpa riwayat transaksi'],

            ['slug' => 'roles.view', 'name' => 'Lihat Role & Permission', 'module' => 'roles', 'scope' => 'tenant', 'description' => 'Melihat konfigurasi role dan hak akses'],
            ['slug' => 'roles.manage', 'name' => 'Kelola Role & Permission', 'module' => 'roles', 'scope' => 'tenant', 'description' => 'Membuat dan mengatur permission pada role bengkel'],

            ['slug' => 'customers.view', 'name' => 'Lihat Pelanggan', 'module' => 'customers', 'scope' => 'tenant', 'description' => 'Melihat daftar dan detail pelanggan'],
            ['slug' => 'customers.create', 'name' => 'Tambah Pelanggan', 'module' => 'customers', 'scope' => 'tenant', 'description' => 'Mendaftarkan pelanggan baru'],
            ['slug' => 'customers.update', 'name' => 'Ubah Pelanggan', 'module' => 'customers', 'scope' => 'tenant', 'description' => 'Memperbarui data pelanggan'],

            ['slug' => 'vehicles.view', 'name' => 'Lihat Kendaraan', 'module' => 'vehicles', 'scope' => 'tenant', 'description' => 'Melihat daftar dan detail kendaraan'],
            ['slug' => 'vehicles.create', 'name' => 'Tambah Kendaraan', 'module' => 'vehicles', 'scope' => 'tenant', 'description' => 'Mendaftarkan kendaraan baru'],
            ['slug' => 'vehicles.update', 'name' => 'Ubah Kendaraan', 'module' => 'vehicles', 'scope' => 'tenant', 'description' => 'Memperbarui data kendaraan dan odometer'],

            ['slug' => 'vehicle_types.view', 'name' => 'Lihat Pengaturan Jenis Kendaraan', 'module' => 'vehicle_types', 'scope' => 'tenant', 'description' => 'Melihat jenis kendaraan & katalog jasa dasar'],
            ['slug' => 'vehicle_types.manage', 'name' => 'Kelola Jenis Kendaraan & Jasa', 'module' => 'vehicle_types', 'scope' => 'tenant', 'description' => 'Mengatur aktivasi, interval pengingat, checklist, & jasa per jenis kendaraan'],

            // Tenant Scope — Phase 2A Operational (Booking, DP, Check-in, Work Order)
            ['slug' => 'bookings.view', 'name' => 'Lihat Booking Servis', 'module' => 'bookings', 'scope' => 'tenant', 'description' => 'Melihat jadwal dan daftar booking cabang'],
            ['slug' => 'bookings.create', 'name' => 'Buat Booking & Walk-in', 'module' => 'bookings', 'scope' => 'tenant', 'description' => 'Membuat booking baru atau penerimaan walk-in'],
            ['slug' => 'bookings.update', 'name' => 'Ubah Jadwal & Konfirmasi Booking', 'module' => 'bookings', 'scope' => 'tenant', 'description' => 'Mengubah jadwal, mengonfirmasi, atau mengelola slot booking'],
            ['slug' => 'bookings.cancel', 'name' => 'Batalkan Booking', 'module' => 'bookings', 'scope' => 'tenant', 'description' => 'Membatalkan jadwal booking dengan alasan'],

            ['slug' => 'booking_payments.view', 'name' => 'Lihat Pembayaran DP Booking', 'module' => 'booking_payments', 'scope' => 'tenant', 'description' => 'Melihat daftar transaksi DP booking'],
            ['slug' => 'booking_payments.create', 'name' => 'Catat / Upload Pembayaran DP', 'module' => 'booking_payments', 'scope' => 'tenant', 'description' => 'Mencatat DP tunai atau mengunggah bukti transfer'],
            ['slug' => 'booking_payments.verify', 'name' => 'Verifikasi Bukti Transfer & Refund DP', 'module' => 'booking_payments', 'scope' => 'tenant', 'description' => 'Memeriksa dan menyetujui/menolak bukti transfer manual serta refund DP'],
            ['slug' => 'dp_settings.manage', 'name' => 'Kelola Pengaturan Kebijakan DP', 'module' => 'booking_payments', 'scope' => 'tenant', 'description' => 'Mengatur mode DP, nominal/persentase, batas waktu, & rekening tujuan'],

            ['slug' => 'checkins.view', 'name' => 'Lihat Penerimaan (Check-in) & Inspeksi', 'module' => 'checkins', 'scope' => 'tenant', 'description' => 'Melihat dokumen check-in, checklist inspeksi, & foto kendaraan'],
            ['slug' => 'checkins.create', 'name' => 'Lakukan Check-in & Inspeksi Kendaraan', 'module' => 'checkins', 'scope' => 'tenant', 'description' => 'Menerima kendaraan, mengisi checklist kondisi, foto, & konversi ke WO'],

            ['slug' => 'work_orders.view', 'name' => 'Lihat Work Order (WO)', 'module' => 'work_orders', 'scope' => 'tenant', 'description' => 'Melihat daftar dan detail Work Order cabang'],
            ['slug' => 'work_orders.create', 'name' => 'Buat Work Order', 'module' => 'work_orders', 'scope' => 'tenant', 'description' => 'Membuat Work Order baru dari booking atau walk-in'],
            ['slug' => 'work_orders.update', 'name' => 'Kelola Item & Catatan Work Order', 'module' => 'work_orders', 'scope' => 'tenant', 'description' => 'Menambah/mengubah rincian pekerjaan dan catatan WO'],
            ['slug' => 'work_orders.transition', 'name' => 'Ubah Status Work Order', 'module' => 'work_orders', 'scope' => 'tenant', 'description' => 'Menjalankan perpindahan status resmi Work Order sesuai aturan bisnis'],

            // Tenant Scope — Phase 2B Operational (Estimation, Multi-Channel OTP Approval, Mechanic Assignment & Work Logs)
            ['slug' => 'estimates.view', 'name' => 'Lihat Estimasi Biaya', 'module' => 'estimates', 'scope' => 'tenant', 'description' => 'Melihat dokumen dan riwayat versi estimasi biaya servis'],
            ['slug' => 'estimates.create', 'name' => 'Buat & Revisi Estimasi', 'module' => 'estimates', 'scope' => 'tenant', 'description' => 'Menyusun estimasi awal (V1) maupun revisi versi berikutnya (V2, V3)'],
            ['slug' => 'estimates.send', 'name' => 'Kirim Estimasi & Buat Link OTP', 'module' => 'estimates', 'scope' => 'tenant', 'description' => 'Mengirim estimasi ke pelanggan/armada dan menerbitkan tautan persetujuan OTP sementara'],
            ['slug' => 'estimates.approve', 'name' => 'Setujui / Tolak Estimasi (Portal)', 'module' => 'estimates', 'scope' => 'tenant', 'description' => 'Memberikan keputusan persetujuan atau penolakan estimasi sesuai wewenang'],
            ['slug' => 'estimates.record_manual_approval', 'name' => 'Catat Persetujuan Manual SA', 'module' => 'estimates', 'scope' => 'tenant', 'description' => 'Mencatat konfirmasi persetujuan/penolakan lisan atau tatap muka oleh Service Advisor'],

            ['slug' => 'mechanics.assign', 'name' => 'Tugaskan & Kelola Mekanik', 'module' => 'mechanics', 'scope' => 'tenant', 'description' => 'Menugaskan mekanik pada Work Order atau item pekerjaan'],
            ['slug' => 'mechanic_tasks.view', 'name' => 'Lihat Daftar Tugas Mekanik', 'module' => 'mechanics', 'scope' => 'tenant', 'description' => 'Melihat antrean tugas pengerjaan mekanik'],
            ['slug' => 'mechanic_tasks.execute', 'name' => 'Eksekusi Log Kerja & Temuan Mekanik', 'module' => 'mechanics', 'scope' => 'tenant', 'description' => 'Mencatat mulai/jeda/selesai kerja, foto, dan pengajuan temuan pekerjaan tambahan'],

            // Tenant Scope — Phase 2C Operational (Spareparts, Branch Inventory, Reservations, Opname, Inter-Branch Transfers)
            ['slug' => 'spareparts.view', 'name' => 'Lihat Suku Cadang & Stok Cabang', 'module' => 'inventory', 'scope' => 'tenant', 'description' => 'Melihat katalog suku cadang, ketersediaan stok cabang, dan kartu stok'],
            ['slug' => 'spareparts.manage', 'name' => 'Kelola Master Suku Cadang', 'module' => 'inventory', 'scope' => 'tenant', 'description' => 'Menambah dan mengubah kategori serta master suku cadang bengkel'],
            ['slug' => 'inventory.manage', 'name' => 'Kelola Mutasi, Reservasi & Pemakaian Stok', 'module' => 'inventory', 'scope' => 'tenant', 'description' => 'Mencatat stok masuk/keluar, reservasi, pengeluaran barang ke WO, dan retur WO'],
            ['slug' => 'stock_opnames.create', 'name' => 'Buat & Hitung Stock Opname', 'module' => 'inventory', 'scope' => 'tenant', 'description' => 'Membuat dokumen perhitungan fisik stok gudang cabang'],
            ['slug' => 'stock_opnames.approve', 'name' => 'Setujui / Tolak Stock Opname', 'module' => 'inventory', 'scope' => 'tenant', 'description' => 'Menyetujui selisih stock opname agar menyesuaikan stok sistem'],
            ['slug' => 'stock_transfers.create', 'name' => 'Buat & Kirim Transfer Stok Cabang', 'module' => 'inventory', 'scope' => 'tenant', 'description' => 'Mengirim barang mutasi antar cabang dalam satu bengkel'],
            ['slug' => 'stock_transfers.receive', 'name' => 'Konfirmasi Penerimaan Transfer Stok', 'module' => 'inventory', 'scope' => 'tenant', 'description' => 'Mengonfirmasi penerimaan fisik barang transfer pada cabang tujuan'],

            // Tenant Scope — Phase 2D Operational (Invoices, DP Allocation, Payments, Manager Credit Tempo, Void & Reissue)
            ['slug' => 'invoices.view', 'name' => 'Lihat Invoice & Pembayaran', 'module' => 'invoices', 'scope' => 'tenant', 'description' => 'Melihat daftar invoice, rincian tagihan, dan struk pembayaran'],
            ['slug' => 'invoices.create', 'name' => 'Terbitkan Invoice dari WO', 'module' => 'invoices', 'scope' => 'tenant', 'description' => 'Menerbitkan invoice resmi dari Work Order dan mengalokasikan DP booking'],
            ['slug' => 'invoices.pay', 'name' => 'Catat Pembayaran & Refund Invoice', 'module' => 'invoices', 'scope' => 'tenant', 'description' => 'Menerima pembayaran tunai/transfer/sebagian, memverifikasi bukti, dan memproses refund'],
            ['slug' => 'invoices.void', 'name' => 'Batalkan & Terbitkan Ulang Invoice', 'module' => 'invoices', 'scope' => 'tenant', 'description' => 'Membatalkan invoice salah (void) dengan alasan wajib dan menerbitkan ulang'],
            ['slug' => 'invoices.approve_credit', 'name' => 'Setujui Pembayaran Tempo (Piutang)', 'module' => 'invoices', 'scope' => 'tenant', 'description' => 'Wewenang Manager/Owner menyetujui pembayaran tempo agar WO dapat diselesaikan'],

            // Tenant Scope — Phase 2E Operational (Quality Control, Handover, Notifications & WhatsApp, Fleet Management)
            ['slug' => 'qc.execute', 'name' => 'Lakukan Pemeriksaan Quality Control (QC)', 'module' => 'work_orders', 'scope' => 'tenant', 'description' => 'Mengisi checklist QC dan memutuskan kelulusan atau rework sebelum kendaraan siap diambil'],
            ['slug' => 'work_orders.handover', 'name' => 'Catat Serah Terima Kendaraan', 'module' => 'work_orders', 'scope' => 'tenant', 'description' => 'Mencatat penyerahan fisik kendaraan ke pelanggan dan menyelesaikan Work Order'],
            ['slug' => 'notifications.view', 'name' => 'Lihat Notifikasi Sistem', 'module' => 'notifications', 'scope' => 'tenant', 'description' => 'Melihat daftar notifikasi status servis dan pengingat operasional'],
            ['slug' => 'notifications.manage', 'name' => 'Kirim Notifikasi & WhatsApp Manual', 'module' => 'notifications', 'scope' => 'tenant', 'description' => 'Membuat pesan notifikasi dan tautan WhatsApp dinamis ke pelanggan/armada'],
            ['slug' => 'fleet.view', 'name' => 'Lihat Perusahaan Armada & Unit', 'module' => 'fleet', 'scope' => 'tenant', 'description' => 'Melihat profil perusahaan armada, unit kendaraan, PIC, dan rekap tagihan armada'],
            ['slug' => 'fleet.manage', 'name' => 'Kelola Perusahaan Armada & Otorisasi PIC', 'module' => 'fleet', 'scope' => 'tenant', 'description' => 'Mengelola master perusahaan armada, limit kredit/persetujuan, serta penugasan PIC'],

            // Tenant Scope — Phase 2H Operational (Purchasing Management: Suppliers, PO & Goods Receipts / GRN)
            ['slug' => 'purchasing.view', 'name' => 'Lihat Pemasok & Purchase Order', 'module' => 'purchasing', 'scope' => 'tenant', 'description' => 'Melihat daftar pemasok, pesanan pembelian (PO), dan penerimaan barang (GRN)'],
            ['slug' => 'purchasing.create', 'name' => 'Buat Pemasok & Purchase Order', 'module' => 'purchasing', 'scope' => 'tenant', 'description' => 'Mendaftarkan pemasok dan menerbitkan pesanan pembelian suku cadang cabang'],
            ['slug' => 'purchasing.receive', 'name' => 'Catat Penerimaan Barang (GRN)', 'module' => 'purchasing', 'scope' => 'tenant', 'description' => 'Menerima barang pesanan PO (penuh/bertahap) ke stok gudang cabang dan memperbarui HPP'],

            ['slug' => 'integrations.view', 'name' => 'Lihat Integrasi Kendaraan', 'module' => 'integrations', 'scope' => 'tenant', 'description' => 'Melihat status dan log event integrasi aplikasi kendaraan'],
            ['slug' => 'integrations.manage', 'name' => 'Jalankan Sinkronisasi Kendaraan', 'module' => 'integrations', 'scope' => 'tenant', 'description' => 'Mencari, mendaftarkan, dan menyinkronkan odometer ke aplikasi kendaraan'],

            ['slug' => 'subscriptions.view', 'name' => 'Lihat Status Langganan', 'module' => 'subscriptions', 'scope' => 'tenant', 'description' => 'Melihat paket, kuota cabang, dan masa berlaku langganan bengkel'],
            ['slug' => 'audit_logs.view', 'name' => 'Lihat Audit Log Bengkel', 'module' => 'audit_logs', 'scope' => 'tenant', 'description' => 'Memeriksa rekam jejak aktivitas sensitif bengkel'],
            ['slug' => 'reports.view', 'name' => 'Lihat Laporan & Ekspor Data', 'module' => 'reports', 'scope' => 'tenant', 'description' => 'Melihat ringkasan laporan dan mengekspor data bengkel'],
            ['slug' => 'settings.manage', 'name' => 'Kelola Pengaturan Sistem Bengkel', 'module' => 'settings', 'scope' => 'tenant', 'description' => 'Mengubah pengaturan operasional bengkel'],
        ];
    }

    /**
     * Template permission bawaan untuk masing-masing role tenant.
     *
     * @return array<string, array{name: string, description: string, permissions: list<string>}>
     */
    public static function tenantRoleTemplates(): array
    {
        $allTenantPermissions = array_values(array_map(
            fn (array $p) => $p['slug'],
            array_filter(self::permissions(), fn (array $p) => $p['scope'] === 'tenant')
        ));

        return [
            RoleSlug::Owner->value => [
                'name' => 'Owner Bengkel',
                'description' => 'Pemilik bengkel dengan akses penuh seluruh cabang dan pengaturan.',
                'permissions' => $allTenantPermissions,
            ],
            RoleSlug::Manager->value => [
                'name' => 'Manager Bengkel',
                'description' => 'Manajer operasional cabang dengan akses supervisi, user, laporan, dan audit.',
                'permissions' => [
                    'dashboard.view',
                    'tenant_profile.view',
                    'branches.view',
                    'users.view', 'users.create', 'users.update',
                    'roles.view',
                    'customers.view', 'customers.create', 'customers.update',
                    'vehicles.view', 'vehicles.create', 'vehicles.update',
                    'vehicle_types.view', 'vehicle_types.manage',
                    'bookings.view', 'bookings.create', 'bookings.update', 'bookings.cancel',
                    'booking_payments.view', 'booking_payments.create', 'booking_payments.verify', 'dp_settings.manage',
                    'checkins.view', 'checkins.create',
                    'work_orders.view', 'work_orders.create', 'work_orders.update', 'work_orders.transition',
                    'estimates.view', 'estimates.create', 'estimates.send', 'estimates.approve', 'estimates.record_manual_approval',
                    'mechanics.assign', 'mechanic_tasks.view', 'mechanic_tasks.execute',
                    'spareparts.view', 'spareparts.manage', 'inventory.manage',
                    'stock_opnames.create', 'stock_opnames.approve',
                    'stock_transfers.create', 'stock_transfers.receive',
                    'purchasing.view', 'purchasing.create', 'purchasing.receive',
                    'invoices.view', 'invoices.create', 'invoices.pay', 'invoices.void', 'invoices.approve_credit',
                    'qc.execute', 'work_orders.handover',
                    'notifications.view', 'notifications.manage',
                    'fleet.view', 'fleet.manage',
                    'integrations.view', 'integrations.manage',
                    'subscriptions.view',
                    'audit_logs.view',
                    'reports.view',
                ],
            ],
            RoleSlug::ServiceAdvisor->value => [
                'name' => 'Service Advisor',
                'description' => 'Mengelola booking, check-in kendaraan, inspeksi, dan Work Order.',
                'permissions' => [
                    'dashboard.view',
                    'branches.view',
                    'customers.view', 'customers.create', 'customers.update',
                    'vehicles.view', 'vehicles.create', 'vehicles.update',
                    'vehicle_types.view',
                    'bookings.view', 'bookings.create', 'bookings.update', 'bookings.cancel',
                    'booking_payments.view', 'booking_payments.create',
                    'checkins.view', 'checkins.create',
                    'work_orders.view', 'work_orders.create', 'work_orders.update', 'work_orders.transition',
                    'estimates.view', 'estimates.create', 'estimates.send', 'estimates.record_manual_approval',
                    'mechanics.assign', 'mechanic_tasks.view',
                    'spareparts.view', 'inventory.manage',
                    'invoices.view', 'invoices.create',
                    'qc.execute', 'work_orders.handover',
                    'notifications.view', 'notifications.manage',
                    'fleet.view', 'fleet.manage',
                    'integrations.view', 'integrations.manage',
                ],
            ],
            RoleSlug::Mechanic->value => [
                'name' => 'Mekanik',
                'description' => 'Fokus pada pengerjaan teknis kendaraan yang ditugaskan padanya.',
                'permissions' => [
                    'dashboard.view',
                    'vehicles.view',
                    'vehicle_types.view',
                    'work_orders.view',
                    'mechanic_tasks.view', 'mechanic_tasks.execute',
                    'spareparts.view',
                    'notifications.view',
                ],
            ],
            RoleSlug::Warehouse->value => [
                'name' => 'Petugas Gudang',
                'description' => 'Mengelola suku cadang, inventori, dan mutasi barang cabang.',
                'permissions' => [
                    'dashboard.view',
                    'branches.view',
                    'vehicle_types.view',
                    'work_orders.view',
                    'mechanic_tasks.view',
                    'spareparts.view', 'spareparts.manage', 'inventory.manage',
                    'stock_opnames.create',
                    'stock_transfers.create', 'stock_transfers.receive',
                    'purchasing.view', 'purchasing.create', 'purchasing.receive',
                    'notifications.view',
                ],
            ],
            RoleSlug::Cashier->value => [
                'name' => 'Kasir',
                'description' => 'Mengelola verifikasi DP booking, penagihan invoice, pembayaran pelanggan, dan cetak bukti bayar.',
                'permissions' => [
                    'dashboard.view',
                    'customers.view',
                    'vehicles.view',
                    'bookings.view',
                    'booking_payments.view', 'booking_payments.create', 'booking_payments.verify',
                    'work_orders.view', 'work_orders.handover',
                    'estimates.view',
                    'spareparts.view',
                    'purchasing.view',
                    'invoices.view', 'invoices.create', 'invoices.pay', 'invoices.void',
                    'notifications.view', 'notifications.manage',
                    'fleet.view',
                    'reports.view',
                ],
            ],
            RoleSlug::Customer->value => [
                'name' => 'Pelanggan',
                'description' => 'Akses portal khusus kendaraan, booking online, upload bukti DP, dan pantauan WO milik sendiri.',
                'permissions' => [
                    'dashboard.view',
                    'bookings.view', 'bookings.create', 'bookings.cancel',
                    'booking_payments.view', 'booking_payments.create',
                    'work_orders.view',
                    'estimates.view', 'estimates.approve',
                    'invoices.view',
                    'notifications.view',
                ],
            ],
            RoleSlug::FleetManager->value => [
                'name' => 'Fleet Manager',
                'description' => 'Penanggung jawab kendaraan, booking, dan transaksi perusahaan armada yang ditugaskan.',
                'permissions' => [
                    'dashboard.view',
                    'bookings.view', 'bookings.create', 'bookings.cancel',
                    'booking_payments.view', 'booking_payments.create',
                    'work_orders.view',
                    'estimates.view', 'estimates.approve',
                    'invoices.view',
                    'notifications.view',
                    'fleet.view',
                ],
            ],
        ];
    }

    public static function syncPermissionsAndPlatformRole(): Role
    {
        foreach (self::permissions() as $permData) {
            Permission::query()->updateOrCreate(
                ['slug' => $permData['slug']],
                $permData
            );
        }

        $superAdminRole = Role::query()->updateOrCreate(
            ['tenant_id' => null, 'slug' => RoleSlug::SuperAdmin->value],
            [
                'name' => RoleSlug::SuperAdmin->label(),
                'scope' => 'platform',
                'is_system' => true,
                'description' => 'Administrator utama platform SaaS Bengkel Management System.',
            ]
        );

        $platformPermissionIds = Permission::query()
            ->where('scope', 'platform')
            ->pluck('id')
            ->all();

        $superAdminRole->permissions()->sync($platformPermissionIds);

        return $superAdminRole;
    }

    /**
     * Inisialisasi seluruh role standar beserta permission awal untuk sebuah tenant.
     *
     * @return array<string, Role>
     */
    public static function provisionTenantRoles(Tenant $tenant, bool $syncSystemDefaults = false): array
    {
        $permissionsBySlug = Permission::query()
            ->where('scope', 'tenant')
            ->pluck('id', 'slug');

        $createdRoles = [];

        foreach (self::tenantRoleTemplates() as $slug => $template) {
            $role = Role::query()->updateOrCreate(
                ['tenant_id' => $tenant->id, 'slug' => $slug],
                [
                    'name' => $template['name'],
                    'scope' => 'tenant',
                    'is_system' => true,
                    'description' => $template['description'],
                ]
            );

            $permIds = [];
            foreach ($template['permissions'] as $permSlug) {
                if (isset($permissionsBySlug[$permSlug])) {
                    $permIds[] = $permissionsBySlug[$permSlug];
                }
            }

            if ($role->wasRecentlyCreated || $role->permissions()->count() === 0) {
                $role->permissions()->sync($permIds);
            } elseif ($syncSystemDefaults) {
                $role->permissions()->syncWithoutDetaching($permIds);
            }

            $createdRoles[$slug] = $role;
        }

        return $createdRoles;
    }
}
