import 'package:flutter/material.dart';
import '../../auth/auth_controller.dart';
import '../../core/glass_theme.dart';
import '../../core/indonesian_format.dart';
import '../../models/bms_models.dart';
import '../../offline_queue/mechanic_offline_queue.dart';

class MechanicHomeScreen extends StatefulWidget {
  final AuthController authController;
  final MechanicOfflineQueue offlineQueue;

  const MechanicHomeScreen({
    super.key,
    required this.authController,
    required this.offlineQueue,
  });

  @override
  State<MechanicHomeScreen> createState() => _MechanicHomeScreenState();
}

class _MechanicHomeScreenState extends State<MechanicHomeScreen> {
  List<MechanicTaskItem> _tasks = [];
  bool _loading = true;
  String? _loadError;

  @override
  void initState() {
    super.initState();
    _loadTasks();
  }

  Future<void> _loadTasks() async {
    setState(() {
      _loading = true;
      _loadError = null;
    });
    try {
      final resp = await widget.authController.apiClient.get('/mechanic-tasks');
      final raw = (resp['data'] as List<dynamic>?) ?? const [];
      if (!mounted) return;
      setState(() {
        _tasks = raw
            .whereType<Map<String, dynamic>>()
            .map(MechanicTaskItem.fromJson)
            .toList();
      });
    } catch (e) {
      if (!mounted) return;
      setState(() => _loadError = e.toString());
    } finally {
      if (mounted) {
        setState(() => _loading = false);
      }
    }
  }

  Future<void> _recordQuickAction(MechanicTaskItem task, String logType) async {
    final messenger = ScaffoldMessenger.of(context);
    final draft = OfflineMechanicDraft(
      clientDraftUuid: MechanicOfflineQueue.generateClientDraftUuid(),
      workOrderId: task.workOrderId,
      woNumber: task.woNumber,
      mechanicAssignmentId: task.assignmentId,
      logType: logType,
      durationMinutes: logType == 'complete' ? (task.estimatedMinutes > 0 ? task.estimatedMinutes : 45) : null,
      notes: 'Aksi cepat mekanik ($logType) dari perangkat mobile',
      createdAtIso: DateTime.now().toIso8601String(),
    );

    final result = await widget.offlineQueue.submitOrQueueDraft(draft);
    final message = result.syncStatus == 'synced'
        ? 'Status kerja ${task.woNumber} tersinkron ke server.'
        : 'Disimpan ke Draft Lokal (${task.woNumber}) — otomatis dikirim saat sinyal stabil.';

    messenger.showSnackBar(SnackBar(content: Text(message)));
    if (result.syncStatus == 'synced') {
      await _loadTasks();
    }
  }

