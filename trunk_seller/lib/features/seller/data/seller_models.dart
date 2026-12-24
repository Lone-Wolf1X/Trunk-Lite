import '../../../core/utils/helpers.dart';

class SellerUser {
  final int vendorId;
  final String shopName;
  final String? ownerName;
  final String email;
  final String? phone;
  final String status;
  final String kycStatus;

  const SellerUser({
    required this.vendorId,
    required this.shopName,
    this.ownerName,
    required this.email,
    this.phone,
    this.status = 'approved',
    this.kycStatus = 'pending',
  });

  factory SellerUser.fromJson(Map<String, dynamic> json) {
    return SellerUser(
      vendorId: (json['id'] as num?)?.toInt() ?? (json['vendor_id'] as num?)?.toInt() ?? 0,
      shopName: (json['shop_name'] ?? json['business_name'] ?? '') as String,
      ownerName: json['owner_name'] as String?,
      email: (json['email'] ?? '') as String,
      phone: json['phone'] as String?,
      status: (json['status'] ?? 'approved') as String,
      kycStatus: (json['kyc_status'] ?? 'pending') as String,
    );
  }
}

class SellerAuthResponse {
  final String token;
  final String? refreshToken;
  final SellerUser seller;

  const SellerAuthResponse({
    required this.token,
    this.refreshToken,
    required this.seller,
  });

  factory SellerAuthResponse.fromJson(Map<String, dynamic> json) {
    return SellerAuthResponse(
      token: (json['token'] ?? '') as String,
      refreshToken: json['refresh_token'] as String?,
      seller: SellerUser.fromJson((json['seller'] as Map<String, dynamic>?) ?? const {}),
    );
  }
}

class KpiData {
  final double pendingBalanceNpr;
  final double totalEarningsNpr;
  final double totalSettledNpr;
  final int totalOrders;
  final int activeProducts;
  final int pendingProducts;
  final double avgRating;

  const KpiData({
    this.pendingBalanceNpr = 0,
    this.totalEarningsNpr = 0,
    this.totalSettledNpr = 0,
    this.totalOrders = 0,
    this.activeProducts = 0,
    this.pendingProducts = 0,
    this.avgRating = 0,
  });

  factory KpiData.fromJson(Map<String, dynamic> json) {
    return KpiData(
      pendingBalanceNpr: (json['pending_balance_npr'] as num?)?.toDouble() ?? 0,
      totalEarningsNpr: (json['total_earnings_npr'] as num?)?.toDouble() ?? 0,
      totalSettledNpr: (json['total_settled_npr'] as num?)?.toDouble() ?? 0,
      totalOrders: (json['total_orders'] as num?)?.toInt() ?? 0,
      activeProducts: (json['active_products'] as num?)?.toInt() ?? 0,
      pendingProducts: (json['pending_products'] as num?)?.toInt() ?? 0,
      avgRating: (json['avg_rating'] as num?)?.toDouble() ?? 0,
    );
  }
}

class SalesChartPoint {
  final DateTime date;
  final double total;

  const SalesChartPoint({required this.date, required this.total});

  factory SalesChartPoint.fromJson(Map<String, dynamic> json) {
    return SalesChartPoint(
      date: DateTime.tryParse((json['date'] ?? '').toString()) ?? DateTime.now(),
      total: (json['total'] as num?)?.toDouble() ?? 0,
    );
  }
}

class ProductStatusCount {
  final String status;
  final int count;

  const ProductStatusCount({required this.status, required this.count});

  factory ProductStatusCount.fromJson(Map<String, dynamic> json) {
    return ProductStatusCount(
      status: (json['status'] ?? 'pending') as String,
      count: (json['count'] as num?)?.toInt() ?? 0,
    );
  }
}

class SellerSettlement {
  final int settlementId;
  final String settlementNo;
  final double amountNpr;
  final String medium;
  final String status;
  final String? referenceNo;
  final String? bankName;
  final String? chequeDate;
  final String? transactionDate;
  final String? proofUrl;
  final String? proofType;
  final String? notes;
  final String? disputeReason;
  final String? periodFrom;
  final String? periodTo;
  final String? sellerConfirmedAt;
  final DateTime? createdAt;

