import '../../../core/constants/api_endpoints.dart';
import '../../../core/network/api_client.dart';
import 'auth_models.dart';

class AuthRepository {
  final ApiClient _client;

  AuthRepository({ApiClient? client}) : _client = client ?? ApiClient.instance;

  Future<AuthResponse> login(String identifier, String password) async {
    final res = await _client.post(
      ApiEndpoints.authLogin,
      data: LoginRequest(identifier: identifier, password: password).toJson(),
    );
    return AuthResponse.fromJson(res.data as Map<String, dynamic>);
  }

  Future<AuthResponse> loginWithGoogle(String idToken) async {
    final res = await _client.post(
      ApiEndpoints.authGoogle,
      data: {'id_token': idToken},
    );
    return AuthResponse.fromJson(res.data as Map<String, dynamic>);
  }

  Future<AuthResponse> register({
    required String name,
    required String email,
    required String mobile,
    required String password,
  }) async {
    final res = await _client.post(
      ApiEndpoints.authRegister,
      data: RegisterRequest(
        name: name,
        email: email,
        mobile: mobile,
        password: password,
      ).toJson(),
    );
    return AuthResponse.fromJson(res.data as Map<String, dynamic>);
  }

  Future<Map<String, dynamic>> sendOtp(String email, String purpose) async {
    final res = await _client.post(
      ApiEndpoints.authOtpSend,
      data: OtpRequest(email: email, purpose: purpose).toJson(),
    );
    return (res.data as Map<String, dynamic>?) ?? {};
  }

  Future<({bool verified, String? verificationToken})> verifyOtp(String email, String otp, String purpose) async {
    final res = await _client.post(
      ApiEndpoints.authOtpVerify,
      data: OtpVerifyRequest(email: email, otp: otp, purpose: purpose).toJson(),
    );
    final data = res.data as Map<String, dynamic>;
    return (
      verified: data['verified'] == true,
      verificationToken: data['verification_token'] as String?,
    );
  }

  Future<AuthResponse> setPassword({
    required String email,
    required String otp,
    String? verificationToken,
    required String password,
    String purpose = 'password_reset',
  }) async {
    final res = await _client.post(
      ApiEndpoints.authSetPassword,
      data: SetPasswordRequest(
        email: email,
        otp: otp,
        verificationToken: verificationToken,
        password: password,
        purpose: purpose,
      ).toJson(),
    );
    return AuthResponse.fromJson(res.data as Map<String, dynamic>);
  }

  Future<Customer> getMe() async {
    final res = await _client.get(ApiEndpoints.authMe);
    final data = res.data as Map<String, dynamic>;
    return Customer.fromJson((data['customer'] as Map<String, dynamic>?) ?? {});
  }

  Future<void> logout() async {
    await _client.post(ApiEndpoints.authLogout);
  }

  Future<String?> refreshToken(String refreshToken) async {
    final res = await _client.post(
      ApiEndpoints.authRefresh,
      data: {'refresh_token': refreshToken},
    );
    final data = res.data as Map<String, dynamic>;
    return data['token'] as String?;
  }
}
