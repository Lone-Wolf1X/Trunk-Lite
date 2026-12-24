import 'package:flutter_secure_storage/flutter_secure_storage.dart';

class SecureStorage {
  SecureStorage._();

  static const _storage = FlutterSecureStorage();
  static const _keyToken = 'auth_token';
  static const _keyRefresh = 'refresh_token';
  static const _keyRole = 'auth_role';
  static const _keyUserId = 'auth_user_id';

  static Future<void> saveToken(String token) => _storage.write(key: _keyToken, value: token);
  static Future<String?> getToken() => _storage.read(key: _keyToken);
  static Future<void> deleteToken() => _storage.delete(key: _keyToken);

  static Future<void> saveRefreshToken(String token) => _storage.write(key: _keyRefresh, value: token);
  static Future<String?> getRefreshToken() => _storage.read(key: _keyRefresh);

  static Future<void> saveRole(String role) => _storage.write(key: _keyRole, value: role);
  static Future<String?> getRole() => _storage.read(key: _keyRole);

  static Future<void> saveUserId(int id) => _storage.write(key: _keyUserId, value: id.toString());
  static Future<int?> getUserId() async {
    final val = await _storage.read(key: _keyUserId);
    return val != null ? int.tryParse(val) : null;
  }

  static Future<void> clearAll() => _storage.deleteAll();
}
