import '../../../core/utils/helpers.dart';

class OrderItem {
  final int itemId;
  final int productId;
  final String productName;
  final String? image;
  final int quantity;
  final double unitPriceNpr;
  final double totalPriceNpr;
  final String? sellerName;

  const OrderItem({
    required this.itemId,
    required this.productId,
    required this.productName,
    this.image,
    required this.quantity,
    required this.unitPriceNpr,
    required this.totalPriceNpr,
    this.sellerName,
  });

  factory OrderItem.fromJson(Map<String, dynamic> json) {
    return OrderItem(
      itemId: (json['order_item_id'] as num?)?.toInt() ?? (json['item_id'] as num?)?.toInt() ?? 0,
      productId: (json['product_id'] as num?)?.toInt() ?? 0,
      productName: (json['product_name'] ?? '') as String,
      image: AppHelpers.imageUrl(json['image'] as String?),
      quantity: (json['quantity'] as num?)?.toInt() ?? 1,
      unitPriceNpr: (json['unit_price_npr'] as num?)?.toDouble() ?? 0.0,
      totalPriceNpr: (json['line_total_npr'] as num?)?.toDouble() ??
          (json['total_price_npr'] as num?)?.toDouble() ??
          0.0,
      sellerName: json['seller_name'] as String?,
    );
  }
}

class Order {
  final int orderId;
  final String orderNo;
  final int? customerId;
  final String? customerName;
  final String? customerPhone;
  final String? shippingAddress;
  final String? shippingCity;
  final double subtotalNpr;
  final double shippingNpr;
  final double totalNpr;
  final String paymentMode;
  final String paymentStatus;
  final String orderStatus;
  final DateTime? createdAt;
  final int itemCount;
  final List<String> thumbnails;
  final List<OrderItem> items;
  final String? courierName;
  final String? trackingCode;

  const Order({
    required this.orderId,
    required this.orderNo,
    this.customerId,
    this.customerName,
    this.customerPhone,
    this.shippingAddress,
    this.shippingCity,
    this.subtotalNpr = 0,
    this.shippingNpr = 0,
    required this.totalNpr,
    this.paymentMode = 'cod',
    this.paymentStatus = 'cod_pending',
    required this.orderStatus,
    this.createdAt,
    this.itemCount = 0,
    this.thumbnails = const [],
    this.items = const [],
    this.courierName,
    this.trackingCode,
  });

  factory Order.fromJson(Map<String, dynamic> json, [List<dynamic>? rawItems]) {
    final thumbs = ((json['thumbnails'] as List<dynamic>?) ?? const [])
        .map((e) => AppHelpers.imageUrl(e?.toString()))
        .whereType<String>()
        .toList();

    final parsedItems = (rawItems ?? (json['items'] as List<dynamic>?) ?? const [])
        .whereType<Map<String, dynamic>>()
        .map(OrderItem.fromJson)
        .toList();

    return Order(
      orderId: (json['order_id'] as num?)?.toInt() ?? 0,
      orderNo: (json['order_no'] ?? json['order_number'] ?? '') as String,
      customerId: (json['customer_id'] as num?)?.toInt(),
      customerName: (json['ship_name'] ?? json['customer_name']) as String?,
      customerPhone: (json['ship_phone'] ?? json['customer_phone']) as String?,
      shippingAddress: (json['ship_address'] ?? json['shipping_address']) as String?,
      shippingCity: (json['ship_city'] ?? json['shipping_city']) as String?,
      subtotalNpr: (json['subtotal_npr'] as num?)?.toDouble() ?? 0.0,
      shippingNpr: (json['delivery_fee_npr'] as num?)?.toDouble() ??
          (json['shipping_npr'] as num?)?.toDouble() ??
          0.0,
      totalNpr: (json['total_npr'] as num?)?.toDouble() ?? 0.0,
      paymentMode: (json['payment_type'] ?? json['payment_mode'] ?? 'cod') as String,
      paymentStatus: (json['payment_status'] ?? '') as String,
      orderStatus: (json['order_status'] ?? 'pending') as String,
      createdAt: json['created_at'] != null ? DateTime.tryParse(json['created_at'].toString()) : null,
      itemCount: (json['item_count'] as num?)?.toInt() ?? parsedItems.length,
      thumbnails: thumbs,
      items: parsedItems,
      courierName: json['courier_name'] as String?,
      trackingCode: (json['tracking_code'] ?? json['tracking_id']) as String?,
    );
  }
}

class OrderListResponse {
  final List<Order> orders;
  final int total;
  final int pages;
  final int page;

  const OrderListResponse({
    required this.orders,
    required this.total,
    required this.pages,
    required this.page,
  });

  factory OrderListResponse.fromJson(Map<String, dynamic> json) {
    final data = (json['data'] as Map<String, dynamic>?) ?? json;
    final pag = (data['pagination'] as Map<String, dynamic>?) ?? const <String, dynamic>{};
    final list = (data['orders'] as List<dynamic>?) ?? const [];
    return OrderListResponse(
      orders: list.whereType<Map<String, dynamic>>().map((e) => Order.fromJson(e)).toList(),
      total: (pag['total'] as num?)?.toInt() ?? list.length,
      pages: (pag['pages'] as num?)?.toInt() ?? 1,
      page: (pag['page'] as num?)?.toInt() ?? 1,
    );
  }
}
