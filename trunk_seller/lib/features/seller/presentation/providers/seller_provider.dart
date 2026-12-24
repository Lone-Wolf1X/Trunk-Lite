import 'dart:io';
import 'package:flutter/foundation.dart';
import '../../../../core/network/api_client.dart';
import '../../../../core/network/api_exception.dart';
import '../../../../core/storage/secure_storage.dart';
import '../../data/seller_models.dart';
import '../../data/seller_repository.dart';

enum SellerAuthStatus { initial, loading, authenticated, unauthenticated }

class SellerProvider extends ChangeNotifier {
  final SellerRepository _repo;

  SellerAuthStatus _authStatus = SellerAuthStatus.initial;
  SellerUser? _sellerUser;
  SellerDashboard? _dashboard;
  List<SellerProduct> _products = [];
  List<InventoryItem> _inventory = [];
  List<SellerOrder> _orders = [];
  List<SellerEarning> _earnings = [];
  SellerEarningSummary? _earningsSummary;
  List<SellerSettlement> _settlements = [];
  List<SellerReview> _reviews = [];
  SellerProfile? _profile;
  List<SellerNotification> _notifications = [];
  int _unreadCount = 0;
  bool _isLoading = false;
  String? _error;

  SellerAuthStatus get authStatus => _authStatus;
  SellerUser? get sellerUser => _sellerUser;
  SellerDashboard? get dashboard => _dashboard;
  List<SellerProduct> get products => _products;
  List<InventoryItem> get inventory => _inventory;
  List<SellerOrder> get orders => _orders;
  List<SellerEarning> get earnings => _earnings;
  SellerEarningSummary? get earningsSummary => _earningsSummary;
  List<SellerSettlement> get settlements => _settlements;
  List<SellerReview> get reviews => _reviews;
  SellerProfile? get profile => _profile;
  List<SellerNotification> get notifications => _notifications;
  int get unreadCount => _unreadCount;
  bool get isLoading => _isLoading;
  String? get error => _error;
  bool get isAuthenticated => _authStatus == SellerAuthStatus.authenticated;

  SellerProvider({SellerRepository? repository})
      : _repo = repository ?? SellerRepository() {
    ApiClient.instance.onUnauthorized = () {
      _authStatus = SellerAuthStatus.unauthenticated;
      _sellerUser = null;
      notifyListeners();
    };
  }

  Future<void> checkAuth() async {
    final token = await SecureStorage.getToken();
    final role = await SecureStorage.getRole();
    if (token != null && token.isNotEmpty && role == 'seller') {
      try {
        _sellerUser = await _repo.getMe();
        _authStatus = SellerAuthStatus.authenticated;
      } catch (_) {
        await SecureStorage.clearAll();
        _authStatus = SellerAuthStatus.unauthenticated;
      }
    } else {
      _authStatus = SellerAuthStatus.unauthenticated;
    }
    notifyListeners();
  }

  Future<bool> login(String email, String password) async {
    _isLoading = true;
    _error = null;
    notifyListeners();
    try {
      final res = await _repo.login(email, password);
      _sellerUser = res.seller;
      _authStatus = SellerAuthStatus.authenticated;
      _isLoading = false;
      notifyListeners();
      return true;
    } on ApiException catch (e) {
      _error = e.message;
      _isLoading = false;
      notifyListeners();
      return false;
    } catch (_) {
      _error = 'Login failed.';
      _isLoading = false;
      notifyListeners();
      return false;
    }
  }

  Future<void> logout() async {
    await _repo.logout();
    _authStatus = SellerAuthStatus.unauthenticated;
    _sellerUser = null;
    _dashboard = null;
    _products = [];
    _inventory = [];
    _orders = [];
    _settlements = [];
    notifyListeners();
  }

  Future<void> loadDashboard() async {
    _isLoading = true;
    _error = null;
    notifyListeners();
    try {
      _dashboard = await _repo.getDashboard();
    } on ApiException catch (e) {
      _error = e.message;
    } catch (_) {
      _error = 'Failed to load dashboard.';
    } finally {
      _isLoading = false;
      notifyListeners();
    }
  }

  Future<void> loadProducts({String approvalStatus = 'all', String? q}) async {
    _isLoading = true;
    _error = null;
    notifyListeners();
    try {
      final res = await _repo.getProducts(approvalStatus: approvalStatus, q: q);
      _products = res.products;
    } on ApiException catch (e) {
      _error = e.message;
    } finally {
      _isLoading = false;
      notifyListeners();
    }
  }

  Future<String?> createProduct(ProductCreateRequest req, {List<File>? images}) async {
    _isLoading = true;
    notifyListeners();
    try {
      await _repo.createProduct(req, images: images);
      await loadProducts();
      return null;
    } on ApiException catch (e) {
      _isLoading = false;
      notifyListeners();
      return e.message;
    } catch (_) {
      _isLoading = false;
      notifyListeners();
      return 'Failed to create product.';
    }
  }

