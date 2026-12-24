import 'package:flutter/foundation.dart';
import '../../../../core/network/api_exception.dart';
import '../../data/cart_models.dart';
import '../../data/cart_repository.dart';

class CartProvider extends ChangeNotifier {
  final CartRepository _repo;

  Cart? _cart;
  bool _isLoading = false;
  bool _isUpdating = false;
  String? _error;

  Cart? get cart => _cart;
  bool get isLoading => _isLoading;
  bool get isUpdating => _isUpdating;
  String? get error => _error;
  int get itemCount => _cart?.summary.itemCount ?? 0;
  double get total => _cart?.summary.total ?? 0.0;

  CartProvider({CartRepository? repository}) : _repo = repository ?? CartRepository();

  Future<void> loadCart() async {
    _isLoading = true;
    _error = null;
    notifyListeners();

    try {
      _cart = await _repo.getCart();
      _isLoading = false;
      notifyListeners();
    } on ApiException catch (e) {
      _error = e.message;
      _isLoading = false;
      notifyListeners();
    } catch (_) {
      _error = 'Failed to load cart.';
      _isLoading = false;
      notifyListeners();
    }
  }

  Future<String?> addToCart(int productId, {int quantity = 1}) async {
    _isUpdating = true;
    notifyListeners();
    try {
      _cart = await _repo.addToCart(productId, quantity: quantity);
      _isUpdating = false;
      notifyListeners();
      return null;
    } on ApiException catch (e) {
      _isUpdating = false;
      notifyListeners();
      return e.message;
    } catch (_) {
      _isUpdating = false;
      notifyListeners();
      return 'Could not add item to cart.';
    }
  }

  Future<String?> updateItem(int cartId, int quantity) async {
    _isUpdating = true;
    notifyListeners();
    try {
      _cart = await _repo.updateCartItem(cartId, quantity);
      _isUpdating = false;
      notifyListeners();
      return null;
    } on ApiException catch (e) {
      _isUpdating = false;
      notifyListeners();
      return e.message;
    } catch (_) {
      _isUpdating = false;
      notifyListeners();
      return 'Could not update cart.';
    }
  }

  Future<String?> removeItem(int cartId) async {
    _isUpdating = true;
    notifyListeners();
    try {
      _cart = await _repo.removeCartItem(cartId);
      _isUpdating = false;
      notifyListeners();
      return null;
    } on ApiException catch (e) {
      _isUpdating = false;
      notifyListeners();
      return e.message;
    } catch (_) {
      _isUpdating = false;
      notifyListeners();
      return 'Could not remove item.';
    }
  }

  Future<void> clearCart() async {
    _isUpdating = true;
    notifyListeners();
    try {
      await _repo.clearCart();
      _cart = const Cart();
    } finally {
      _isUpdating = false;
      notifyListeners();
    }
  }

  void resetLocal() {
    _cart = null;
    _error = null;
    notifyListeners();
  }
}
