import 'package:flutter/material.dart';
import '../../auth/auth_controller.dart';
import '../../core/glass_theme.dart';
import '../../core/indonesian_format.dart';
import '../../models/bms_models.dart';

class CustomerFleetHomeScreen extends StatefulWidget {
  final AuthController authController;

  const CustomerFleetHomeScreen({
    super.key,
    required this.authController,
  });

  @override
  State<CustomerFleetHomeScreen> createState() => _CustomerFleetHomeScreenState();
}

class _CustomerFleetHomeScreenState extends State<CustomerFleetHomeScreen> {
  int _tabIndex = 0;
  bool _loading = true;
  List<Map<String, dynamic>> _vehicles = [];
  List<Map<String, dynamic>> _workOrders = [];
  List<Map<String, dynamic>> _bookings = [];
  List<EstimateVersionSummary> _estimates = [];
  List<Map<String, dynamic>> _invoices = [];
  List<Map<String, dynamic>> _notifications = [];
  List<Map<String, dynamic>> _warranties = [];

  @override
  void initState() {
    super.initState();
    _refreshAll();
  }

  Future<void> _refreshAll() async {
    setState(() => _loading = true);
    final api = widget.authController.apiClient;

    Future<List<Map<String, dynamic>>> safeList(String path) async {
      try {
        final r = await api.get(path);
        final list = (r['data'] as List<dynamic>?) ?? const [];
        return list.whereType<Map<String, dynamic>>().toList();
      } catch (_) {
        return const [];
      }
    }

    final results = await Future.wait([
      safeList('/vehicles'),
      safeList('/work-orders'),
      safeList('/bookings'),
      safeList('/estimates'),
      safeList('/invoices'),
      safeList('/notifications'),
      safeList('/warranties'),
    ]);

    if (!mounted) return;
    setState(() {
      _vehicles = results[0];
      _workOrders = results[1];
      _bookings = results[2];
      _estimates = results[3].map(EstimateVersionSummary.fromEstimateJson).toList();
      _invoices = results[4];
      _notifications = results[5];
      _warranties = results[6];
      _loading = false;
    });
  }

  Future<void> _decideEstimate(EstimateVersionSummary est, String decision) async {
    final messenger = ScaffoldMessenger.of(context);
    try {
      await widget.authController.apiClient.post(
        '/estimate-versions/${est.versionId}/decide',
        body: {
          'decision': decision,
          'notes': decision == 'approved'
              ? 'Disetujui melalui Aplikasi Mobile'
              : 'Ditolak melalui Aplikasi Mobile',
        },
      );
      messenger.showSnackBar(
        SnackBar(
          content: Text(
            decision == 'approved'
                ? 'Estimasi ${est.estimateNumber} (${est.versionCode}) berhasil disetujui.'
                : 'Estimasi ${est.estimateNumber} ditolak.',
          ),
        ),
      );
      await _refreshAll();
    } catch (e) {
      messenger.showSnackBar(SnackBar(content: Text(e.toString())));
    }
  }

  Future<void> _requestOnlineInvoicePayment(Map<String, dynamic> inv) async {
    final messenger = ScaffoldMessenger.of(context);
    final invId = (inv['id'] as num?)?.toInt() ?? 0;
    final due = double.tryParse(inv['balance_due']?.toString() ?? '0') ?? 0;
    if (invId <= 0 || due <= 0) return;
    try {
      final res = await widget.authController.apiClient.post(
        '/invoices/$invId/online-payments',
        body: {'amount': due},
      );
      final data = (res['data'] as Map<String, dynamic>?) ?? const {};
      messenger.showSnackBar(
        SnackBar(
          content: Text(
            'Sesi pembayaran online dibuat (${data['provider_transaction_id'] ?? '-'}).',
          ),
        ),
      );
      await _refreshAll();
    } catch (e) {
      messenger.showSnackBar(SnackBar(content: Text(e.toString())));
    }
  }

