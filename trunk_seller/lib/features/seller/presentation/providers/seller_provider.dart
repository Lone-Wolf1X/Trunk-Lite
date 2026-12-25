import 'dart:io';
import 'package:flutter/foundation.dart';
import '../../../../core/network/api_client.dart';
import '../../../../core/network/api_exception.dart';
import '../../../../core/notifications/push_service.dart';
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
  InventoryKpis _inventoryKpis = const InventoryKpis();
  List<InventoryAlert> _inventoryAlerts = [];
  List<SellerCategory> _categories = [];
  SellerTaxInfo? _taxInfo;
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
  InventoryKpis get inventoryKpis => _inventoryKpis;
  List<InventoryAlert> get inventoryAlerts => _inventoryAlerts;
  List<SellerCategory> get categories => _categories;
  SellerTaxInfo? get taxInfo => _taxInfo;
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
      await PushService.instance.registerTokenIfLoggedIn();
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

  Future<String?> submitProduct(int id) async {
    try {
      await _repo.submitProduct(id);
      await loadProducts();
      return null;
    } on ApiException catch (e) {
      return e.message;
    } catch (_) {
      return 'Failed to submit product.';
    }
  }

  Future<Map<String, dynamic>> getCsvTemplate() => _repo.getCsvTemplate();

  Future<CsvPreviewResult> previewCsv(File file) => _repo.previewCsv(file);

  Future<CsvImportResult> importCsv(File file, {String submitMode = 'pending'}) async {
    final res = await _repo.importCsv(file, submitMode: submitMode);
    if (res.imported > 0) {
      await loadProducts();
    }
    return res;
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

  Future<void> loadInventory({String filter = 'all', String? q}) async {
    _isLoading = true;
    _error = null;
    notifyListeners();
    try {
      final (items, kpis) = await _repo.getInventory(filter: filter, q: q);
      _inventory = items;
      _inventoryKpis = kpis;
    } on ApiException catch (e) {
      _error = e.message;
    } finally {
      _isLoading = false;
      notifyListeners();
    }
  }

  Future<String?> restock(
    int productId,
    int quantity,
    String reason, {
    String? batchNo,
    double? costPriceNpr,
    String? expiryDate,
    String currentFilter = 'all',
  }) async {
    try {
      await _repo.restock(
        productId,
        quantity,
        reason,
        batchNo: batchNo,
        costPriceNpr: costPriceNpr,
        expiryDate: expiryDate,
      );
      await loadInventory(filter: currentFilter);
      return null;
    } on ApiException catch (e) {
      return e.message;
    }
  }

  Future<String?> adjustStock(
    int productId,
    int quantity,
    String reason, {
    String currentFilter = 'all',
  }) async {
    try {
      await _repo.adjustStock(productId, quantity, reason);
      await loadInventory(filter: currentFilter);
      return null;
    } on ApiException catch (e) {
      return e.message;
    }
  }

  Future<(List<InventoryLog>, List<InventoryBatch>)> getInventoryHistory(int productId) {
    return _repo.getInventoryHistory(productId);
  }

  Future<void> loadInventoryAlerts({String status = 'open'}) async {
    _isLoading = true;
    _error = null;
    notifyListeners();
    try {
      _inventoryAlerts = await _repo.getInventoryAlerts(status: status);
    } on ApiException catch (e) {
      _error = e.message;
    } finally {
      _isLoading = false;
      notifyListeners();
    }
  }

  Future<String?> resolveInventoryAlert(int alertId, {String status = 'open'}) async {
    try {
      await _repo.resolveInventoryAlert(alertId);
      await loadInventoryAlerts(status: status);
      return null;
    } on ApiException catch (e) {
      return e.message;
    }
  }

  Future<void> loadCategories({bool force = false}) async {
    if (!force && _categories.isNotEmpty && _taxInfo != null) return;
    try {
      final (cats, tax) = await _repo.getAssignedCategories();
      _categories = cats;
      _taxInfo = tax;
      notifyListeners();
    } catch (_) {}
  }

  Future<SellerProduct?> getProductDetail(int id) async {
    try {
      return await _repo.getProduct(id);
    } catch (_) {
      return null;
    }
  }

  Future<String?> updateProductTiers(int productId, List<SellerPricingTier> tiers) async {
    try {
      await _repo.updateProductTiers(productId, tiers);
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
    String? trackingUrl,
    String? deliveryEstimate,
  }) async {
    try {
      await _repo.updateOrderStatus(
        orderId,
        status: status,
        courier: courier,
        trackingId: trackingId,
        trackingUrl: trackingUrl,
        deliveryEstimate: deliveryEstimate,
      );
      await loadOrders();
      return null;
    } on ApiException catch (e) {
      return e.message;
    }
  }

  Future<String?> addTrackingEvent(
    int orderId, {
    required String eventType,
    required String eventTitle,
    String? eventDescription,
    String? location,
  }) async {
    try {
      await _repo.addTrackingEvent(
        orderId,
        eventType: eventType,
        eventTitle: eventTitle,
        eventDescription: eventDescription,
        location: location,
      );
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
