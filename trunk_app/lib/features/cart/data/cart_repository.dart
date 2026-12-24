import '../../../core/constants/api_endpoints.dart';
import '../../../core/network/api_client.dart';
import 'cart_models.dart';

class CartRepository {
  final ApiClient _client;

  CartRepository({ApiClient? client}) : _client = client ?? ApiClient.instance;

  Future<Cart> getCart() async {
    final res = await _client.get(ApiEndpoints.cart);
    return Cart.fromJson(res.data as Map<String, dynamic>);
  }

  Future<Cart> addToCart(int productId, {int quantity = 1}) async {
    final res = await _client.post(
      ApiEndpoints.cartAdd,
      data: {'product_id': productId, 'quantity': quantity},
    );
    return Cart.fromJson(res.data as Map<String, dynamic>);
  }

  Future<Cart> updateCartItem(int cartId, int quantity) async {
    final res = await _client.put(
      ApiEndpoints.cartUpdate,
      data: {'cart_id': cartId, 'quantity': quantity},
    );
    return Cart.fromJson(res.data as Map<String, dynamic>);
  }

  Future<Cart> removeCartItem(int cartId) async {
    final res = await _client.delete(ApiEndpoints.cartRemove(cartId));
    return Cart.fromJson(res.data as Map<String, dynamic>);
  }

  Future<void> clearCart() async {
    await _client.delete(ApiEndpoints.cartClear);
  }
}
