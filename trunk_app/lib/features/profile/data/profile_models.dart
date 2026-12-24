class CustomerProfile {
  final int id;
  final String fullName;
  final String email;
  final String phone;
  final String? createdAt;

  const CustomerProfile({
    required this.id,
    required this.fullName,
    required this.email,
    required this.phone,
    this.createdAt,
  });

  factory CustomerProfile.fromJson(Map<String, dynamic> json) {
    return CustomerProfile(
      id: (json['id'] as num?)?.toInt() ?? (json['customer_id'] as num?)?.toInt() ?? 0,
      fullName: (json['full_name'] ?? '') as String,
      email: (json['email'] ?? '') as String,
      phone: (json['phone'] ?? '') as String,
      createdAt: json['created_at'] as String?,
    );
  }
}

class Address {
  final int addressId;
  final String label;
  final String fullName;
  final String phone;
  final String province;
  final String district;
  final String city;
  final int wardNo;
  final String addressLine1;
  final bool isDefault;

  const Address({
    required this.addressId,
    required this.label,
    required this.fullName,
    required this.phone,
    required this.province,
    required this.district,
    required this.city,
    this.wardNo = 1,
    required this.addressLine1,
    this.isDefault = false,
  });

  factory Address.fromJson(Map<String, dynamic> json) {
    return Address(
      addressId: (json['address_id'] as num?)?.toInt() ?? 0,
      label: (json['label'] ?? 'Home') as String,
      fullName: (json['recipient_name'] ?? json['full_name'] ?? '') as String,
      phone: (json['phone'] ?? '') as String,
      province: (json['province'] ?? '') as String,
      district: (json['district'] ?? '') as String,
      city: (json['municipality'] ?? json['city'] ?? '') as String,
      wardNo: (json['ward_no'] as num?)?.toInt() ?? 1,
      addressLine1: (json['location_brief'] ?? json['address_line1'] ?? '') as String,
      isDefault: json['is_default'] == true || json['is_default'] == 1,
    );
  }

  Map<String, dynamic> toRequestJson() => {
        'label': label,
        'full_name': fullName,
        'phone': phone,
        'province': province,
        'district': district.isNotEmpty ? district : city,
        'city': city,
        'ward_no': wardNo,
        'address_line1': addressLine1,
        'is_default': isDefault,
      };
}
