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

  Future<String?> toggle(int productId) async {
    try {
      if (isInWishlist(productId)) {
        await _repo.removeFromWishlist(productId);
        _items.removeWhere((p) => p.productId == productId);
        notifyListeners();
        return null;
      } else {
        await _repo.addToWishlist(productId);
        await loadWishlist();
        return null;
      }
    } on ApiException catch (e) {
      return e.message;
    } catch (_) {
      return 'Wishlist update failed.';
    }
  }

  void resetLocal() {
    _items = [];
    _error = null;
    notifyListeners();
  }
}