  const SellerSettlement({
    required this.settlementId,
    required this.settlementNo,
    required this.amountNpr,
    required this.medium,
    required this.status,
    this.referenceNo,
    this.bankName,
    this.chequeDate,
    this.transactionDate,
    this.proofUrl,
    this.proofType,
    this.notes,
    this.disputeReason,
    this.periodFrom,
    this.periodTo,
    this.sellerConfirmedAt,
    this.createdAt,
  });

  factory SellerSettlement.fromJson(Map<String, dynamic> json) {
    return SellerSettlement(
      settlementId: (json['settlement_id'] as num?)?.toInt() ?? 0,
      settlementNo: (json['settlement_no'] ?? '') as String,
      amountNpr: (json['amount_npr'] as num?)?.toDouble() ?? 0,
      medium: (json['medium'] ?? '') as String,
      status: (json['status'] ?? 'processing') as String,
      referenceNo: json['reference_no'] as String?,
      bankName: json['bank_name'] as String?,
      chequeDate: json['cheque_date'] as String?,
      transactionDate: json['transaction_date'] as String?,
      proofUrl: AppHelpers.imageUrl((json['proof_url'] ?? json['proof_path']) as String?),
      proofType: json['proof_type'] as String?,
      notes: json['notes'] as String?,
      disputeReason: json['dispute_reason'] as String?,
      periodFrom: json['period_from'] as String?,
      periodTo: json['period_to'] as String?,
      sellerConfirmedAt: json['seller_confirmed_at'] as String?,
      createdAt: json['created_at'] != null ? DateTime.tryParse(json['created_at'].toString()) : null,
    );
  }
}

class SellerDashboard {
  final KpiData kpis;
  final List<SalesChartPoint> salesLast30Days;
  final List<ProductStatusCount> productStatus;
  final List<SellerSettlement> recentSettlements;

  const SellerDashboard({
    required this.kpis,
    required this.salesLast30Days,
    required this.productStatus,
    required this.recentSettlements,
  });

  factory SellerDashboard.fromJson(Map<String, dynamic> json) {
    final data = (json['data'] as Map<String, dynamic>?) ?? json;
    final charts = (data['charts'] as Map<String, dynamic>?) ?? const <String, dynamic>{};
    final salesRaw = (charts['sales_last_30_days'] as List<dynamic>?) ?? const [];
    final statusRaw = (charts['product_status'] as List<dynamic>?) ?? const [];
    final setRaw = (data['recent_settlements'] as List<dynamic>?) ?? const [];

    return SellerDashboard(
      kpis: KpiData.fromJson((data['kpis'] as Map<String, dynamic>?) ?? const {}),
      salesLast30Days: salesRaw.whereType<Map<String, dynamic>>().map(SalesChartPoint.fromJson).toList(),
      productStatus: statusRaw.whereType<Map<String, dynamic>>().map(ProductStatusCount.fromJson).toList(),
      recentSettlements: setRaw.whereType<Map<String, dynamic>>().map(SellerSettlement.fromJson).toList(),
    );
  }
}

class SellerProduct {
  final int productId;
  final String name;
  final String? sku;
  final String slug;
  final int categoryId;
  final String? categoryName;
  final double priceNpr;
  final double? mrpNpr;
  final double? offerPriceNpr;
  final int stockQty;
  final bool isWholesale;
  final double? wholesalePriceNpr;
  final int? wholesaleMinQty;
  final String? dealTag;
  final bool isActive;
  final String approvalStatus;
  final String? rejectionReason;
  final String? imageUrl;
  final String? description;
  final String gender;
  final String paymentMode;
  final DateTime? createdAt;

  const SellerProduct({
    required this.productId,
    required this.name,
    this.sku,
    required this.slug,
    required this.categoryId,
    this.categoryName,
    required this.priceNpr,
    this.mrpNpr,
    this.offerPriceNpr,
    required this.stockQty,
    this.isWholesale = false,
    this.wholesalePriceNpr,
    this.wholesaleMinQty,
    this.dealTag,
    this.isActive = true,
    this.approvalStatus = 'pending',
    this.rejectionReason,
    this.imageUrl,
    this.description,
    this.gender = 'unisex',
    this.paymentMode = 'both',
    this.createdAt,
  });