  Future<String?> updateProduct(int id, ProductCreateRequest req) async {
    _isLoading = true;
    notifyListeners();
    try {
      await _repo.updateProduct(id, req);
      await loadProducts();
      return null;
    } on ApiException catch (e) {
      _isLoading = false;
      notifyListeners();
      return e.message;
    } catch (_) {
      _isLoading = false;
      notifyListeners();
      return 'Failed to update product.';
    }
  }

  Future<String?> deleteProduct(int id) async {
    try {
      await _repo.deleteProduct(id);
      _products.removeWhere((p) => p.productId == id);
      notifyListeners();
      return null;
    } on ApiException catch (e) {
      return e.message;
    }
  }

  Future<void> loadInventory({bool lowStock = false}) async {
    _isLoading = true;
    _error = null;
    notifyListeners();
    try {
      _inventory = await _repo.getInventory(lowStock: lowStock);
    } on ApiException catch (e) {
      _error = e.message;
    } finally {
      _isLoading = false;
      notifyListeners();
    }
  }

  Future<String?> restock(int productId, int quantity, String reason) async {
    try {
      await _repo.restock(productId, quantity, reason);
      await loadInventory();
      return null;
    } on ApiException catch (e) {
      return e.message;
    }
  }

  Future<void> loadOrders({String? status}) async {
    _isLoading = true;
    _error = null;
    notifyListeners();
    try {
      _orders = await _repo.getOrders(status: status);
    } on ApiException catch (e) {
      _error = e.message;
    } finally {
      _isLoading = false;
      notifyListeners();
    }
  }

  Future<String?> updateOrderStatus(
    int orderId,
    String status, {
    String? courier,
    String? trackingId,
  }) async {
    try {
      await _repo.updateOrderStatus(orderId, status: status, courier: courier, trackingId: trackingId);
      await loadOrders();
      return null;
    } on ApiException catch (e) {
      return e.message;
    }
  }

  Future<void> loadEarnings({int? settled}) async {
    _isLoading = true;
    _error = null;
    notifyListeners();
    try {
      final (list, summary) = await _repo.getEarnings(settled: settled);
      _earnings = list;
      _earningsSummary = summary;
    } on ApiException catch (e) {
      _error = e.message;
    } finally {
      _isLoading = false;
      notifyListeners();
    }
  }

  Future<void> loadSettlements({String? status}) async {
    _isLoading = true;
    _error = null;
    notifyListeners();
    try {
      _settlements = await _repo.getSettlements(status: status);
    } on ApiException catch (e) {
      _error = e.message;
    } finally {
      _isLoading = false;
      notifyListeners();
    }
  }

  Future<SellerSettlement> getSettlement(int id) => _repo.getSettlement(id);

  Future<String?> confirmSettlement(int id) async {
    try {
      await _repo.confirmSettlement(id);
      await loadSettlements();
      return null;
    } on ApiException catch (e) {
      return e.message;
    }
  }

  Future<String?> disputeSettlement(int id, String reason) async {
    try {
      await _repo.disputeSettlement(id, reason);
      await loadSettlements();
      return null;
    } on ApiException catch (e) {
      return e.message;
    }
  }

  Future<void> loadReviews({String? status}) async {
    _isLoading = true;
    _error = null;
    notifyListeners();
    try {
      _reviews = await _repo.getReviews(status: status);
    } on ApiException catch (e) {
      _error = e.message;
    } finally {
      _isLoading = false;
      notifyListeners();
    }
  }

  Future<String?> flagReview(int id, String reason) async {
    try {
      await _repo.flagReview(id, reason);
      await loadReviews();
      return null;
    } on ApiException catch (e) {
      return e.message;
    }
  }

  Future<void> loadProfile() async {
    _isLoading = true;
    _error = null;
    notifyListeners();
    try {
      _profile = await _repo.getProfile();
    } on ApiException catch (e) {
      _error = e.message;
    } finally {
      _isLoading = false;
      notifyListeners();
    }
  }

  Future<String?> updateProfile(Map<String, dynamic> payload) async {
    _isLoading = true;
    notifyListeners();
    try {
      _profile = await _repo.updateProfile(payload);
      _isLoading = false;
      notifyListeners();
      return null;
    } on ApiException catch (e) {
      _isLoading = false;
      notifyListeners();
      return e.message;
    }
  }

  Future<void> loadNotifications({bool unreadOnly = false}) async {
    _isLoading = true;
    _error = null;
    notifyListeners();
    try {
      final (list, unread) = await _repo.getNotifications(unreadOnly: unreadOnly);
      _notifications = list;
      _unreadCount = unread;
    } on ApiException catch (e) {
      _error = e.message;
    } finally {
      _isLoading = false;
      notifyListeners();
    }
  }

  Future<void> markNotificationRead(int id) async {
    await _repo.markNotificationRead(id);
    await loadNotifications();
  }
}
