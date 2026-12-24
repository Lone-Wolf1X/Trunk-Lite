import '../../../core/constants/api_endpoints.dart';
import '../../../core/network/api_client.dart';
import '../../products/data/product_models.dart';

class WishlistRepository {
  final ApiClient _client;

  WishlistRepository({ApiClient? client}) : _client = client ?? ApiClient.instance;

  Future<List<Product>> getWishlist() async {
    final res = await _client.get(ApiEndpoints.wishlist);
    final data = res.data as Map<String, dynamic>;
    final list = (data['items'] as List<dynamic>?) ?? const [];
    return list.whereType<Map<String, dynamic>>().map(Product.fromJson).toList();
  }

  Future<void> addToWishlist(int productId) async {
    await _client.post(ApiEndpoints.wishlistAdd, data: {'product_id': productId});
  }

  Future<void> removeFromWishlist(int productId) async {
    await _client.delete(ApiEndpoints.wishlistRemove(productId));
  }
}
