import 'package:flutter/foundation.dart';
import '../../../../core/network/api_exception.dart';
import '../../data/profile_models.dart';
import '../../data/profile_repository.dart';

class ProfileProvider extends ChangeNotifier {
  final ProfileRepository _repo;

  CustomerProfile? _profile;
  List<Address> _addresses = [];
  bool _isLoading = false;
  String? _error;

  CustomerProfile? get profile => _profile;
  List<Address> get addresses => _addresses;
  bool get isLoading => _isLoading;
  String? get error => _error;

  ProfileProvider({ProfileRepository? repository})
      : _repo = repository ?? ProfileRepository();

  Future<void> loadProfile() async {
    _isLoading = true;
    _error = null;
    notifyListeners();

    try {
      _profile = await _repo.getProfile();
      _isLoading = false;
      notifyListeners();
    } on ApiException catch (e) {
      _error = e.message;
      _isLoading = false;
      notifyListeners();
    } catch (_) {
      _error = 'Failed to load profile.';
      _isLoading = false;
      notifyListeners();
    }
  }

  Future<String?> updateProfile(String fullName, String phone) async {
    _isLoading = true;
    notifyListeners();
    try {
      _profile = await _repo.updateProfile(fullName: fullName, phone: phone);
      _isLoading = false;
      notifyListeners();
      return null;
    } on ApiException catch (e) {
      _isLoading = false;
      notifyListeners();
      return e.message;
    } catch (_) {
      _isLoading = false;
      notifyListeners();
      return 'Failed to update profile.';
    }
  }

  Future<String?> changePassword(String oldPassword, String newPassword) async {
    _isLoading = true;
    notifyListeners();
    try {
      await _repo.changePassword(oldPassword: oldPassword, newPassword: newPassword);
      _isLoading = false;
      notifyListeners();
      return null;
    } on ApiException catch (e) {
      _isLoading = false;
      notifyListeners();
      return e.message;
    } catch (_) {
      _isLoading = false;
      notifyListeners();
      return 'Failed to change password.';
    }
  }

  Future<void> loadAddresses() async {
    _isLoading = true;
    _error = null;
    notifyListeners();
    try {
      _addresses = await _repo.getAddresses();
      _isLoading = false;
      notifyListeners();
    } on ApiException catch (e) {
      _error = e.message;
      _isLoading = false;
      notifyListeners();
    } catch (_) {
      _error = 'Failed to load addresses.';
      _isLoading = false;
      notifyListeners();
    }
  }

  Future<String?> saveAddress(Address address, {int? editId}) async {
    try {
      if (editId != null) {
        await _repo.updateAddress(editId, address);
      } else {
        await _repo.addAddress(address);
      }
      await loadAddresses();
      return null;
    } on ApiException catch (e) {
      return e.message;
    } catch (_) {
      return 'Failed to save address.';
    }
  }

  Future<String?> deleteAddress(int id) async {
    try {
      await _repo.deleteAddress(id);
      _addresses.removeWhere((a) => a.addressId == id);
      notifyListeners();
      return null;
    } on ApiException catch (e) {
      return e.message;
    } catch (_) {
      return 'Failed to delete address.';
    }
  }

  void resetLocal() {
    _profile = null;
    _addresses = [];
    _error = null;
    notifyListeners();
  }
}
