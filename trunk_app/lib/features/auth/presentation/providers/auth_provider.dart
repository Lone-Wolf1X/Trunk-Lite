import 'package:flutter/foundation.dart';
import 'package:google_sign_in/google_sign_in.dart';
import '../../../../core/network/api_client.dart';
import '../../../../core/network/api_exception.dart';
import '../../../../core/notifications/push_service.dart';
import '../../../../core/storage/local_storage.dart';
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
  String? _lastOtpVerificationToken;
  int _otpExpiresIn = 600;
  int _otpResendIn = 60;
  bool _isLoading = false;
  bool _onboardingSeen = true;

  AuthStatus get status => _status;
  Customer? get customer => _customer;
  String? get role => _role;
  int? get userId => _userId;
  String? get error => _error;
  String? get lastOtpVerificationToken => _lastOtpVerificationToken;
  int get otpExpiresIn => _otpExpiresIn;
  int get otpResendIn => _otpResendIn;
  bool get isLoading => _isLoading;
  bool get onboardingSeen => _onboardingSeen;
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

  Future<void> markOnboardingSeen() async {
    _onboardingSeen = true;
    notifyListeners();
    try {
      await LocalStorage.saveBool('onboarding_seen', true);
    } catch (_) {}
  }

  Future<void> checkAuth() async {
    try {
      final seen = await LocalStorage.getBool('onboarding_seen');
      _onboardingSeen = seen ?? false;
    } catch (_) {
      _onboardingSeen = true;
    }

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
      if (res.token.isEmpty) {
        _error = 'Login failed: empty session token.';
        _isLoading = false;
        notifyListeners();
        return false;
      }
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

  Future<bool> loginWithGoogle() async {
    _isLoading = true;
    _error = null;
    notifyListeners();

    try {
      final googleSignIn = GoogleSignIn(
        serverClientId: '610499213867-c8rpfamkdiqgvtklmlk1meubuvrvtee3.apps.googleusercontent.com',
        scopes: const ['email', 'profile'],
      );
      final account = await googleSignIn.signIn();
      if (account == null) {
        _isLoading = false;
        notifyListeners();
        return false;
      }
      final auth = await account.authentication;
      final idToken = auth.idToken;
      if (idToken == null || idToken.isEmpty) {
        _error = 'Could not obtain Google ID token. Verify SHA-1 is added in Firebase Console.';
        _isLoading = false;
        notifyListeners();
        return false;
      }

      final res = await _repo.loginWithGoogle(idToken);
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
    } catch (e) {
      _error = 'Google sign-in failed. Check SHA-1 in Firebase Console or try email login.';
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
      final data = await _repo.sendOtp(email, purpose);
      _otpExpiresIn = (data['expires_in'] as num?)?.toInt() ?? 600;
      _otpResendIn = (data['resend_in'] as num?)?.toInt() ?? 60;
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
    _lastOtpVerificationToken = null;
    notifyListeners();

    try {
      final result = await _repo.verifyOtp(email, otp, purpose);
      _lastOtpVerificationToken = result.verificationToken;
      _isLoading = false;
      if (!result.verified) {
        _error = 'Invalid or expired OTP.';
      }
      notifyListeners();
      return result.verified;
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
    String? verificationToken,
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
        verificationToken: verificationToken,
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
    PushService.instance.registerTokenIfLoggedIn().catchError((_) {});
  }

  Future<void> logout() async {
    try {
      await _repo.logout().timeout(const Duration(seconds: 3));
    } catch (_) {
      // Ignore network/timeout errors on logout
    }
    try {
      await GoogleSignIn().signOut();
    } catch (_) {}
    await SecureStorage.clearAll();
    _status = AuthStatus.unauthenticated;
    _customer = null;
    _role = null;
    _userId = null;
    _error = null;
    notifyListeners();
  }
}
