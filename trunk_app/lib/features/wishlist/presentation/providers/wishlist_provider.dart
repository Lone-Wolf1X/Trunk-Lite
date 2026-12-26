import 'package:flutter/foundation.dart';
import '../../../../core/network/api_exception.dart';
import '../../../products/data/product_models.dart';
import '../../data/wishlist_repository.dart';

class WishlistProvider extends ChangeNotifier {
  final WishlistRepository _repo;

  List<Product> _items = [];
  bool _isLoading = false;
  String? _error;

  List<Product> get items => _items;
  bool get isLoading => _isLoading;
  String? get error => _error;

  WishlistProvider({WishlistRepository? repository})
      : _repo = repository ?? WishlistRepository();

  bool isInWishlist(int productId) => _items.any((p) => p.productId == productId);

  Future<void> loadWishlist() async {
    _isLoading = true;
    _error = null;
    notifyListeners();

    try {
      _items = await _repo.getWishlist();
      _isLoading = false;
      notifyListeners();
    } on ApiException catch (e) {
      _error = e.message;
      _isLoading = false;
      notifyListeners();
    } catch (_) {
      _error = 'Failed to load wishlist.';
      _isLoading = false;
      notifyListeners();
    }
  }

  Future<String?> toggle(int productId, {Product? optimisticProduct}) async {
    final wasIn = isInWishlist(productId);
    final backup = List<Product>.from(_items);

    // Optimistic UI update
    if (wasIn) {
      _items.removeWhere((p) => p.productId == productId);
    } else if (optimisticProduct != null) {
      _items.insert(0, optimisticProduct);
    }
    notifyListeners();

    try {
      if (wasIn) {
        await _repo.removeFromWishlist(productId);
      } else {
        await _repo.addToWishlist(productId);
        await loadWishlist();
      }
      return null;
    } on ApiException catch (e) {
      _items = backup;
      notifyListeners();
      return e.message;
    } catch (_) {
      _items = backup;
      notifyListeners();
      return 'Wishlist update failed.';
    }
  }

  void resetLocal() {
    _items = [];
    _error = null;
    notifyListeners();
  }
}
