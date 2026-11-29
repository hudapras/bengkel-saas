import 'dart:convert';
import 'package:flutter/foundation.dart';
import '../api/bms_api_client.dart';
import '../local_storage/key_value_store.dart';
import '../models/bms_models.dart';

class AuthController extends ChangeNotifier {
  static const String tokenKey = 'bms.auth.token';
  static const String userKey = 'bms.auth.user';
  static const String branchKey = 'bms.auth.branch_id';

  final BmsApiClient apiClient;
  final KeyValueStore store;

  BmsUser? _user;
  bool _isBootstrapping = true;
  bool _isSubmitting = false;
  String? _errorMessage;

  AuthController({
    required this.apiClient,
    required this.store,
  });

  BmsUser? get user => _user;
  bool get isAuthenticated => _user != null && apiClient.bearerToken != null;
  bool get isBootstrapping => _isBootstrapping;
  bool get isSubmitting => _isSubmitting;
  String? get errorMessage => _errorMessage;

  Future<void> restoreSession() async {
    _isBootstrapping = true;
    notifyListeners();

    final savedToken = await store.readString(tokenKey);
    final savedUserRaw = await store.readString(userKey);
    final savedBranchRaw = await store.readString(branchKey);

    if (savedToken != null && savedToken.isNotEmpty) {
      apiClient.bearerToken = savedToken;
      if (savedBranchRaw != null) {
        apiClient.activeBranchId = int.tryParse(savedBranchRaw);
      }

      if (savedUserRaw != null) {
        try {
          _user = BmsUser.fromAuthEnvelope(jsonDecode(savedUserRaw) as Map<String, dynamic>);
        } catch (_) {}
      }

      try {
        final meResp = await apiClient.get('/auth/me');
        final rawData = meResp['data'];
        if (rawData is Map<String, dynamic>) {
          _user = BmsUser.fromAuthEnvelope(rawData);
          final branchId = (rawData['active_branch_id'] as num?)?.toInt() ?? _user?.defaultBranchId;
          if (branchId != null) {
            apiClient.activeBranchId = branchId;
            await store.writeString(branchKey, branchId.toString());
          }
          await store.writeString(userKey, jsonEncode(_user!.toJson()));
        }
      } on BmsApiException catch (e) {
        if (!e.isNetworkError && e.statusCode == 401) {
          await _clearLocalSession();
        }
      }
    }

    _isBootstrapping = false;
    notifyListeners();
  }

  Future<bool> login({
    required String email,
    required String password,
    String deviceName = 'bms-flutter-mobile',
  }) async {
    _isSubmitting = true;
    _errorMessage = null;
    notifyListeners();

    try {
      final resp = await apiClient.post(
        '/auth/login',
        body: {
          'email': email.trim(),
          'password': password,
          'device_name': deviceName,
        },
      );

      final data = (resp['data'] as Map<String, dynamic>?) ?? const {};
      final token = data['token']?.toString() ?? '';
      final parsedUser = BmsUser.fromAuthEnvelope(data);
      final branchId = parsedUser.defaultBranchId ??
          (parsedUser.branches.isNotEmpty ? parsedUser.branches.first.id : null);

      apiClient.bearerToken = token;
      apiClient.activeBranchId = branchId;
      _user = parsedUser;

      await store.writeString(tokenKey, token);
      await store.writeString(userKey, jsonEncode(parsedUser.toJson()));
      if (branchId != null) {
        await store.writeString(branchKey, branchId.toString());
      }

      return true;
    } on BmsApiException catch (e) {
      _errorMessage = e.message;
      return false;
    } finally {
      _isSubmitting = false;
      notifyListeners();
    }
  }

  Future<void> switchBranch(int branchId) async {
    apiClient.activeBranchId = branchId;
    await store.writeString(branchKey, branchId.toString());
    notifyListeners();
  }

  Future<void> logout() async {
    try {
      await apiClient.post('/auth/logout');
    } catch (_) {}
    await _clearLocalSession();
    notifyListeners();
  }

  Future<void> _clearLocalSession() async {
    apiClient.bearerToken = null;
    apiClient.activeBranchId = null;
    _user = null;
    await store.remove(tokenKey);
    await store.remove(userKey);
    await store.remove(branchKey);
  }
}
