import 'dart:convert';
import 'package:flutter/foundation.dart';
import '../api/bms_api_client.dart';
import '../local_storage/key_value_store.dart';
import '../models/bms_models.dart';

class MechanicOfflineQueue extends ChangeNotifier {
  static const String storageKey = 'bms.offline.mechanic_drafts';
  static int _seq = 1;

  final BmsApiClient apiClient;
  final KeyValueStore store;
  bool forceOfflineMode;
  bool _isSyncing = false;
  List<OfflineMechanicDraft> _drafts = [];

  MechanicOfflineQueue({
    required this.apiClient,
    required this.store,
    this.forceOfflineMode = false,
  });

  List<OfflineMechanicDraft> get drafts => List.unmodifiable(_drafts);

  List<OfflineMechanicDraft> get unsyncedDrafts =>
      _drafts.where((d) => d.syncStatus != 'synced').toList(growable: false);

  int get pendingCount => unsyncedDrafts.length;

  bool get isSyncing => _isSyncing;

  static String generateClientDraftUuid() {
    final now = DateTime.now().microsecondsSinceEpoch;
    final current = _seq++;
    return 'MOB-$now-$current';
  }

  Future<void> loadFromDisk() async {
    final raw = await store.readString(storageKey);
    if (raw == null || raw.isEmpty) {
      _drafts = [];
      notifyListeners();
      return;
    }

    try {
      final decoded = jsonDecode(raw) as List<dynamic>;
      _drafts = decoded
          .whereType<Map<String, dynamic>>()
          .map(OfflineMechanicDraft.fromStorageJson)
          .toList();
    } catch (_) {
      _drafts = [];
    }
    notifyListeners();
  }

  Future<void> _persist() async {
    final encoded = jsonEncode(_drafts.map((d) => d.toStorageJson()).toList());
    await store.writeString(storageKey, encoded);
    notifyListeners();
  }

  /// Menyimpan draft catatan/checklist/temuan mekanik secara lokal terlebih dahulu,
  /// lalu menyinkronkan ke server apabila sedang online.
  /// ATURAN WAJIB: Dilarang memutasi stok gudang atau invoice secara offline!
  Future<OfflineMechanicDraft> submitOrQueueDraft(OfflineMechanicDraft draft) async {
    if (!OfflineMechanicDraft.allowedOfflineLogTypes.contains(draft.logType)) {
      throw ArgumentError(
        'Operasi "${draft.logType}" ditolak: mutasi stok suku cadang dan transaksi keuangan wajib divalidasi langsung oleh server.',
      );
    }

    final existingIdx = _drafts.indexWhere(
      (d) => d.clientDraftUuid == draft.clientDraftUuid,
    );

    if (existingIdx >= 0) {
      _drafts[existingIdx] = draft;
    } else {
      _drafts.insert(0, draft);
    }
    await _persist();

    if (!forceOfflineMode) {
      await syncPendingDrafts();
    }

    return _drafts.firstWhere(
      (d) => d.clientDraftUuid == draft.clientDraftUuid,
      orElse: () => draft,
    );
  }

  /// Mengirim seluruh antrean draft yang belum tersinkron ke endpoint idempoten
  /// POST /api/v1/mechanic-tasks/sync-batch menggunakan client_draft_uuid unik.
  Future<int> syncPendingDrafts() async {
    if (_isSyncing || forceOfflineMode) return 0;

    final targets = _drafts.where((d) => d.syncStatus != 'synced').toList();
    if (targets.isEmpty) return 0;

    _isSyncing = true;
    notifyListeners();

    try {
      await apiClient.post(
        '/mechanic-tasks/sync-batch',
        body: {
          'drafts': targets.map((d) => d.toApiSyncPayload()).toList(),
        },
      );

      final syncedUuids = targets.map((t) => t.clientDraftUuid).toSet();
      _drafts = _drafts.map((d) {
        if (syncedUuids.contains(d.clientDraftUuid)) {
          return d.copyWith(syncStatus: 'synced', lastError: null);
        }
        return d;
      }).toList();

      await _persist();
      return syncedUuids.length;
    } on BmsApiException catch (e) {
      final status = e.isNetworkError ? 'pending' : 'failed';
      final targetUuids = targets.map((t) => t.clientDraftUuid).toSet();
      _drafts = _drafts.map((d) {
        if (targetUuids.contains(d.clientDraftUuid)) {
          return d.copyWith(syncStatus: status, lastError: e.message);
        }
        return d;
      }).toList();
      await _persist();
      return 0;
    } finally {
      _isSyncing = false;
      notifyListeners();
    }
  }
}