  factory SellerProduct.fromJson(Map<String, dynamic> json) {
    return SellerProduct(
      productId: (json['product_id'] as num?)?.toInt() ?? 0,
      name: (json['name'] ?? '') as String,
      sku: json['sku'] as String?,
      slug: (json['slug'] ?? '') as String,
      categoryId: (json['category_id'] as num?)?.toInt() ?? 0,
      categoryName: json['category_name'] as String?,
      priceNpr: (json['price_npr'] as num?)?.toDouble() ?? 0,
      mrpNpr: (json['mrp_npr'] as num?)?.toDouble(),
      offerPriceNpr: (json['offer_price_npr'] as num?)?.toDouble(),
      stockQty: (json['stock_qty'] as num?)?.toInt() ?? 0,
      isWholesale: json['is_wholesale'] == true || json['is_wholesale'] == 1,
      wholesalePriceNpr: (json['wholesale_price_npr'] as num?)?.toDouble(),
      wholesaleMinQty: (json['wholesale_min_qty'] as num?)?.toInt(),
      dealTag: json['deal_tag'] as String?,
      isActive: json['is_active'] == true || json['is_active'] == 1,
      approvalStatus: (json['approval_status'] ?? 'pending') as String,
      rejectionReason: json['rejection_reason'] as String?,
      imageUrl: AppHelpers.imageUrl((json['primary_image_url'] ?? json['primary_image']) as String?),
      description: json['description'] as String?,
      gender: (json['gender'] ?? 'unisex') as String,
      paymentMode: (json['payment_mode'] ?? 'both') as String,
      createdAt: json['created_at'] != null ? DateTime.tryParse(json['created_at'].toString()) : null,
    );
  }
}

class SellerProductListResponse {
  final List<SellerProduct> products;
  final int total;
  final int pages;
  final int page;

  const SellerProductListResponse({
    required this.products,
    required this.total,
    required this.pages,
    required this.page,
  });

  factory SellerProductListResponse.fromJson(Map<String, dynamic> json) {
    final data = (json['data'] as Map<String, dynamic>?) ?? json;
    final pag = (data['pagination'] as Map<String, dynamic>?) ?? const <String, dynamic>{};
    final list = (data['products'] as List<dynamic>?) ?? const [];
    return SellerProductListResponse(
      products: list.whereType<Map<String, dynamic>>().map(SellerProduct.fromJson).toList(),
      total: (pag['total'] as num?)?.toInt() ?? list.length,
      pages: (pag['pages'] as num?)?.toInt() ?? 1,
      page: (pag['page'] as num?)?.toInt() ?? 1,
    );
  }
}

class ProductCreateRequest {
  final String name;
  final String? sku;
  final int categoryId;
  final String? description;
  final double priceNpr;
  final double? mrpNpr;
  final double? offerPriceNpr;
  final int stockQty;
  final bool isWholesale;
  final double? wholesalePriceNpr;
  final int? wholesaleMinQty;
  final String? dealTag;
  final String gender;
  final String paymentMode;

  const ProductCreateRequest({
    required this.name,
    this.sku,
    required this.categoryId,
    this.description,
    required this.priceNpr,
    this.mrpNpr,
    this.offerPriceNpr,
    required this.stockQty,
    this.isWholesale = false,
    this.wholesalePriceNpr,
    this.wholesaleMinQty,
    this.dealTag,
    this.gender = 'unisex',
    this.paymentMode = 'both',
  });

  Map<String, dynamic> toFields() => {
        'name': name,
        if (sku != null && sku!.isNotEmpty) 'sku': sku,
        'category_id': categoryId,
        if (description != null) 'description': description,
        'price_npr': priceNpr,
        if (mrpNpr != null) 'mrp_npr': mrpNpr,
        if (offerPriceNpr != null) 'offer_price_npr': offerPriceNpr,
        'stock_qty': stockQty,
        'is_wholesale': isWholesale ? 1 : 0,
        if (wholesalePriceNpr != null) 'wholesale_price_npr': wholesalePriceNpr,
        if (wholesaleMinQty != null) 'wholesale_min_qty': wholesaleMinQty,
        if (dealTag != null && dealTag!.isNotEmpty) 'deal_tag': dealTag,
        'gender': gender,
        'payment_mode': paymentMode,
      };
}

class InventoryItem {
  final int productId;
  final String name;
  final String? sku;
  final int stockQty;
  final bool lowStock;

  const InventoryItem({
    required this.productId,
    required this.name,
    this.sku,
    required this.stockQty,
    this.lowStock = false,
  });

