import '../../../core/utils/helpers.dart';

int _toInt(dynamic v, [int fallback = 0]) {
  if (v == null) return fallback;
  if (v is int) return v;
  if (v is num) return v.toInt();
  return int.tryParse(v.toString()) ?? double.tryParse(v.toString())?.toInt() ?? fallback;
}

int? _toNullableInt(dynamic v) {
  if (v == null) return null;
  if (v is int) return v;
  if (v is num) return v.toInt();
  return int.tryParse(v.toString()) ?? double.tryParse(v.toString())?.toInt();
}

double _toDouble(dynamic v, [double fallback = 0.0]) {
  if (v == null) return fallback;
  if (v is double) return v;
  if (v is num) return v.toDouble();
  return double.tryParse(v.toString()) ?? fallback;
}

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
      itemId: _toInt(json['order_item_id'] ?? json['item_id']),
      productId: _toInt(json['product_id']),
      productName: (json['product_name'] ?? '').toString(),
      image: AppHelpers.imageUrl(json['image']?.toString()),
      quantity: _toInt(json['quantity'], 1),
      unitPriceNpr: _toDouble(json['unit_price_npr']),
      totalPriceNpr: _toDouble(json['line_total_npr'] ?? json['total_price_npr']),
      sellerName: json['seller_name']?.toString(),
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
      id: _toInt(json['id']),
      eventType: (json['event_type'] ?? '').toString(),
      eventTitle: (json['event_title'] ?? '').toString(),
      eventDescription: json['event_description']?.toString(),
      location: json['location']?.toString(),
      eventTime: json['event_time'] != null
          ? DateTime.tryParse(json['event_time'].toString())
          : null,
      source: json['source']?.toString(),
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
  final String? invoiceUrl;
  final OrderReturnRequest? returnRequest;
  final bool returnEligible;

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
    this.invoiceUrl,
    this.returnRequest,
    this.returnEligible = false,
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
      orderId: _toInt(json['order_id']),
      orderNo: (json['order_no'] ?? json['order_number'] ?? '').toString(),
      customerId: _toNullableInt(json['customer_id']),
      customerName: (json['ship_name'] ?? json['customer_name'])?.toString(),
      customerPhone: (json['ship_phone'] ?? json['customer_phone'])?.toString(),
      shippingAddress: (json['ship_address'] ?? json['shipping_address'])?.toString(),
      shippingCity: (json['ship_city'] ?? json['shipping_city'])?.toString(),
      subtotalNpr: _toDouble(json['subtotal_npr']),
      shippingNpr: _toDouble(json['delivery_fee_npr'] ?? json['shipping_npr']),
      totalNpr: _toDouble(json['total_npr']),
      paymentMode: (json['payment_type'] ?? json['payment_mode'] ?? 'cod').toString(),
      paymentStatus: (json['payment_status'] ?? '').toString(),
      orderStatus: (json['order_status'] ?? 'pending').toString(),
      createdAt: json['created_at'] != null ? DateTime.tryParse(json['created_at'].toString()) : null,
      itemCount: _toInt(json['item_count'], parsedItems.length),
      thumbnails: thumbs,
      items: parsedItems,
      courierName: json['courier_name']?.toString(),
      trackingCode: (json['tracking_code'] ?? json['tracking_id'])?.toString(),
      trackingUrl: json['tracking_url']?.toString(),
      trackingType: json['tracking_type']?.toString(),
      deliveryEstimate: json['delivery_estimate']?.toString(),
      trackingEvents: parsedEvents,
      statusHistory: parsedHistory,
      payments: parsedPayments,
      invoiceUrl: json['invoice_url']?.toString(),
      returnRequest: json['return_request'] is Map<String, dynamic>
          ? OrderReturnRequest.fromJson(json['return_request'] as Map<String, dynamic>)
          : null,
      returnEligible: json['return_eligible'] == true,
    );
  }
}

class OrderReturnRequest {
  final int returnId;
  final String returnType;
  final String reason;
  final String itemCondition;
  final String status;
  final double refundAmountNpr;
  final String refundStatus;
  final String? refundRef;
  final DateTime? createdAt;

  const OrderReturnRequest({
    required this.returnId,
    required this.returnType,
    required this.reason,
    required this.itemCondition,
    required this.status,
    required this.refundAmountNpr,
    required this.refundStatus,
    this.refundRef,
    this.createdAt,
  });

  factory OrderReturnRequest.fromJson(Map<String, dynamic> json) {
    return OrderReturnRequest(
      returnId: _toInt(json['return_id']),
      returnType: (json['return_type'] ?? 'customer_return').toString(),
      reason: (json['reason'] ?? '').toString(),
      itemCondition: (json['item_condition'] ?? 'pending_inspection').toString(),
      status: (json['status'] ?? 'requested').toString(),
      refundAmountNpr: _toDouble(json['refund_amount_npr']),
      refundStatus: (json['refund_status'] ?? 'pending').toString(),
      refundRef: json['refund_ref']?.toString(),
      createdAt: json['created_at'] != null ? DateTime.tryParse(json['created_at'].toString()) : null,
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
      methodId: _toInt(json['method_id']),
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
      paymentId: _toInt(json['payment_id']),
      methodId: _toNullableInt(json['method_id']),
      method: (json['method'] ?? 'bank_qr').toString(),
      methodLabel: (json['method_label'] ?? json['method'] ?? 'Bank / Wallet').toString(),
      amountNpr: _toDouble(json['amount_npr']),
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
      total: _toInt(pag['total'], list.length),
      pages: _toInt(pag['pages'], 1),
      page: _toInt(pag['page'], 1),
    );
  }
}
