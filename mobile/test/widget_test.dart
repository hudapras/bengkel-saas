import 'dart:convert';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';

import 'package:bms_mobile/api/bms_api_client.dart';
import 'package:bms_mobile/auth/auth_controller.dart';
import 'package:bms_mobile/core/indonesian_format.dart';
import 'package:bms_mobile/local_storage/key_value_store.dart';
import 'package:bms_mobile/main.dart';
import 'package:bms_mobile/models/bms_models.dart';
import 'package:bms_mobile/offline_queue/mechanic_offline_queue.dart';

void main() {
  group('Standarisasi Format Nominal & Angka Indonesia (Anti Salah Nol)', () {
    test('memformat ribuan titik, Rupiah, petunjuk magnitudo, dan parsing koma desimal', () {
      expect(IndonesianFormat.thousand(150000), '150.000');
      expect(IndonesianFormat.rupiah(1250000), 'Rp 1.250.000');
      expect(IndonesianFormat.magnitudeHint(150000), '150 rb');
      expect(IndonesianFormat.magnitudeHint(1500000), '1,5 jt');
      expect(IndonesianFormat.parseNumber('Rp 1.250.000'), 1250000);
      expect(IndonesianFormat.parseNumber('12,5'), 12.5);

      const formatter = IndonesianNumberInputFormatter();
      final formatted = formatter.formatEditUpdate(
        const TextEditingValue(text: ''),
        const TextEditingValue(text: '2500000'),
      );
      expect(formatted.text, '2.500.000');
    });
  });

  group('Antrean Draft Offline Mekanik & Sinkronisasi Idempoten', () {
    test('menyimpan draft lokal saat offline, memblokir mutasi stok/keuangan offline, dan sinkron idempoten', () async {
      var syncCallCount = 0;
      String? capturedDraftUuid;

      final mockHttp = MockClient((request) async {
        if (request.url.path.endsWith('/mechanic-tasks/sync-batch')) {
          syncCallCount++;
          final body = jsonDecode(request.body) as Map<String, dynamic>;
          final drafts = body['drafts'] as List<dynamic>;
          capturedDraftUuid = (drafts.first as Map<String, dynamic>)['client_draft_uuid']?.toString();
          return http.Response(
            jsonEncode({
              'success': true,
              'message': 'Sinkronisasi berhasil',
              'data': drafts,
            }),
            200,
          );
        }
        return http.Response(jsonEncode({'success': true, 'data': []}), 200);
      });

      final store = InMemoryKeyValueStore();
      final api = BmsApiClient(
        baseUrl: 'https://bengkel.test/api/v1',
        bearerToken: 'tok-mech',
        httpClient: mockHttp,
      );
      final queue = MechanicOfflineQueue(
        apiClient: api,
        store: store,
        forceOfflineMode: true,
      );

      // Larangan mutasi stok atau keuangan secara offline tanpa validasi server
      expect(
        () => queue.submitOrQueueDraft(
          OfflineMechanicDraft(
            clientDraftUuid: 'ILLEGAL-01',
            workOrderId: 10,
            woNumber: 'WO-JKT-0001',
            logType: 'stock_out',
            createdAtIso: '2026-11-29T08:00:00Z',
          ),
        ),
        throwsArgumentError,
      );

      // Simpan temuan tambahan saat offline -> tersimpan persisten di penyimpanan lokal
      final draft = OfflineMechanicDraft(
        clientDraftUuid: 'MOB-OFFLINE-UUID-001',
        workOrderId: 10,
        woNumber: 'WO-JKT-0001',
        mechanicAssignmentId: 4,
        logType: 'additional_finding',
        notes: 'Kampas rem depan tipis perlu diganti',
        requestedItemsPayload: const [
          RequestedFindingItem(
            itemType: 'sparepart',
            itemName: 'Brake Pad Depan',
            qty: 1,
            unitPrice: 350000,
          ),
        ],
        createdAtIso: '2026-11-29T08:05:00Z',
      );

      await queue.submitOrQueueDraft(draft);
      expect(queue.pendingCount, 1);
      expect(syncCallCount, 0);

      // Pastikan bertahan ketika dimuat ulang dari disk lokal
      final reloadedQueue = MechanicOfflineQueue(
        apiClient: api,
        store: store,
        forceOfflineMode: false,
      );
      await reloadedQueue.loadFromDisk();
      expect(reloadedQueue.pendingCount, 1);

      // Sinkronisasi mengirim client_draft_uuid yang sama & tidak menduplikasi pengiriman berikutnya
      final synced = await reloadedQueue.syncPendingDrafts();
      expect(synced, 1);
      expect(capturedDraftUuid, 'MOB-OFFLINE-UUID-001');
      expect(reloadedQueue.pendingCount, 0);

      final secondSync = await reloadedQueue.syncPendingDrafts();
      expect(secondSync, 0);
      expect(syncCallCount, 1);
    });
  });

  group('Navigasi Berbasis Role & Alur Widget Mobile (Mekanik vs Pelanggan/Armada)', () {
    testWidgets('Login sebagai Mekanik mengarahkan ke layar Tugas Mekanik', (tester) async {
      final mockHttp = MockClient((request) async {
        if (request.url.path.endsWith('/auth/login')) {
          return http.Response(
            jsonEncode({
              'success': true,
              'data': {
                'token': 'sanctum-mech-token',
                'user': {
                  'id': 5,
                  'name': 'Budi Mekanik',
                  'email': 'mechanic@majujaya.demo.test',
                  'default_branch_id': 1,
                  'roles': [
                    {'slug': 'mechanic', 'name': 'Mekanik'},
                  ],
                  'permissions': ['mechanic_tasks.view', 'mechanic_tasks.execute'],
                  'branches': [
                    {'id': 1, 'branch_code': 'JKT-SLT', 'name': 'Jakarta Selatan'},
                  ],
                },
                'tenant': {'name': 'Bengkel Maju Jaya'},
              },
            }),
            200,
          );
        }
        if (request.url.path.endsWith('/mechanic-tasks')) {
          return http.Response(
            jsonEncode({
              'success': true,
              'data': [
                {
                  'id': 77,
                  'work_order_id': 12,
                  'assignment_role': 'lead',
                  'status': 'in_progress',
                  'estimated_minutes': 60,
                  'actual_duration_minutes': 15,
                  'work_order': {
                    'id': 12,
                    'wo_number': 'WO-JKT-202611-0012',
                    'status': 'in_progress',
                    'complaint': 'Ganti oli & cek rem',
                    'vehicle': {
                      'plate_number': 'B 1234 ABC',
                      'brand': 'Toyota',
                      'model': 'Innova Zenix',
                    },
                  },
                },
              ],
            }),
            200,
          );
        }
        return http.Response(jsonEncode({'success': true, 'data': []}), 200);
      });

      final store = InMemoryKeyValueStore();
      final api = BmsApiClient(baseUrl: 'https://bengkel.test/api/v1', httpClient: mockHttp);
      final auth = AuthController(apiClient: api, store: store);
      final queue = MechanicOfflineQueue(apiClient: api, store: store);
      await auth.restoreSession();

      await tester.pumpWidget(BmsMobileApp(authController: auth, offlineQueue: queue));
      await tester.pumpAndSettle();

      expect(find.text('Masuk ke Ruang Kerja'), findsOneWidget);

      await tester.enterText(find.byKey(const Key('login_email_field')), 'mechanic@majujaya.demo.test');
      await tester.enterText(find.byKey(const Key('login_password_field')), 'Password123!');
      await tester.tap(find.byKey(const Key('login_submit_button')));
      await tester.pumpAndSettle();

      expect(find.textContaining('Tugas Mekanik • Budi Mekanik'), findsOneWidget);
      expect(find.textContaining('WO-JKT-202611-0012 • B 1234 ABC'), findsOneWidget);
    });

    testWidgets('Portal Pelanggan / PIC Armada menampilkan estimasi dan menyetujui estimasi servis', (tester) async {
      var approvedDecisionSent = false;

      final mockHttp = MockClient((request) async {
        final path = request.url.path;
        if (path.endsWith('/auth/me')) {
          return http.Response(
            jsonEncode({
              'success': true,
              'data': {
                'user': {
                  'id': 9,
                  'name': 'Hendra PIC Armada',
                  'email': 'fleet@majujaya.demo.test',
                  'fleet_company_id': 1,
                  'roles': [
                    {'slug': 'fleet_manager'},
                  ],
                  'permissions': ['estimates.view', 'estimates.approve'],
                  'branches': [],
                },
                'tenant': {'name': 'Bengkel Maju Jaya'},
              },
            }),
            200,
          );
        }
        if (path.endsWith('/vehicles')) {
          return http.Response(
            jsonEncode({
              'success': true,
              'data': [
                {
                  'id': 1,
                  'plate_number': 'B 9012 LOG',
                  'brand': 'Mitsubishi',
                  'model': 'Colt Diesel',
                  'current_odometer': 88500,
                },
              ],
            }),
            200,
          );
        }
        if (path.endsWith('/estimates')) {
          return http.Response(
            jsonEncode({
              'success': true,
              'data': [
                {
                  'id': 30,
                  'estimate_number': 'EST-JKT-0030',
                  'current_version_id': 31,
                  'status': 'sent',
                  'versions': [
                    {
                      'id': 31,
                      'version_code': 'V1',
                      'status': 'sent',
                      'grand_total': '777000.00',
                    },
                  ],
                },
              ],
            }),
            200,
          );
        }
        if (path.endsWith('/estimate-versions/31/decide')) {
          final payload = jsonDecode(request.body) as Map<String, dynamic>;
          approvedDecisionSent = payload['decision'] == 'approved';
          return http.Response(jsonEncode({'success': true, 'data': {'decision': 'approved'}}), 200);
        }
        return http.Response(jsonEncode({'success': true, 'data': []}), 200);
      });

      final store = InMemoryKeyValueStore();
      await store.writeString(AuthController.tokenKey, 'tok-fleet');
      await store.writeString(
        AuthController.userKey,
        jsonEncode({
          'id': 9,
          'name': 'Hendra PIC Armada',
          'email': 'fleet@majujaya.demo.test',
          'fleet_company_id': 1,
          'roles': [
            {'slug': 'fleet_manager'},
          ],
          'permissions': ['estimates.view', 'estimates.approve'],
          'branches': [],
        }),
      );

      final api = BmsApiClient(baseUrl: 'https://bengkel.test/api/v1', httpClient: mockHttp);
      final auth = AuthController(apiClient: api, store: store);
      final queue = MechanicOfflineQueue(apiClient: api, store: store);
      await auth.restoreSession();

      await tester.pumpWidget(BmsMobileApp(authController: auth, offlineQueue: queue));
      await tester.pumpAndSettle();

      expect(find.textContaining('Portal PIC Armada • Hendra PIC Armada'), findsOneWidget);
      expect(find.textContaining('B 9012 LOG'), findsOneWidget);

      // Pindah ke tab Estimasi & Tagihan lalu setujui estimasi Rp 777.000
      await tester.tap(find.text('Estimasi & Tagihan'));
      await tester.pumpAndSettle();

      expect(find.textContaining('Rp 777.000'), findsOneWidget);
      await tester.tap(find.byKey(const Key('approve_estimate_31')));
      await tester.pumpAndSettle();

      expect(approvedDecisionSent, isTrue);
    });
  });
}
