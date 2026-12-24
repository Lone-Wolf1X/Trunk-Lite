import '../../../core/constants/api_endpoints.dart';
import '../../../core/network/api_client.dart';
import 'order_models.dart';

class OrderRepository {
  final ApiClient _client;

  OrderRepository({ApiClient? client}) : _client = client ?? ApiClient.instance;

  Future<Order> createOrder({
    required List<Map<String, dynamic>> items,
    required Map<String, dynamic> shipping,
    required String paymentMode,
    String? notes,
    bool saveAddress = false,
  }) async {
    final res = await _client.post(
      ApiEndpoints.orderCreate,
      data: {
        'items': items,
        'shipping': shipping,
        'payment_mode': paymentMode,
        if (notes != null && notes.trim().isNotEmpty) 'notes': notes.trim(),
        'save_address': saveAddress,
      },
    );
    final data = res.data as Map<String, dynamic>;
    return Order.fromJson((data['order'] as Map<String, dynamic>?) ?? data);
  }

  Future<OrderListResponse> getOrders({int page = 1, int perPage = 10}) async {
    final res = await _client.get(
      ApiEndpoints.orders,
      query: {'page': page, 'per_page': perPage},
    );
    return OrderListResponse.fromJson(res.data as Map<String, dynamic>);
  }

  Future<Order> getOrderDetail(int orderId) async {
    final res = await _client.get(ApiEndpoints.orderDetail(orderId));
    final root = res.data as Map<String, dynamic>;
    final data = (root['data'] as Map<String, dynamic>?) ?? root;
    return Order.fromJson(
      (data['order'] as Map<String, dynamic>?) ?? const <String, dynamic>{},
      data['items'] as List<dynamic>?,
    );
  }

  Future<void> cancelOrder(int orderId) async {
    await _client.post(ApiEndpoints.orderCancel(orderId));
  }
}
