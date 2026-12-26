import 'package:dio/dio.dart';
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
    String? voucherCode,
    int redeemPoints = 0,
  }) async {
    final res = await _client.post(
      ApiEndpoints.orderCreate,
      data: {
        'items': items,
        'shipping': shipping,
        'payment_mode': paymentMode,
        if (notes != null && notes.trim().isNotEmpty) 'notes': notes.trim(),
        'save_address': saveAddress,
        if (voucherCode != null && voucherCode.trim().isNotEmpty) 'voucher_code': voucherCode.trim(),
        if (redeemPoints > 0) 'redeem_points': redeemPoints,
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

  Future<PaymentConfigResponse> getPaymentMethods() async {
    final res = await _client.get(ApiEndpoints.paymentMethods);
    return PaymentConfigResponse.fromJson(res.data as Map<String, dynamic>);
  }

  Future<Order> getOrderDetail(int orderId) async {
    final res = await _client.get(ApiEndpoints.orderDetail(orderId));
    final root = res.data as Map<String, dynamic>;
    final data = (root['data'] as Map<String, dynamic>?) ?? root;
    final orderMap = Map<String, dynamic>.from(
      (data['order'] as Map<String, dynamic>?) ?? const <String, dynamic>{},
    );
    if (orderMap['tracking_events'] == null && data['tracking_events'] != null) {
      orderMap['tracking_events'] = data['tracking_events'];
    }
    if (orderMap['status_history'] == null && data['status_history'] != null) {
      orderMap['status_history'] = data['status_history'];
    }
    if (orderMap['payments'] == null && data['payments'] != null) {
      orderMap['payments'] = data['payments'];
    }
    if (orderMap['return_request'] == null && data['return_request'] != null) {
      orderMap['return_request'] = data['return_request'];
    }
    if (orderMap['return_eligible'] == null && data['return_eligible'] != null) {
      orderMap['return_eligible'] = data['return_eligible'];
    }
    return Order.fromJson(
      orderMap,
      data['items'] as List<dynamic>?,
    );
  }

  Future<Map<String, dynamic>> getOrderInvoice(int orderId) async {
    final res = await _client.get(ApiEndpoints.orderInvoice(orderId));
    final root = res.data as Map<String, dynamic>;
    return (root['data'] as Map<String, dynamic>?) ?? root;
  }

  Future<OrderReturnRequest?> requestReturn({
    required int orderId,
    required String reason,
    String? details,
  }) async {
    final res = await _client.post(
      ApiEndpoints.orderReturn(orderId),
      data: {
        'reason': reason,
        if (details != null && details.trim().isNotEmpty) 'details': details.trim(),
      },
    );
    final root = res.data as Map<String, dynamic>;
    final data = (root['data'] as Map<String, dynamic>?) ?? root;
    final ret = data['return_request'];
    if (ret is Map<String, dynamic>) {
      return OrderReturnRequest.fromJson(ret);
    }
    return null;
  }

  Future<Map<String, dynamic>> uploadOrderProof({
    required int orderId,
    required int methodId,
    required String methodCode,
    required String methodLabel,
    required String txnRef,
    required String imagePath,
  }) async {
    final res = await _client.postMultipart(
      ApiEndpoints.orderProof(orderId),
      fields: {
        'method_id': methodId.toString(),
        'method': methodCode,
        'method_label': methodLabel,
        'txn_ref': txnRef.trim(),
      },
      files: [
        MapEntry(
          'proof_image',
          await MultipartFile.fromFile(imagePath),
        ),
      ],
    );
    final root = res.data as Map<String, dynamic>;
    return (root['data'] as Map<String, dynamic>?) ?? root;
  }

  Future<void> cancelOrder(int orderId) async {
    await _client.post(ApiEndpoints.orderCancel(orderId));
  }
}
