import 'dart:convert';
import 'package:http/http.dart' as http;

class BmsApiException implements Exception {
  final String message;
  final int? statusCode;
  final bool isNetworkError;

  const BmsApiException(
    this.message, {
    this.statusCode,
    this.isNetworkError = false,
  });

  @override
  String toString() => message;
}

class BmsApiClient {
  String baseUrl;
  String? bearerToken;
  int? activeBranchId;
  final http.Client _httpClient;

  BmsApiClient({
    this.baseUrl = const String.fromEnvironment(
      'BMS_API_BASE_URL',
      defaultValue: 'http://10.0.2.2:8000/api/v1',
    ),
    this.bearerToken,
    this.activeBranchId,
    http.Client? httpClient,
  }) : _httpClient = httpClient ?? http.Client();

  Map<String, String> _buildHeaders({String? idempotencyKey}) {
    final headers = <String, String>{
      'Accept': 'application/json',
      'Content-Type': 'application/json',
    };
    if (bearerToken != null && bearerToken!.isNotEmpty) {
      headers['Authorization'] = 'Bearer $bearerToken';
    }
    if (activeBranchId != null && activeBranchId! > 0) {
      headers['X-Branch-ID'] = activeBranchId.toString();
    }
    if (idempotencyKey != null && idempotencyKey.isNotEmpty) {
      headers['Idempotency-Key'] = idempotencyKey;
    }
    return headers;
  }

  Uri _resolveUri(String path, [Map<String, String>? query]) {
    final cleanBase = baseUrl.endsWith('/') ? baseUrl.substring(0, baseUrl.length - 1) : baseUrl;
    final cleanPath = path.startsWith('/') ? path : '/$path';
    return Uri.parse('$cleanBase$cleanPath').replace(queryParameters: query);
  }

  Future<Map<String, dynamic>> get(String path, {Map<String, String>? query}) async {
    try {
      final response = await _httpClient.get(
        _resolveUri(path, query),
        headers: _buildHeaders(),
      );
      return _decodeEnvelope(response);
    } on BmsApiException {
      rethrow;
    } catch (e) {
      throw BmsApiException(
        'Koneksi jaringan ke server bengkel terputus: $e',
        isNetworkError: true,
      );
    }
  }

  Future<Map<String, dynamic>> post(
    String path, {
    Map<String, dynamic>? body,
    String? idempotencyKey,
  }) async {
    try {
      final response = await _httpClient.post(
        _resolveUri(path),
        headers: _buildHeaders(idempotencyKey: idempotencyKey),
        body: jsonEncode(body ?? const <String, dynamic>{}),
      );
      return _decodeEnvelope(response);
    } on BmsApiException {
      rethrow;
    } catch (e) {
      throw BmsApiException(
        'Koneksi jaringan ke server bengkel terputus: $e',
        isNetworkError: true,
      );
    }
  }

  Map<String, dynamic> _decodeEnvelope(http.Response response) {
    Map<String, dynamic> decoded;
    try {
      decoded = jsonDecode(response.body) as Map<String, dynamic>;
    } catch (_) {
      throw BmsApiException(
        'Respons server tidak valid (${response.statusCode}).',
        statusCode: response.statusCode,
      );
    }

    if (response.statusCode >= 200 && response.statusCode < 300) {
      return decoded;
    }

    final message = decoded['message']?.toString() ?? 'Permintaan ditolak oleh server.';
    throw BmsApiException(message, statusCode: response.statusCode);
  }
}
