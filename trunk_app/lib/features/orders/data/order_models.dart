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

class OrderTrackingEvent {
  final int id;
  final String eventType;
  final String eventTitle;
  final String? eventDescription;
  final String? location;
  final DateTime? eventTime;
  final String? source;

  const OrderTrackingEvent({
    required this.id,
    required this.eventType,
    required this.eventTitle,
    this.eventDescription,
    this.location,
    this.eventTime,
    this.source,
  });

  factory OrderTrackingEvent.fromJson(Map<String, dynamic> json) {
    return OrderTrackingEvent(
      id: (json['id'] as num?)?.toInt() ?? 0,
      eventType: (json['event_type'] ?? '') as String,
      eventTitle: (json['event_title'] ?? '') as String,
      eventDescription: json['event_description'] as String?,
      location: json['location'] as String?,
      eventTime: json['event_time'] != null
          ? DateTime.tryParse(json['event_time'].toString())
          : null,
      source: json['source'] as String?,
    );
  }
}

class OrderStatusStep {
  final String? oldStatus;
  final String newStatus;
  final String? changedByRole;
  final String? reason;
  final DateTime? createdAt;

  const OrderStatusStep({
    this.oldStatus,
    required this.newStatus,
    this.changedByRole,
    this.reason,
    this.createdAt,
  });

  factory OrderStatusStep.fromJson(Map<String, dynamic> json) {
    return OrderStatusStep(
      oldStatus: json['old_status'] as String?,
      newStatus: (json['new_status'] ?? '') as String,
      changedByRole: json['changed_by_role'] as String?,
      reason: json['reason'] as String?,
      createdAt: json['created_at'] != null
          ? DateTime.tryParse(json['created_at'].toString())
          : null,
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
  final String? trackingUrl;
  final String? trackingType;
  final String? deliveryEstimate;
  final List<OrderTrackingEvent> trackingEvents;
  final List<OrderStatusStep> statusHistory;
  final List<OrderPaymentProof> payments;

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
    this.trackingUrl,
    this.trackingType,
    this.deliveryEstimate,
    this.trackingEvents = const [],
    this.statusHistory = const [],
    this.payments = const [],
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

    final parsedEvents = ((json['tracking_events'] as List<dynamic>?) ?? const [])
        .whereType<Map<String, dynamic>>()
        .map(OrderTrackingEvent.fromJson)
        .toList();

    final parsedHistory = ((json['status_history'] as List<dynamic>?) ?? const [])
        .whereType<Map<String, dynamic>>()
        .map(OrderStatusStep.fromJson)
        .toList();

    final parsedPayments = ((json['payments'] as List<dynamic>?) ?? const [])
        .whereType<Map<String, dynamic>>()
        .map(OrderPaymentProof.fromJson)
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
      trackingUrl: json['tracking_url'] as String?,
      trackingType: json['tracking_type'] as String?,
      deliveryEstimate: json['delivery_estimate'] as String?,
      trackingEvents: parsedEvents,
      statusHistory: parsedHistory,
      payments: parsedPayments,
    );
  }
}

class PaymentMethodItem {
  final int methodId;
  final String type;
  final String code;
  final String title;
  final String accountName;
  final String accountNumber;
  final String? branchName;
  final String? qrImageUrl;
  final String? instructions;

  const PaymentMethodItem({
    required this.methodId,
    required this.type,
    required this.code,
    required this.title,
    required this.accountName,
    required this.accountNumber,
    this.branchName,
    this.qrImageUrl,
    this.instructions,
  });

  bool get isBank => type == 'bank';

  factory PaymentMethodItem.fromJson(Map<String, dynamic> json) {
    final rawQr = (json['qr_image_url'] ?? json['qr_image_path'])?.toString();
    return PaymentMethodItem(
      methodId: (json['method_id'] as num?)?.toInt() ?? 0,
      type: (json['type'] ?? 'wallet').toString(),
      code: (json['code'] ?? 'bank_qr').toString(),
      title: (json['title'] ?? '').toString(),
      accountName: (json['account_name'] ?? '').toString(),
      accountNumber: (json['account_number'] ?? '').toString(),
      branchName: json['branch_name']?.toString(),
      qrImageUrl: AppHelpers.imageUrl(rawQr),
      instructions: json['instructions']?.toString(),
    );
  }
}

class PaymentConfigResponse {
  final bool codEnabled;
  final List<PaymentMethodItem> methods;

  const PaymentConfigResponse({
    required this.codEnabled,
    required this.methods,
  });

  List<PaymentMethodItem> get wallets => methods.where((m) => !m.isBank).toList();
  List<PaymentMethodItem> get banks => methods.where((m) => m.isBank).toList();

  factory PaymentConfigResponse.fromJson(Map<String, dynamic> json) {
    final data = (json['data'] as Map<String, dynamic>?) ?? json;
    final list = (data['methods'] as List<dynamic>?) ?? const [];
    return PaymentConfigResponse(
      codEnabled: data['cod_enabled'] == true || data['cod_enabled'] == 1,
      methods: list.whereType<Map<String, dynamic>>().map(PaymentMethodItem.fromJson).toList(),
    );
  }
}

class OrderPaymentProof {
  final int paymentId;
  final int? methodId;
  final String method;
  final String methodLabel;
  final double amountNpr;
  final String? txnRef;
  final String? proofUrl;
  final String status;
  final String? rejectionReason;
  final DateTime? verifiedAt;
  final DateTime? createdAt;

  const OrderPaymentProof({
    required this.paymentId,
    this.methodId,
    required this.method,
    required this.methodLabel,
    required this.amountNpr,
    this.txnRef,
    this.proofUrl,
    required this.status,
    this.rejectionReason,
    this.verifiedAt,
    this.createdAt,
  });

  factory OrderPaymentProof.fromJson(Map<String, dynamic> json) {
    final rawProof = (json['proof_url'] ?? json['proof_path'])?.toString();
    return OrderPaymentProof(
      paymentId: (json['payment_id'] as num?)?.toInt() ?? 0,
      methodId: (json['method_id'] as num?)?.toInt(),
      method: (json['method'] ?? 'bank_qr').toString(),
      methodLabel: (json['method_label'] ?? json['method'] ?? 'Bank / Wallet').toString(),
      amountNpr: (json['amount_npr'] as num?)?.toDouble() ?? 0.0,
      txnRef: json['txn_ref']?.toString(),
      proofUrl: AppHelpers.imageUrl(rawProof),
      status: (json['status'] ?? 'pending').toString(),
      rejectionReason: json['rejection_reason']?.toString(),
      verifiedAt: json['verified_at'] != null ? DateTime.tryParse(json['verified_at'].toString()) : null,
      createdAt: json['created_at'] != null ? DateTime.tryParse(json['created_at'].toString()) : null,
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