  factory InventoryItem.fromJson(Map<String, dynamic> json) {
    return InventoryItem(
      productId: (json['product_id'] as num?)?.toInt() ?? (json['id'] as num?)?.toInt() ?? 0,
      name: (json['name'] ?? '') as String,
      sku: json['sku'] as String?,
      stockQty: (json['stock_qty'] as num?)?.toInt() ?? 0,
      lowStock: json['low_stock'] == true || json['low_stock'] == 1,
    );
  }
}

class SellerOrderItem {
  final int itemId;
  final int productId;
  final String productName;
  final int quantity;
  final double unitPriceNpr;
  final double totalPriceNpr;
  final double sellerEarningNpr;

  const SellerOrderItem({
    required this.itemId,
    required this.productId,
    required this.productName,
    required this.quantity,
    required this.unitPriceNpr,
    required this.totalPriceNpr,
    required this.sellerEarningNpr,
  });

  factory SellerOrderItem.fromJson(Map<String, dynamic> json) {
    return SellerOrderItem(
      itemId: (json['order_item_id'] as num?)?.toInt() ?? 0,
      productId: (json['product_id'] as num?)?.toInt() ?? 0,
      productName: (json['product_name'] ?? '') as String,
      quantity: (json['quantity'] as num?)?.toInt() ?? 1,
      unitPriceNpr: (json['unit_price_npr'] as num?)?.toDouble() ?? 0,
      totalPriceNpr: (json['line_total_npr'] as num?)?.toDouble() ?? 0,
      sellerEarningNpr: (json['seller_earning_npr'] as num?)?.toDouble() ?? 0,
    );
  }
}

class SellerOrder {
  final int orderId;
  final String orderNo;
  final String? customerName;
  final double totalNpr;
  final String orderStatus;
  final String? paymentStatus;
  final String? courierName;
  final String? trackingCode;
  final DateTime? createdAt;
  final List<SellerOrderItem> items;

  const SellerOrder({
    required this.orderId,
    required this.orderNo,
    this.customerName,
    required this.totalNpr,
    required this.orderStatus,
    this.paymentStatus,
    this.courierName,
    this.trackingCode,
    this.createdAt,
    this.items = const [],
  });

  factory SellerOrder.fromJson(Map<String, dynamic> json) {
    final rawItems = (json['items'] as List<dynamic>?) ?? const [];
    return SellerOrder(
      orderId: (json['order_id'] as num?)?.toInt() ?? 0,
      orderNo: (json['order_no'] ?? json['order_number'] ?? '') as String,
      customerName: json['customer_name'] as String?,
      totalNpr: (json['total_npr'] as num?)?.toDouble() ?? 0,
      orderStatus: (json['order_status'] ?? 'pending') as String,
      paymentStatus: json['payment_status'] as String?,
      courierName: json['courier_name'] as String?,
      trackingCode: json['tracking_code'] as String?,
      createdAt: json['created_at'] != null ? DateTime.tryParse(json['created_at'].toString()) : null,
      items: rawItems.whereType<Map<String, dynamic>>().map(SellerOrderItem.fromJson).toList(),
    );
  }
}

class SellerEarning {
  final int itemId;
  final String orderNo;
  final String productName;
  final int quantity;
  final double lineTotalNpr;
  final double commissionNpr;
  final double sellerEarningNpr;
  final bool isSettled;
  final DateTime? createdAt;

  const SellerEarning({
    required this.itemId,
    required this.orderNo,
    required this.productName,
    required this.quantity,
    required this.lineTotalNpr,
    required this.commissionNpr,
    required this.sellerEarningNpr,
    required this.isSettled,
    this.createdAt,
  });

  factory SellerEarning.fromJson(Map<String, dynamic> json) {
    return SellerEarning(
      itemId: (json['order_item_id'] as num?)?.toInt() ?? 0,
      orderNo: (json['order_no'] ?? '') as String,
      productName: (json['product_name'] ?? '') as String,
      quantity: (json['quantity'] as num?)?.toInt() ?? 1,
      lineTotalNpr: (json['line_total_npr'] as num?)?.toDouble() ?? 0,
      commissionNpr: (json['commission_npr'] as num?)?.toDouble() ?? 0,
      sellerEarningNpr: (json['seller_earning_npr'] as num?)?.toDouble() ?? 0,
      isSettled: json['is_settled'] == true || json['is_settled'] == 1,
      createdAt: json['created_at'] != null ? DateTime.tryParse(json['created_at'].toString()) : null,
    );
  }
}

