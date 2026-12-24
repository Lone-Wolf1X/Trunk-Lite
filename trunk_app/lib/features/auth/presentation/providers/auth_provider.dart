import 'package:flutter/foundation.dart';
import '../../../../core/network/api_client.dart';
import '../../../../core/network/api_exception.dart';
import '../../../../core/storage/secure_storage.dart';
import '../../data/auth_models.dart';
import '../../data/auth_repository.dart';

enum AuthStatus { initial, loading, authenticated, unauthenticated, error }

class AuthProvider extends ChangeNotifier {
  final AuthRepository _repo;

  AuthStatus _status = AuthStatus.initial;
  Customer? _customer;
  String? _role;
  int? _userId;
  String? _error;
  bool _isLoading = false;

  AuthStatus get status => _status;
  Customer? get customer => _customer;
  String? get role => _role;
  int? get userId => _userId;
  String? get error => _error;
  bool get isLoading => _isLoading;
  bool get isAuthenticated => _status == AuthStatus.authenticated;

  AuthProvider({AuthRepository? repository}) : _repo = repository ?? AuthRepository() {
    ApiClient.instance.onUnauthorized = () {
      _status = AuthStatus.unauthenticated;
      _customer = null;
      _role = null;
      _userId = null;
      notifyListeners();
    };
  }

  Future<void> checkAuth() async {
    final token = await SecureStorage.getToken();
    final role = await SecureStorage.getRole();
    final uid = await SecureStorage.getUserId();

    if (token != null && token.isNotEmpty) {
      _role = role ?? 'customer';
      _userId = uid;
      if (_role == 'customer') {
        try {
          _customer = await _repo.getMe();
          _userId = _customer?.id ?? uid;
          _status = AuthStatus.authenticated;
        } catch (_) {
          await SecureStorage.clearAll();
          _status = AuthStatus.unauthenticated;
          _role = null;
          _userId = null;
        }
      } else {
        _status = AuthStatus.authenticated;
      }
    } else {
      _status = AuthStatus.unauthenticated;
      _role = null;
      _userId = null;
    }
    notifyListeners();
  }

  Future<bool> login(String identifier, String password) async {
    _isLoading = true;
    _error = null;
    notifyListeners();

    try {
      final res = await _repo.login(identifier, password);
      await setSession(
        token: res.token,
        refreshToken: res.refreshToken,
        role: 'customer',
        userId: res.customer.id,
        customer: res.customer,
      );
      return true;
    } on ApiException catch (e) {
      _error = e.message;
      _isLoading = false;
      notifyListeners();
      return false;
    } catch (_) {
      _error = 'Login failed. Please try again.';
      _isLoading = false;
      notifyListeners();
      return false;
    }
  }

  Future<bool> register({
    required String name,
    required String email,
    required String mobile,
    required String password,
  }) async {
    _isLoading = true;
    _error = null;
    notifyListeners();

    try {
      final res = await _repo.register(
        name: name,
        email: email,
        mobile: mobile,
        password: password,
      );
      await setSession(
        token: res.token,
        refreshToken: res.refreshToken,
        role: 'customer',
        userId: res.customer.id,
        customer: res.customer,
      );
      return true;
    } on ApiException catch (e) {
      _error = e.message;
      _isLoading = false;
      notifyListeners();
      return false;
    } catch (_) {
      _error = 'Registration failed. Please try again.';
      _isLoading = false;
      notifyListeners();
      return false;
    }
  }

  Future<bool> sendOtp(String email, String purpose) async {
    _isLoading = true;
    _error = null;
    notifyListeners();

    try {
      await _repo.sendOtp(email, purpose);
      _isLoading = false;
      notifyListeners();
      return true;
    } on ApiException catch (e) {
      _error = e.message;
      _isLoading = false;
      notifyListeners();
      return false;
    } catch (_) {
      _error = 'Failed to send OTP.';
      _isLoading = false;
      notifyListeners();
      return false;
    }
  }

  Future<bool> verifyOtp(String email, String otp, String purpose) async {
    _isLoading = true;
    _error = null;
    notifyListeners();

    try {
      final verified = await _repo.verifyOtp(email, otp, purpose);
      _isLoading = false;
      if (!verified) {
        _error = 'Invalid or expired OTP.';
      }
      notifyListeners();
      return verified;
    } on ApiException catch (e) {
      _error = e.message;
      _isLoading = false;
      notifyListeners();
      return false;
    } catch (_) {
      _error = 'OTP verification failed.';
      _isLoading = false;
      notifyListeners();
      return false;
    }
  }

  Future<bool> setPassword({
    required String email,
    required String otp,
    required String password,
    String purpose = 'password_reset',
  }) async {
    _isLoading = true;
    _error = null;
    notifyListeners();

    try {
      final res = await _repo.setPassword(
        email: email,
        otp: otp,
        password: password,
        purpose: purpose,
      );
      await setSession(
        token: res.token,
        refreshToken: res.refreshToken,
        role: 'customer',
        userId: res.customer.id,
        customer: res.customer,
      );
      return true;
    } on ApiException catch (e) {
      _error = e.message;
      _isLoading = false;
      notifyListeners();
      return false;
    } catch (_) {
      _error = 'Could not update password.';
      _isLoading = false;
      notifyListeners();
      return false;
    }
  }

  void updateCustomerLocal(Customer updated) {
    _customer = updated;
    notifyListeners();
  }

  Future<void> setSession({
    required String token,
    String? refreshToken,
    required String role,
    required int userId,
    Customer? customer,
  }) async {
    await SecureStorage.saveToken(token);
    if (refreshToken != null) {
      await SecureStorage.saveRefreshToken(refreshToken);
    }
    await SecureStorage.saveRole(role);
    await SecureStorage.saveUserId(userId);

    _customer = customer;
    _status = AuthStatus.authenticated;
    _role = role;
    _userId = userId;
    _isLoading = false;
    _error = null;
    notifyListeners();
  }

  Future<void> logout() async {
    try {
      await _repo.logout();
    } catch (_) {
      // Ignore network errors on logout
    }
    await SecureStorage.clearAll();
    _status = AuthStatus.unauthenticated;
    _customer = null;
    _role = null;
    _userId = null;
    _error = null;
    notifyListeners();
  }
}