  Future<void> _openFindingAndChecklistSheet(MechanicTaskItem task) async {
    final notesCtrl = TextEditingController();
    final itemNameCtrl = TextEditingController();
    final qtyCtrl = TextEditingController(text: '1');
    final priceCtrl = TextEditingController(text: '150.000');
    final photoPathCtrl = TextEditingController();
    var isFinding = false;
    var checkBrakeOk = true;
    var checkFluidOk = true;

    await showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.white.withValues(alpha: 0.96),
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(26)),
      ),
      builder: (sheetCtx) {
        return StatefulBuilder(
          builder: (ctx, setSheetState) {
            return Padding(
              padding: EdgeInsets.fromLTRB(
                20,
                20,
                20,
                MediaQuery.of(ctx).viewInsets.bottom + 20,
              ),
              child: SingleChildScrollView(
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    Text(
                      'Catatan Kerja, Checklist & Temuan — ${task.woNumber}',
                      style: const TextStyle(
                        fontSize: 16,
                        fontWeight: FontWeight.w800,
                      ),
                    ),
                    const SizedBox(height: 12),
                    SwitchListTile(
                      contentPadding: EdgeInsets.zero,
                      title: const Text(
                        'Ajukan Temuan Pekerjaan / Suku Cadang Tambahan',
                        style: TextStyle(fontSize: 13, fontWeight: FontWeight.w600),
                      ),
                      value: isFinding,
                      onChanged: (v) => setSheetState(() => isFinding = v),
                    ),
                    CheckboxListTile(
                      contentPadding: EdgeInsets.zero,
                      title: const Text('Checklist: Sistem Pengereman & Suspensi Aman', style: TextStyle(fontSize: 13)),
                      value: checkBrakeOk,
                      onChanged: (v) => setSheetState(() => checkBrakeOk = v ?? true),
                    ),
                    CheckboxListTile(
                      contentPadding: EdgeInsets.zero,
                      title: const Text('Checklist: Level Oli & Cairan Pendingin Sesuai', style: TextStyle(fontSize: 13)),
                      value: checkFluidOk,
                      onChanged: (v) => setSheetState(() => checkFluidOk = v ?? true),
                    ),
                    const SizedBox(height: 8),
                    TextField(
                      key: const Key('mechanic_notes_field'),
                      controller: notesCtrl,
                      maxLines: 2,
                      decoration: const InputDecoration(
                        labelText: 'Catatan Teknis Mekanik *',
                      ),
                    ),
                    const SizedBox(height: 10),
                    TextField(
                      controller: photoPathCtrl,
                      decoration: const InputDecoration(
                        labelText: 'Lampiran Foto Bukti Lokal (Opsional)',
                        hintText: '/storage/emulated/0/DCIM/temuan_rem.jpg',
                      ),
                    ),
                    if (isFinding) ...[
                      const SizedBox(height: 12),
                      TextField(
                        key: const Key('finding_item_name_field'),
                        controller: itemNameCtrl,
                        decoration: const InputDecoration(
                          labelText: 'Nama Pekerjaan / Suku Cadang Tambahan *',
                        ),
                      ),
                      const SizedBox(height: 10),
                      Row(
                        children: [
                          Expanded(
                            child: IndonesianNumberField(
                              controller: qtyCtrl,
                              label: 'Qty',
                              allowDecimal: true,
                            ),
                          ),
                          const SizedBox(width: 10),
                          Expanded(
                            flex: 2,
                            child: IndonesianNumberField(
                              controller: priceCtrl,
                              label: 'Estimasi Harga',
                              isCurrency: true,
                            ),
                          ),
                        ],
                      ),
                    ],
                    const SizedBox(height: 16),
                    FilledButton(
                      key: const Key('save_mechanic_draft_button'),
                      onPressed: () async {
                        final navigator = Navigator.of(sheetCtx);
                        final messenger = ScaffoldMessenger.of(context);
                        final requestedItems = isFinding && itemNameCtrl.text.trim().isNotEmpty
                            ? [
                                RequestedFindingItem(
                                  itemType: 'sparepart',
                                  itemName: itemNameCtrl.text.trim(),
                                  qty: IndonesianFormat.parseNumber(qtyCtrl.text) <= 0
                                      ? 1
                                      : IndonesianFormat.parseNumber(qtyCtrl.text),
                                  unitPrice: IndonesianFormat.parseNumber(priceCtrl.text),
                                ),
                              ]
                            : null;

                        final draft = OfflineMechanicDraft(
                          clientDraftUuid: MechanicOfflineQueue.generateClientDraftUuid(),
                          workOrderId: task.workOrderId,
                          woNumber: task.woNumber,
                          mechanicAssignmentId: task.assignmentId,
                          logType: isFinding ? 'additional_finding' : 'checklist',
                          notes: notesCtrl.text.trim().isEmpty
                              ? 'Pemeriksaan checklist teknis selesai'
                              : notesCtrl.text.trim(),
                          checklistPayload: [
                            {'item': 'Pengereman & Suspensi', 'status': checkBrakeOk ? 'ok' : 'attention'},
                            {'item': 'Fluida & Oli', 'status': checkFluidOk ? 'ok' : 'attention'},
                          ],
                          requestedItemsPayload: requestedItems,
                          localPhotoPath: photoPathCtrl.text.trim().isEmpty ? null : photoPathCtrl.text.trim(),
                          createdAtIso: DateTime.now().toIso8601String(),
                        );

                        final saved = await widget.offlineQueue.submitOrQueueDraft(draft);
                        navigator.pop();
                        messenger.showSnackBar(
                          SnackBar(
                            content: Text(
                              saved.syncStatus == 'synced'
                                  ? 'Laporan mekanik berhasil dikirim ke Service Advisor.'
                                  : 'Tersimpan di Antrean Draft Offline (${saved.clientDraftUuid}).',
                            ),
                          ),
                        );
                      },
                      child: const Text('Simpan & Sinkronkan'),
                    ),
                  ],
                ),
              ),
            );
          },
        );
      },
    );
  }

  @override
  Widget build(BuildContext context) {
    return ListenableBuilder(
      listenable: widget.offlineQueue,
      builder: (context, _) {
        final user = widget.authController.user;
        final pending = widget.offlineQueue.pendingCount;

        return LiquidGlassScaffold(
          appBar: AppBar(
            title: Text('Tugas Mekanik • ${user?.name ?? ''}'),
            actions: [
              FilterChip(
                label: Text(
                  widget.offlineQueue.forceOfflineMode ? 'Mode Offline' : 'Online',
                  style: const TextStyle(fontSize: 11, fontWeight: FontWeight.w700),
                ),
                selected: widget.offlineQueue.forceOfflineMode,
                onSelected: (val) {
                  setState(() => widget.offlineQueue.forceOfflineMode = val);
                },
              ),
              IconButton(
                tooltip: 'Keluar',
                onPressed: widget.authController.logout,
                icon: const Icon(Icons.logout_rounded),
              ),
            ],
          ),
          body: RefreshIndicator(
            onRefresh: _loadTasks,
            child: ListView(
              padding: const EdgeInsets.all(16),
              children: [
                GlassCard(
                  margin: const EdgeInsets.only(bottom: 14),
                  child: Row(
                    children: [
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              pending > 0
                                  ? '$pending Draft Lokal Menunggu Sinkronisasi'
                                  : 'Seluruh Log Kerja Tersinkronisasi',
                              style: const TextStyle(
                                fontWeight: FontWeight.w800,
                                fontSize: 14,
                                color: BmsGlassTheme.slate900,
                              ),
                            ),
                            const SizedBox(height: 4),
                            const Text(
                              'Mendukung penyimpanan draft saat sinyal lemah di area pit bengkel secara idempoten.',
                              style: TextStyle(fontSize: 12, color: BmsGlassTheme.slate500),
                            ),
                          ],
                        ),
                      ),
                      if (pending > 0)
                        FilledButton.tonal(
                          key: const Key('sync_offline_drafts_button'),
                          onPressed: widget.offlineQueue.isSyncing
                              ? null
                              : () async {
                                  final messenger = ScaffoldMessenger.of(context);
                                  widget.offlineQueue.forceOfflineMode = false;
                                  final count = await widget.offlineQueue.syncPendingDrafts();
                                  messenger.showSnackBar(
                                    SnackBar(content: Text('$count draft berhasil disinkronkan ke server.')),
                                  );
                                  await _loadTasks();
                                },
                          child: Text(widget.offlineQueue.isSyncing ? 'Sinkron...' : 'Sinkronkan ($pending)'),
                        ),
                    ],
                  ),
                ),
                if (_loading)
                  const Padding(
                    padding: EdgeInsets.all(32),
                    child: Center(child: CircularProgressIndicator()),
                  )
                else if (_loadError != null && _tasks.isEmpty)
                  GlassCard(
                    child: Text(
                      'Tidak dapat memuat daftar tugas baru ($_loadError). Draft lokal tetap aman tersimpan.',
                      style: const TextStyle(fontSize: 12, color: BmsGlassTheme.slate700),
                    ),
                  )
                else if (_tasks.isEmpty)
                  const GlassCard(
                    child: Text(
                      'Belum ada penugasan Work Order aktif untuk Anda saat ini.',
                      style: TextStyle(fontSize: 13, color: BmsGlassTheme.slate700),
                    ),
                  )
                else
                  ..._tasks.map(
                    (task) => GlassCard(
                      margin: const EdgeInsets.only(bottom: 12),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Row(
                            mainAxisAlignment: MainAxisAlignment.spaceBetween,
                            children: [
                              Text(
                                '${task.woNumber} • ${task.plateNumber}',
                                style: const TextStyle(
                                  fontWeight: FontWeight.w800,
                                  fontSize: 15,
                                  color: BmsGlassTheme.slate900,
                                ),
                              ),
                              GlassBadge(label: task.assignmentStatus.toUpperCase()),
                            ],
                          ),
                          const SizedBox(height: 4),
                          Text(
                            '${task.vehicleLabel} • Peran: ${task.assignmentRole}',
                            style: const TextStyle(fontSize: 12, color: BmsGlassTheme.slate500),
                          ),
                          const SizedBox(height: 8),
                          Text(
                            'Keluhan: ${task.complaint}',
                            style: const TextStyle(fontSize: 13, color: BmsGlassTheme.slate700),
                          ),
                          if (task.reworkCount > 0 || (task.reworkNotes != null && task.reworkNotes!.isNotEmpty)) ...[
                            const SizedBox(height: 8),
                            Container(
                              padding: const EdgeInsets.all(10),
                              decoration: BoxDecoration(
                                color: const Color(0xFFFFE4E6),
                                borderRadius: BorderRadius.circular(14),
                                border: Border.all(color: const Color(0xFFFDA4AF)),
                              ),
                              child: Text(
                                'REWORK QC (${task.reworkCount}x): ${task.reworkNotes ?? 'Periksa kembali item QC'}',
                                style: const TextStyle(
                                  fontSize: 12,
                                  fontWeight: FontWeight.w700,
                                  color: Color(0xFF9F1239),
                                ),
                              ),
                            ),
                          ],
                          const SizedBox(height: 12),
                          Wrap(
                            spacing: 8,
                            runSpacing: 8,
                            children: [
                              OutlinedButton(
                                onPressed: () => _recordQuickAction(task, 'start'),
                                child: const Text('Mulai'),
                              ),
                              OutlinedButton(
                                onPressed: () => _recordQuickAction(task, 'pause'),
                                child: const Text('Jeda'),
                              ),
                              FilledButton.tonal(
                                onPressed: () => _openFindingAndChecklistSheet(task),
                                child: const Text('Checklist & Temuan'),
                              ),
                              FilledButton(
                                onPressed: () => _recordQuickAction(task, 'complete'),
                                child: const Text('Selesai'),
                              ),
                            ],
                          ),
                        ],
                      ),
                    ),
                  ),
              ],
            ),
          ),
        );
      },
    );
  }
}
