import 'package:flutter/foundation.dart';
import '../../../../core/network/api_exception.dart';
import '../../data/order_models.dart';
import '../../data/order_repository.dart';

class OrdersProvider extends ChangeNotifier {
  final OrderRepository _repo;

  List<Order> _orders = [];
  int _total = 0;
  int _pages = 1;
  int _page = 1;
  bool _isLoading = false;
  bool _isLoadingMore = false;
  bool _isPlacingOrder = false;
  bool _isLoadingPaymentConfig = false;
  bool _isUploadingProof = false;
  PaymentConfigResponse? _paymentConfig;
  String? _error;

  List<Order> get orders => _orders;
  int get total => _total;
  int get pages => _pages;
  int get page => _page;
  bool get isLoading => _isLoading;
  bool get isLoadingMore => _isLoadingMore;
  bool get isPlacingOrder => _isPlacingOrder;
  bool get isLoadingPaymentConfig => _isLoadingPaymentConfig;
  bool get isUploadingProof => _isUploadingProof;
  PaymentConfigResponse? get paymentConfig => _paymentConfig;
  String? get error => _error;
  bool get hasMore => _page < _pages;

  OrdersProvider({OrderRepository? repository}) : _repo = repository ?? OrderRepository();

  Future<void> loadOrders() async {
    _isLoading = true;
    _error = null;
    notifyListeners();

    try {
      final res = await _repo.getOrders(page: 1, perPage: 10);
      _orders = res.orders;
      _total = res.total;
      _pages = res.pages;
      _page = res.page;
      _isLoading = false;
      notifyListeners();
    } on ApiException catch (e) {
      _error = e.message;
      _isLoading = false;
      notifyListeners();
    } catch (_) {
      _error = 'Failed to load orders.';
      _isLoading = false;
      notifyListeners();
    }
  }

  Future<void> loadMore() async {
    if (_isLoading || _isLoadingMore || !hasMore) return;
    _isLoadingMore = true;
    notifyListeners();
    try {
      final res = await _repo.getOrders(page: _page + 1, perPage: 10);
      _orders = [..._orders, ...res.orders];
      _total = res.total;
      _pages = res.pages;
      _page = res.page;
    } finally {
      _isLoadingMore = false;
      notifyListeners();
    }
  }

  Future<(Order?, String?)> placeOrder({
    required List<Map<String, dynamic>> items,
    required Map<String, dynamic> shipping,
    required String paymentMode,
    String? notes,
    bool saveAddress = false,
    String? voucherCode,
    int redeemPoints = 0,
  }) async {
    _isPlacingOrder = true;
    notifyListeners();
    try {
      final order = await _repo.createOrder(
        items: items,
        shipping: shipping,
        paymentMode: paymentMode,
        notes: notes,
        saveAddress: saveAddress,
        voucherCode: voucherCode,
        redeemPoints: redeemPoints,
      );
      _isPlacingOrder = false;
      notifyListeners();
      return (order, null);
    } on ApiException catch (e) {
      _isPlacingOrder = false;
      notifyListeners();
      return (null, e.message);
    } catch (_) {
      _isPlacingOrder = false;
      notifyListeners();
      return (null, 'Could not place order.');
    }
  }

  Future<PaymentConfigResponse?> loadPaymentMethods({bool force = false}) async {
    if (!force && _paymentConfig != null) {
      return _paymentConfig;
    }
    _isLoadingPaymentConfig = true;
    notifyListeners();
    try {
      _paymentConfig = await _repo.getPaymentMethods();
      return _paymentConfig;
    } catch (_) {
      return _paymentConfig;
    } finally {
      _isLoadingPaymentConfig = false;
      notifyListeners();
    }
  }

  Future<(Map<String, dynamic>?, String?)> uploadOrderProof({
    required int orderId,
    required int methodId,
    required String methodCode,
    required String methodLabel,
    required String txnRef,
    required String imagePath,
  }) async {
    _isUploadingProof = true;
    notifyListeners();
    try {
      final data = await _repo.uploadOrderProof(
        orderId: orderId,
        methodId: methodId,
        methodCode: methodCode,
        methodLabel: methodLabel,
        txnRef: txnRef,
        imagePath: imagePath,
      );
      _isUploadingProof = false;
      notifyListeners();
      return (data, null);
    } on ApiException catch (e) {
      _isUploadingProof = false;
      notifyListeners();
      return (null, e.message);
    } catch (_) {
      _isUploadingProof = false;
      notifyListeners();
      return (null, 'Could not upload payment proof. Please try again.');
    }
  }

  Future<Order> getDetail(int orderId) => _repo.getOrderDetail(orderId);

  Future<String?> cancelOrder(int orderId) async {
    try {
      await _repo.cancelOrder(orderId);
      await loadOrders();
      return null;
    } on ApiException catch (e) {
      return e.message;
    } catch (_) {
      return 'Could not cancel order.';
    }
  }

  void resetLocal() {
    _orders = [];
    _error = null;
    notifyListeners();
  }
}