  Future<void> _submitWarrantyClaim(int warrantyId, String warrantyNumber) async {
    final complaintCtrl = TextEditingController();
    await showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.white.withValues(alpha: 0.96),
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(26)),
      ),
      builder: (sheetCtx) {
        return Padding(
          padding: EdgeInsets.fromLTRB(
            20,
            20,
            20,
            MediaQuery.of(sheetCtx).viewInsets.bottom + 20,
          ),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Text(
                'Ajukan Klaim Garansi ($warrantyNumber)',
                style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w800),
              ),
              const SizedBox(height: 12),
              TextField(
                controller: complaintCtrl,
                decoration: const InputDecoration(labelText: 'Keluhan Pasca Servis *'),
              ),
              const SizedBox(height: 14),
              FilledButton(
                onPressed: () async {
                  final navigator = Navigator.of(sheetCtx);
                  final messenger = ScaffoldMessenger.of(context);
                  try {
                    await widget.authController.apiClient.post(
                      '/warranties/$warrantyId/claims',
                      body: {
                        'customer_complaint': complaintCtrl.text.trim().isEmpty
                            ? 'Pemeriksaan klaim garansi pasca servis'
                            : complaintCtrl.text.trim(),
                      },
                    );
                    navigator.pop();
                    messenger.showSnackBar(
                      const SnackBar(content: Text('Klaim garansi berhasil dikirim ke bengkel.')),
                    );
                    await _refreshAll();
                  } catch (e) {
                    messenger.showSnackBar(SnackBar(content: Text(e.toString())));
                  }
                },
                child: const Text('Kirim Klaim Garansi'),
              ),
            ],
          ),
        );
      },
    );
  }

  Future<void> _openCreateBookingDialog() async {
    if (_vehicles.isEmpty) return;
    int selectedVehicleId = (_vehicles.first['id'] as num?)?.toInt() ?? 0;
    final dateCtrl = TextEditingController(
      text: DateTime.now().add(const Duration(days: 1)).toIso8601String().substring(0, 10),
    );
    final timeCtrl = TextEditingController(text: '09:00');
    final complaintCtrl = TextEditingController();

    await showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.white.withValues(alpha: 0.96),
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(26)),
      ),
      builder: (sheetCtx) {
        return Padding(
          padding: EdgeInsets.fromLTRB(
            20,
            20,
            20,
            MediaQuery.of(sheetCtx).viewInsets.bottom + 20,
          ),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              const Text(
                'Buat Booking Servis Baru',
                style: TextStyle(fontSize: 16, fontWeight: FontWeight.w800),
              ),
              const SizedBox(height: 12),
              DropdownButtonFormField<int>(
                value: selectedVehicleId,
                decoration: const InputDecoration(labelText: 'Pilih Kendaraan'),
                items: _vehicles
                    .map(
                      (v) => DropdownMenuItem<int>(
                        value: (v['id'] as num?)?.toInt() ?? 0,
                        child: Text('${v['plate_number']} — ${v['brand']} ${v['model']}'),
                      ),
                    )
                    .toList(),
                onChanged: (val) => selectedVehicleId = val ?? selectedVehicleId,
              ),
              const SizedBox(height: 10),
              Row(
                children: [
                  Expanded(
                    child: TextField(
                      controller: dateCtrl,
                      decoration: const InputDecoration(labelText: 'Tanggal (YYYY-MM-DD)'),
                    ),
                  ),
                  const SizedBox(width: 10),
                  Expanded(
                    child: TextField(
                      controller: timeCtrl,
                      decoration: const InputDecoration(labelText: 'Jam (HH:MM)'),
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 10),
              TextField(
                key: const Key('booking_complaint_field'),
                controller: complaintCtrl,
                decoration: const InputDecoration(labelText: 'Keluhan / Kebutuhan Servis *'),
              ),
              const SizedBox(height: 16),
              FilledButton(
                key: const Key('submit_booking_button'),
                onPressed: () async {
                  final navigator = Navigator.of(sheetCtx);
                  final messenger = ScaffoldMessenger.of(context);
                  final branchId = widget.authController.apiClient.activeBranchId ??
                      widget.authController.user?.defaultBranchId ??
                      1;
                  try {
                    await widget.authController.apiClient.post(
                      '/bookings',
                      body: {
                        'branch_id': branchId,
                        'vehicle_id': selectedVehicleId,
                        'booking_date': dateCtrl.text.trim(),
                        'booking_time': timeCtrl.text.trim(),
                        'complaint': complaintCtrl.text.trim().isEmpty
                            ? 'Servis berkala terjadwal'
                            : complaintCtrl.text.trim(),
                      },
                    );
                    navigator.pop();
                    messenger.showSnackBar(
                      const SnackBar(content: Text('Booking servis berhasil diajukan.')),
                    );
                    await _refreshAll();
                  } catch (e) {
                    messenger.showSnackBar(SnackBar(content: Text(e.toString())));
                  }
                },
                child: const Text('Kirim Permintaan Booking'),
              ),
            ],
          ),
        );
      },
    );
  }

  @override
  Widget build(BuildContext context) {
    final user = widget.authController.user;
    final portalTitle = (user?.isFleetPic ?? false) ? 'Portal PIC Armada' : 'Portal Pelanggan';

    return LiquidGlassScaffold(
      appBar: AppBar(
        title: Text('$portalTitle • ${user?.name ?? ''}'),
        actions: [
          IconButton(
            tooltip: 'Muat Ulang',
            onPressed: _refreshAll,
            icon: const Icon(Icons.refresh_rounded),
          ),
          IconButton(
            tooltip: 'Keluar',
            onPressed: widget.authController.logout,
            icon: const Icon(Icons.logout_rounded),
          ),
        ],
      ),
      floatingActionButton: _tabIndex == 1 && _vehicles.isNotEmpty
          ? FloatingActionButton.extended(
              key: const Key('open_booking_sheet_fab'),
              onPressed: _openCreateBookingDialog,
              icon: const Icon(Icons.calendar_month_rounded),
              label: const Text('Booking Baru'),
            )
          : null,
      bottomNavigationBar: NavigationBar(
        backgroundColor: Colors.white.withValues(alpha: 0.85),
        selectedIndex: _tabIndex,
        onDestinationSelected: (idx) => setState(() => _tabIndex = idx),
        destinations: const [
          NavigationDestination(icon: Icon(Icons.directions_car_rounded), label: 'Kendaraan'),
          NavigationDestination(icon: Icon(Icons.event_available_rounded), label: 'Booking & DP'),
          NavigationDestination(icon: Icon(Icons.receipt_long_rounded), label: 'Estimasi & Tagihan'),
          NavigationDestination(icon: Icon(Icons.notifications_active_rounded), label: 'Notifikasi'),
        ],
      ),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : ListView(
              padding: const EdgeInsets.all(16),
              children: [
                if (_tabIndex == 0) ..._buildVehiclesAndWoTab(),
                if (_tabIndex == 1) ..._buildBookingsTab(),
                if (_tabIndex == 2) ..._buildEstimatesAndInvoicesTab(),
                if (_tabIndex == 3) ..._buildNotificationsTab(),
              ],
            ),
    );
  }

  List<Widget> _buildVehiclesAndWoTab() {
    return [
      const Text(
        'Kendaraan Terdaftar',
        style: TextStyle(fontSize: 15, fontWeight: FontWeight.w800),
      ),
      const SizedBox(height: 8),
      if (_vehicles.isEmpty)
        const GlassCard(child: Text('Belum ada unit kendaraan yang terhubung ke akun Anda.'))
      else
        ..._vehicles.map(
          (v) => GlassCard(
            margin: const EdgeInsets.only(bottom: 10),
            child: Row(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      '${v['plate_number']} • ${v['brand']} ${v['model']}',
                      style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 14),
                    ),
                    Text(
                      'Odometer Terakhir: ${IndonesianFormat.thousand((v['current_odometer'] as num?) ?? 0)} km'
                      '${v['fleet_division'] is Map<String, dynamic> ? ' • Divisi: ${(v['fleet_division'] as Map<String, dynamic>)['name']}' : ''}',
                      style: const TextStyle(fontSize: 12, color: BmsGlassTheme.slate500),
                    ),
                  ],
                ),
                const GlassBadge(label: 'AKTIF'),
              ],
            ),
          ),
        ),
      const SizedBox(height: 14),
      const Text(
        'Pantauan Work Order & Riwayat Servis',
        style: TextStyle(fontSize: 15, fontWeight: FontWeight.w800),
      ),
      const SizedBox(height: 8),
      if (_workOrders.isEmpty)
        const GlassCard(child: Text('Belum ada riwayat Work Order.'))
      else
        ..._workOrders.map(
          (wo) => GlassCard(
            margin: const EdgeInsets.only(bottom: 10),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    Text(
                      wo['wo_number']?.toString() ?? '-',
                      style: const TextStyle(fontWeight: FontWeight.w800),
                    ),
                    GlassBadge(label: (wo['status']?.toString() ?? '-').toUpperCase()),
                  ],
                ),
                const SizedBox(height: 4),
                Text(
                  wo['complaint']?.toString() ?? '-',
                  style: const TextStyle(fontSize: 12, color: BmsGlassTheme.slate700),
                ),
              ],
            ),
          ),
        ),
      if (_warranties.isNotEmpty) ...[
        const SizedBox(height: 14),
        const Text(
          'Garansi Servis Aktif',
          style: TextStyle(fontSize: 15, fontWeight: FontWeight.w800),
        ),
        const SizedBox(height: 8),
        ..._warranties.map((w) {
          final wid = (w['id'] as num?)?.toInt() ?? 0;
          final wNum = w['warranty_number']?.toString() ?? '-';
          final st = w['status']?.toString() ?? 'active';
          return GlassCard(
            margin: const EdgeInsets.only(bottom: 10),
            child: Row(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(wNum, style: const TextStyle(fontWeight: FontWeight.w800)),
                      Text(
                        'Berlaku s/d: ${w['end_date']?.toString().substring(0, 10) ?? '-'} • Status: ${st.toUpperCase()}',
                        style: const TextStyle(fontSize: 12, color: BmsGlassTheme.slate500),
                      ),
                    ],
                  ),
                ),
                if (st == 'active' && wid > 0)
                  OutlinedButton(
                    onPressed: () => _submitWarrantyClaim(wid, wNum),
                    child: const Text('Klaim'),
                  ),
              ],
            ),
          );
        }),
      ],
    ];
  }

  List<Widget> _buildBookingsTab() {
    if (_bookings.isEmpty) {
      return const [
        GlassCard(child: Text('Belum ada jadwal booking. Ketuk tombol Booking Baru di kanan bawah.')),
      ];
    }
    return _bookings
        .map(
          (b) => GlassCard(
            margin: const EdgeInsets.only(bottom: 10),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    Text(
                      b['booking_number']?.toString() ?? '-',
                      style: const TextStyle(fontWeight: FontWeight.w800),
                    ),
                    GlassBadge(label: (b['status']?.toString() ?? '-').toUpperCase()),
                  ],
                ),
                const SizedBox(height: 6),
                Text(
                  'Jadwal: ${b['booking_date'] ?? '-'} pukul ${b['booking_time'] ?? '-'}',
                  style: const TextStyle(fontSize: 12, color: BmsGlassTheme.slate700),
                ),
                Text(
                  'DP Dibutuhkan: ${IndonesianFormat.rupiah(double.tryParse(b['dp_required_amount']?.toString() ?? '0') ?? 0)} • Status DP: ${b['dp_status'] ?? '-'}',
                  style: const TextStyle(fontSize: 12, color: BmsGlassTheme.slate500),
                ),
              ],
            ),
          ),
        )
        .toList();
  }

  List<Widget> _buildEstimatesAndInvoicesTab() {
    return [
      const Text(
        'Persetujuan Estimasi Servis',
        style: TextStyle(fontSize: 15, fontWeight: FontWeight.w800),
      ),
      const SizedBox(height: 8),
      if (_estimates.isEmpty)
        const GlassCard(child: Text('Belum ada dokumen estimasi servis.'))
      else
        ..._estimates.map(
          (est) => GlassCard(
            margin: const EdgeInsets.only(bottom: 10),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    Text(
                      '${est.estimateNumber} (${est.versionCode})',
                      style: const TextStyle(fontWeight: FontWeight.w800),
                    ),
                    GlassBadge(label: est.status.toUpperCase()),
                  ],
                ),
                const SizedBox(height: 6),
                Text(
                  'Nilai Estimasi: ${IndonesianFormat.rupiah(est.grandTotal)}',
                  style: const TextStyle(
                    fontSize: 14,
                    fontWeight: FontWeight.w700,
                    color: BmsGlassTheme.primaryBlue,
                  ),
                ),
                if (est.latestTierLabel != null) ...[
                  const SizedBox(height: 4),
                  Text(
                    'Multi-Tier Approval: ${est.latestTierLabel}',
                    style: const TextStyle(fontSize: 11.5, fontWeight: FontWeight.w600, color: BmsGlassTheme.slate700),
                  ),
                ],
                if (est.status == 'sent') ...[
                  const SizedBox(height: 10),
                  Row(
                    children: [
                      FilledButton(
                        key: Key('approve_estimate_${est.versionId}'),
                        onPressed: () => _decideEstimate(est, 'approved'),
                        child: const Text('Setujui Estimasi'),
                      ),
                      const SizedBox(width: 8),
                      OutlinedButton(
                        onPressed: () => _decideEstimate(est, 'rejected'),
                        child: const Text('Tolak'),
                      ),
                    ],
                  ),
                ],
              ],
            ),
          ),
        ),
      const SizedBox(height: 14),
      const Text(
        'Invoice & Sisa Tagihan',
        style: TextStyle(fontSize: 15, fontWeight: FontWeight.w800),
      ),
      const SizedBox(height: 8),
      if (_invoices.isEmpty)
        const GlassCard(child: Text('Belum ada invoice diterbitkan.'))
      else
        ..._invoices.map((inv) {
          final grand = double.tryParse(inv['grand_total']?.toString() ?? '0') ?? 0;
          final dp = double.tryParse(inv['dp_allocated_amount']?.toString() ?? '0') ?? 0;
          final due = double.tryParse(inv['balance_due']?.toString() ?? '0') ?? 0;
          return GlassCard(
            margin: const EdgeInsets.only(bottom: 10),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    Text(
                      inv['invoice_number']?.toString() ?? '-',
                      style: const TextStyle(fontWeight: FontWeight.w800),
                    ),
                    GlassBadge(label: (inv['status']?.toString() ?? '-').toUpperCase()),
                  ],
                ),
                const SizedBox(height: 4),
                Text('Total: ${IndonesianFormat.rupiah(grand)} • Potongan DP: ${IndonesianFormat.rupiah(dp)}'),
                Text(
                  'Sisa Tagihan: ${IndonesianFormat.rupiah(due)}',
                  style: const TextStyle(fontWeight: FontWeight.w800, color: Color(0xFFBE123C)),
                ),
                if (due > 0 && (inv['status']?.toString() ?? '') != 'voided') ...[
                  const SizedBox(height: 8),
                  Align(
                    alignment: Alignment.centerRight,
                    child: FilledButton.tonalIcon(
                      onPressed: () => _requestOnlineInvoicePayment(inv),
                      icon: const Icon(Icons.qr_code_2_rounded, size: 18),
                      label: const Text('Bayar Online'),
                    ),
                  ),
                ],
              ],
            ),
          );
        }),
    ];
  }

  List<Widget> _buildNotificationsTab() {
    if (_notifications.isEmpty) {
      return const [GlassCard(child: Text('Belum ada notifikasi masuk.'))];
    }
    return _notifications
        .map(
          (n) => GlassCard(
            margin: const EdgeInsets.only(bottom: 10),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  n['title']?.toString() ?? '-',
                  style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 14),
                ),
                const SizedBox(height: 4),
                Text(
                  n['message']?.toString() ?? '-',
                  style: const TextStyle(fontSize: 12, color: BmsGlassTheme.slate700),
                ),
              ],
            ),
          ),
        )
        .toList();
  }
}