class SellerEarningSummary {
  final double totalEarningsNpr;
  final double totalSettledNpr;
  final double pendingBalanceNpr;

  const SellerEarningSummary({
    this.totalEarningsNpr = 0,
    this.totalSettledNpr = 0,
    this.pendingBalanceNpr = 0,
  });

  factory SellerEarningSummary.fromJson(Map<String, dynamic> json) {
    return SellerEarningSummary(
      totalEarningsNpr: (json['total_earnings'] as num?)?.toDouble() ?? 0,
      totalSettledNpr: (json['total_settled'] as num?)?.toDouble() ?? 0,
      pendingBalanceNpr: (json['pending_balance'] as num?)?.toDouble() ?? 0,
    );
  }
}

class SellerReview {
  final int reviewId;
  final int productId;
  final String productName;
  final String customerName;
  final int rating;
  final String? title;
  final String review;
  final String status;
  final DateTime? createdAt;

  const SellerReview({
    required this.reviewId,
    required this.productId,
    required this.productName,
    required this.customerName,
    required this.rating,
    this.title,
    required this.review,
    required this.status,
    this.createdAt,
  });

  factory SellerReview.fromJson(Map<String, dynamic> json) {
    return SellerReview(
      reviewId: (json['review_id'] as num?)?.toInt() ?? 0,
      productId: (json['product_id'] as num?)?.toInt() ?? 0,
      productName: (json['product_name'] ?? '') as String,
      customerName: (json['customer_name'] ?? 'Customer') as String,
      rating: (json['rating'] as num?)?.toInt() ?? 5,
      title: json['title'] as String?,
      review: (json['review'] ?? '') as String,
      status: (json['status'] ?? 'pending') as String,
      createdAt: json['created_at'] != null ? DateTime.tryParse(json['created_at'].toString()) : null,
    );
  }
}

class SellerProfile {
  final int vendorId;
  final String shopName;
  final String email;
  final String? phone;
  final String status;
  final String kycStatus;
  final String? bankName;
  final String? bankAccountName;
  final String? bankAccountNo;
  final String? bankBranch;
  final String? connectipsId;
  final String? esewaId;

  const SellerProfile({
    required this.vendorId,
    required this.shopName,
    required this.email,
    this.phone,
    required this.status,
    required this.kycStatus,
    this.bankName,
    this.bankAccountName,
    this.bankAccountNo,
    this.bankBranch,
    this.connectipsId,
    this.esewaId,
  });

  factory SellerProfile.fromJson(Map<String, dynamic> json) {
    return SellerProfile(
      vendorId: (json['vendor_id'] as num?)?.toInt() ?? 0,
      shopName: (json['business_name'] ?? json['shop_name'] ?? '') as String,
      email: (json['email'] ?? '') as String,
      phone: json['phone'] as String?,
      status: (json['status'] ?? 'pending') as String,
      kycStatus: (json['kyc_status'] ?? 'pending') as String,
      bankName: json['bank_name'] as String?,
      bankAccountName: json['bank_account_name'] as String?,
      bankAccountNo: json['bank_account_no'] as String?,
      bankBranch: json['bank_branch'] as String?,
      connectipsId: json['connectips_id'] as String?,
      esewaId: json['esewa_id'] as String?,
    );
  }
}

class SellerNotification {
  final int id;
  final String type;
  final String title;
  final String? body;
  final String? link;
  final bool isRead;
  final DateTime? createdAt;

  const SellerNotification({
    required this.id,
    required this.type,
    required this.title,
    this.body,
    this.link,
    this.isRead = false,
    this.createdAt,
  });

  factory SellerNotification.fromJson(Map<String, dynamic> json) {
    return SellerNotification(
      id: (json['notification_id'] as num?)?.toInt() ?? (json['id'] as num?)?.toInt() ?? 0,
      type: (json['type'] ?? '') as String,
      title: (json['title'] ?? '') as String,
      body: json['body'] as String?,
      link: json['link'] as String?,
      isRead: json['is_read'] == true || json['is_read'] == 1,
      createdAt: json['created_at'] != null ? DateTime.tryParse(json['created_at'].toString()) : null,
    );
  }
}
