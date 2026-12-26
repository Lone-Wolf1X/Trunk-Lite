class Customer {
  final int id;
  final String fullName;
  final String email;
  final String phone;
  final String? createdAt;

  const Customer({
    required this.id,
    required this.fullName,
    required this.email,
    required this.phone,
    this.createdAt,
  });

  factory Customer.fromJson(Map<String, dynamic> json) {
    final rawId = json['id'] ?? json['customer_id'];
    final parsedId = rawId is num ? rawId.toInt() : int.tryParse(rawId?.toString() ?? '') ?? 0;
    return Customer(
      id: parsedId,
      fullName: (json['full_name'] ?? json['name'] ?? '').toString(),
      email: (json['email'] ?? '').toString(),
      phone: (json['phone'] ?? json['mobile'] ?? '').toString(),
      createdAt: json['created_at']?.toString(),
    );
  }
}

class AuthResponse {
  final String token;
  final String? refreshToken;
  final Customer customer;

  const AuthResponse({
    required this.token,
    this.refreshToken,
    required this.customer,
  });

  factory AuthResponse.fromJson(Map<String, dynamic> json) {
    final data = (json['data'] as Map<String, dynamic>?) ?? json;
    return AuthResponse(
      token: (data['token'] ?? '').toString(),
      refreshToken: data['refresh_token']?.toString(),
      customer: Customer.fromJson((data['customer'] as Map<String, dynamic>?) ?? {}),
    );
  }
}

class LoginRequest {
  final String identifier;
  final String password;

  const LoginRequest({required this.identifier, required this.password});

  Map<String, dynamic> toJson() => {
        'identifier': identifier.trim(),
        'password': password,
      };
}

class RegisterRequest {
  final String name;
  final String email;
  final String mobile;
  final String password;

  const RegisterRequest({
    required this.name,
    required this.email,
    required this.mobile,
    required this.password,
  });

  Map<String, dynamic> toJson() => {
        'name': name.trim(),
        'email': email.trim().toLowerCase(),
        'mobile': mobile.trim(),
        'password': password,
      };
}

class OtpRequest {
  final String email;
  final String purpose;

  const OtpRequest({required this.email, required this.purpose});

  Map<String, dynamic> toJson() => {
        'email': email.trim().toLowerCase(),
        'purpose': purpose,
      };
}

class OtpVerifyRequest {
  final String email;
  final String otp;
  final String purpose;

  const OtpVerifyRequest({
    required this.email,
    required this.otp,
    required this.purpose,
  });

  Map<String, dynamic> toJson() => {
        'email': email.trim().toLowerCase(),
        'otp': otp.trim(),
        'purpose': purpose,
      };
}

class SetPasswordRequest {
  final String email;
  final String otp;
  final String? verificationToken;
  final String password;
  final String purpose;

  const SetPasswordRequest({
    required this.email,
    required this.otp,
    this.verificationToken,
    required this.password,
    this.purpose = 'password_reset',
  });

  Map<String, dynamic> toJson() => {
        'email': email.trim().toLowerCase(),
        'otp': otp.trim(),
        if (verificationToken != null && verificationToken!.isNotEmpty)
          'verification_token': verificationToken,
        'password': password,
        'purpose': purpose,
      };
}
