import '../../../core/constants/api_endpoints.dart';
import '../../../core/network/api_client.dart';
import 'profile_models.dart';

class ProfileRepository {
  final ApiClient _client;

  ProfileRepository({ApiClient? client}) : _client = client ?? ApiClient.instance;

  Future<CustomerProfile> getProfile() async {
    final res = await _client.get(ApiEndpoints.customerProfile);
    final data = res.data as Map<String, dynamic>;
    return CustomerProfile.fromJson((data['customer'] as Map<String, dynamic>?) ?? data);
  }

  Future<CustomerProfile> updateProfile({required String fullName, required String phone}) async {
    final res = await _client.put(
      ApiEndpoints.customerUpdateProfile,
      data: {'full_name': fullName.trim(), 'phone': phone.trim()},
    );
    final data = res.data as Map<String, dynamic>;
    return CustomerProfile.fromJson((data['customer'] as Map<String, dynamic>?) ?? data);
  }

  Future<void> changePassword({required String oldPassword, required String newPassword}) async {
    await _client.post(
      ApiEndpoints.customerChangePassword,
      data: {'old_password': oldPassword, 'new_password': newPassword},
    );
  }

  Future<List<Address>> getAddresses() async {
    final res = await _client.get(ApiEndpoints.customerAddresses);
    final data = res.data as Map<String, dynamic>;
    final list = (data['addresses'] as List<dynamic>?) ?? const [];
    return list.whereType<Map<String, dynamic>>().map(Address.fromJson).toList();
  }

  Future<Address> addAddress(Address address) async {
    final res = await _client.post(
      ApiEndpoints.customerAddresses,
      data: address.toRequestJson(),
    );
    final data = res.data as Map<String, dynamic>;
    return Address.fromJson((data['address'] as Map<String, dynamic>?) ?? data);
  }

  Future<Address> updateAddress(int id, Address address) async {
    final res = await _client.put(
      ApiEndpoints.customerAddress(id),
      data: address.toRequestJson(),
    );
    final data = res.data as Map<String, dynamic>;
    return Address.fromJson((data['address'] as Map<String, dynamic>?) ?? data);
  }

  Future<void> deleteAddress(int id) async {
    await _client.delete(ApiEndpoints.customerAddress(id));
  }
}
