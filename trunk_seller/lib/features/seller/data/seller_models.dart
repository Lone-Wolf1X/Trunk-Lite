import '../../../core/utils/helpers.dart';

int _toInt(dynamic v, [int fallback = 0]) {
  if (v == null) return fallback;
  if (v is int) return v;
  if (v is num) return v.toInt();
  return int.tryParse(v.toString()) ?? double.tryParse(v.toString())?.toInt() ?? fallback;
}

double _toDouble(dynamic v, [double fallback = 0.0]) {
  if (v == null) return fallback;
  if (v is double) return v;
  if (v is num) return v.toDouble();
  return double.tryParse(v.toString()) ?? fallback;
}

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
      vendorId: _toInt(json['id'] ?? json['vendor_id']),
      shopName: (json['shop_name'] ?? json['business_name'] ?? '').toString(),
      ownerName: json['owner_name']?.toString(),
      email: (json['email'] ?? '').toString(),
      phone: json['phone']?.toString(),
      status: (json['status'] ?? 'approved').toString(),
      kycStatus: (json['kyc_status'] ?? 'pending').toString(),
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
      pendingBalanceNpr: _toDouble(json['pending_balance_npr']),
      totalEarningsNpr: _toDouble(json['total_earnings_npr']),
      totalSettledNpr: _toDouble(json['total_settled_npr']),
      totalOrders: _toInt(json['total_orders']),
      activeProducts: _toInt(json['active_products']),
      pendingProducts: _toInt(json['pending_products']),
      avgRating: _toDouble(json['avg_rating']),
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
      total: _toDouble(json['total']),
    );
  }
}

class ProductStatusCount {
  final String status;
  final int count;

  const ProductStatusCount({required this.status, required this.count});

  factory ProductStatusCount.fromJson(Map<String, dynamic> json) {
    return ProductStatusCount(
      status: (json['status'] ?? 'pending').toString(),
      count: _toInt(json['count']),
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
  final String taxType;
  final double vatRate;
  final DateTime? createdAt;
  final String pricingType;
  final List<SellerPricingTier> pricingTiers;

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
    this.taxType = 'non_vat',
    this.vatRate = 0,
    this.createdAt,
    this.pricingType = 'fixed',
    this.pricingTiers = const [],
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
      taxType: (json['tax_type'] ?? 'non_vat') as String,
      vatRate: (json['vat_rate'] as num?)?.toDouble() ?? 0,
      createdAt: json['created_at'] != null ? DateTime.tryParse(json['created_at'].toString()) : null,
      pricingType: (json['pricing_type'] ?? 'fixed') as String,
      pricingTiers: ((json['pricing_tiers'] as List<dynamic>?) ?? const [])
          .whereType<Map<String, dynamic>>()
          .map(SellerPricingTier.fromJson)
          .toList(),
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
  final String taxType;
  final String approvalStatus;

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
    this.taxType = 'non_vat',
    this.approvalStatus = 'pending',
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
        'tax_type': taxType,
        'approval_status': approvalStatus,
      };
}

class InventoryKpis {
  final int totalProducts;
  final int totalStockUnits;
  final int lowStockCount;
  final int outOfStockCount;
  final int expiringSoonCount;
  final int openAlertsCount;
  final double inventoryValueNpr;

  const InventoryKpis({
    this.totalProducts = 0,
    this.totalStockUnits = 0,
    this.lowStockCount = 0,
    this.outOfStockCount = 0,
    this.expiringSoonCount = 0,
    this.openAlertsCount = 0,
    this.inventoryValueNpr = 0,
  });

  factory InventoryKpis.fromJson(Map<String, dynamic> json) {
    return InventoryKpis(
      totalProducts: (json['total_products'] as num?)?.toInt() ?? 0,
      totalStockUnits: (json['total_stock_units'] as num?)?.toInt() ?? 0,
      lowStockCount: (json['low_stock_count'] as num?)?.toInt() ?? 0,
      outOfStockCount: (json['out_of_stock_count'] as num?)?.toInt() ?? 0,
      expiringSoonCount: (json['expiring_soon_count'] as num?)?.toInt() ?? 0,
      openAlertsCount: (json['open_alerts_count'] as num?)?.toInt() ?? 0,
      inventoryValueNpr: (json['inventory_value_npr'] as num?)?.toDouble() ?? 0,
    );
  }
}

class InventoryItem {
  final int productId;
  final String name;
  final String? sku;
  final int stockQty;
  final int lowStockThreshold;
  final int reorderPoint;
  final double priceNpr;
  final double? costPriceNpr;
  final bool lowStock;
  final bool outOfStock;
  final String? nearestExpiry;
  final int batchCount;
  final String? primaryImage;

  const InventoryItem({
    required this.productId,
    required this.name,
    this.sku,
    required this.stockQty,
    this.lowStockThreshold = 5,
    this.reorderPoint = 10,
    this.priceNpr = 0,
    this.costPriceNpr,
    this.lowStock = false,
    this.outOfStock = false,
    this.nearestExpiry,
    this.batchCount = 0,
    this.primaryImage,
  });

  factory InventoryItem.fromJson(Map<String, dynamic> json) {
    return InventoryItem(
      productId: (json['product_id'] as num?)?.toInt() ?? (json['id'] as num?)?.toInt() ?? 0,
      name: (json['name'] ?? '') as String,
      sku: json['sku'] as String?,
      stockQty: (json['stock_qty'] as num?)?.toInt() ?? 0,
      lowStockThreshold: (json['low_stock_threshold'] as num?)?.toInt() ?? 5,
      reorderPoint: (json['reorder_point'] as num?)?.toInt() ?? 10,
      priceNpr: (json['price_npr'] as num?)?.toDouble() ?? 0,
      costPriceNpr: (json['cost_price_npr'] as num?)?.toDouble(),
      lowStock: json['low_stock'] == true || json['low_stock'] == 1,
      outOfStock: json['out_of_stock'] == true || json['out_of_stock'] == 1,
      nearestExpiry: json['nearest_expiry'] as String?,
      batchCount: (json['batch_count'] as num?)?.toInt() ?? 0,
      primaryImage: AppHelpers.imageUrl(json['primary_image'] as String?),
    );
  }
}

class InventoryBatch {
  final int id;
  final String batchNo;
  final int quantity;
  final double? costPriceNpr;
  final String? expiryDate;
  final String? receivedAt;
  final String? notes;

  const InventoryBatch({
    required this.id,
    required this.batchNo,
    required this.quantity,
    this.costPriceNpr,
    this.expiryDate,
    this.receivedAt,
    this.notes,
  });

  factory InventoryBatch.fromJson(Map<String, dynamic> json) {
    return InventoryBatch(
      id: (json['id'] as num?)?.toInt() ?? 0,
      batchNo: (json['batch_no'] ?? '') as String,
      quantity: (json['quantity'] as num?)?.toInt() ?? 0,
      costPriceNpr: (json['cost_price_npr'] as num?)?.toDouble(),
      expiryDate: json['expiry_date'] as String?,
      receivedAt: json['received_at'] as String?,
      notes: json['notes'] as String?,
    );
  }
}

class InventoryLog {
  final int id;
  final String changeType;
  final int quantityBefore;
  final int quantityChange;
  final int quantityAfter;
  final String? reason;
  final String? createdAt;

  const InventoryLog({
    required this.id,
    required this.changeType,
    required this.quantityBefore,
    required this.quantityChange,
    required this.quantityAfter,
    this.reason,
    this.createdAt,
  });

  factory InventoryLog.fromJson(Map<String, dynamic> json) {
    return InventoryLog(
      id: (json['id'] as num?)?.toInt() ?? (json['log_id'] as num?)?.toInt() ?? 0,
      changeType: (json['change_type'] ?? 'manual_adjust') as String,
      quantityBefore: (json['quantity_before'] as num?)?.toInt() ?? 0,
      quantityChange: (json['quantity_change'] as num?)?.toInt() ?? 0,
      quantityAfter: (json['quantity_after'] as num?)?.toInt() ?? 0,
      reason: json['reason'] as String?,
      createdAt: json['created_at'] as String?,
    );
  }
}

class InventoryAlert {
  final int id;
  final int productId;
  final String productName;
  final String? sku;
  final int stockQty;
  final String alertType;
  final int threshold;
  final String? triggeredAt;
  final String? resolvedAt;
  final bool isResolved;

  const InventoryAlert({
    required this.id,
    required this.productId,
    required this.productName,
    this.sku,
    required this.stockQty,
    required this.alertType,
    required this.threshold,
    this.triggeredAt,
    this.resolvedAt,
    this.isResolved = false,
  });

  factory InventoryAlert.fromJson(Map<String, dynamic> json) {
    return InventoryAlert(
      id: (json['id'] as num?)?.toInt() ?? 0,
      productId: (json['product_id'] as num?)?.toInt() ?? 0,
      productName: (json['product_name'] ?? '') as String,
      sku: json['sku'] as String?,
      stockQty: (json['stock_qty'] as num?)?.toInt() ?? 0,
      alertType: (json['alert_type'] ?? 'low_stock') as String,
      threshold: (json['threshold'] as num?)?.toInt() ?? 5,
      triggeredAt: json['triggered_at'] as String?,
      resolvedAt: json['resolved_at'] as String?,
      isResolved: json['is_resolved'] == true || json['resolved_at'] != null,
    );
  }
}

class SellerCategory {
  final int id;
  final String name;
  final String slug;
  final int? parentId;
  final String allowedType;
  final int maxProducts;
  final int usedProducts;
  final double commissionPct;
  final List<SellerCategory> children;

  const SellerCategory({
    required this.id,
    required this.name,
    required this.slug,
    this.parentId,
    this.allowedType = 'both',
    this.maxProducts = 30,
    this.usedProducts = 0,
    this.commissionPct = 10,
    this.children = const [],
  });

  factory SellerCategory.fromJson(Map<String, dynamic> json) {
    final rawChildren = (json['children'] as List<dynamic>?) ?? const [];
    return SellerCategory(
      id: (json['id'] as num?)?.toInt() ?? (json['category_id'] as num?)?.toInt() ?? 0,
      name: (json['name'] ?? '') as String,
      slug: (json['slug'] ?? '') as String,
      parentId: (json['parent_id'] as num?)?.toInt(),
      allowedType: (json['allowed_type'] ?? 'both') as String,
      maxProducts: (json['max_products'] as num?)?.toInt() ?? 30,
      usedProducts: (json['used_products'] as num?)?.toInt() ?? 0,
      commissionPct: (json['commission_pct'] as num?)?.toDouble() ?? 10,
      children: rawChildren.whereType<Map<String, dynamic>>().map(SellerCategory.fromJson).toList(),
    );
  }
}

class SellerTaxInfo {
  final bool isVatRegistered;
  final String panNo;
  final String vatNo;
  final String defaultTaxType;
  final double defaultVatRate;

  const SellerTaxInfo({
    this.isVatRegistered = false,
    this.panNo = '',
    this.vatNo = '',
    this.defaultTaxType = 'non_vat',
    this.defaultVatRate = 0,
  });

  factory SellerTaxInfo.fromJson(Map<String, dynamic> json) {
    return SellerTaxInfo(
      isVatRegistered: json['is_vat_registered'] == true,
      panNo: (json['pan_no'] ?? '') as String,
      vatNo: (json['vat_no'] ?? '') as String,
      defaultTaxType: (json['default_tax_type'] ?? 'non_vat') as String,
      defaultVatRate: (json['default_vat_rate'] as num?)?.toDouble() ?? 0,
    );
  }
}

class CsvPreviewRow {
  final int row;
  final String sku;
  final String name;
  final String categorySlug;
  final String priceNpr;
  final String stockQty;
  final bool valid;
  final List<String> errors;

  const CsvPreviewRow({
    required this.row,
    required this.sku,
    required this.name,
    required this.categorySlug,
    required this.priceNpr,
    required this.stockQty,
    required this.valid,
    required this.errors,
  });

  factory CsvPreviewRow.fromJson(Map<String, dynamic> json) {
    return CsvPreviewRow(
      row: (json['row'] as num?)?.toInt() ?? 0,
      sku: (json['sku'] ?? '') as String,
      name: (json['name'] ?? '') as String,
      categorySlug: (json['category_slug'] ?? '') as String,
      priceNpr: (json['price_npr'] ?? '').toString(),
      stockQty: (json['stock_qty'] ?? '').toString(),
      valid: json['valid'] == true,
      errors: ((json['errors'] as List<dynamic>?) ?? const []).map((e) => e.toString()).toList(),
    );
  }
}

class CsvPreviewResult {
  final String filename;
  final int total;
  final int valid;
  final int invalid;
  final List<CsvPreviewRow> rows;

  const CsvPreviewResult({
    required this.filename,
    required this.total,
    required this.valid,
    required this.invalid,
    required this.rows,
  });

  factory CsvPreviewResult.fromJson(Map<String, dynamic> json) {
    final data = (json['data'] as Map<String, dynamic>?) ?? json;
    final sum = (data['summary'] as Map<String, dynamic>?) ?? const {};
    final list = (data['rows'] as List<dynamic>?) ?? const [];
    return CsvPreviewResult(
      filename: (data['filename'] ?? 'upload.csv') as String,
      total: (sum['total'] as num?)?.toInt() ?? list.length,
      valid: (sum['valid'] as num?)?.toInt() ?? 0,
      invalid: (sum['invalid'] as num?)?.toInt() ?? 0,
      rows: list.whereType<Map<String, dynamic>>().map(CsvPreviewRow.fromJson).toList(),
    );
  }
}

class CsvImportResult {
  final int imported;
  final int skipped;
  final String targetStatus;
  final List<String> warnings;

  const CsvImportResult({
    required this.imported,
    required this.skipped,
    required this.targetStatus,
    this.warnings = const [],
  });

  factory CsvImportResult.fromJson(Map<String, dynamic> json) {
    final data = (json['data'] as Map<String, dynamic>?) ?? json;
    return CsvImportResult(
      imported: (data['imported'] as num?)?.toInt() ?? 0,
      skipped: (data['skipped'] as num?)?.toInt() ?? 0,
      targetStatus: (data['target_status'] ?? 'pending') as String,
      warnings: ((data['warnings'] as List<dynamic>?) ?? const []).map((e) => e.toString()).toList(),
    );
  }
}

class SellerPricingTier {
  final int id;
  final int minQty;
  final int? maxQty;
  final double priceNpr;
  final double? discountPct;
  final String? label;

  const SellerPricingTier({
    this.id = 0,
    required this.minQty,
    this.maxQty,
    required this.priceNpr,
    this.discountPct,
    this.label,
  });

  factory SellerPricingTier.fromJson(Map<String, dynamic> json) {
    return SellerPricingTier(
      id: (json['id'] as num?)?.toInt() ?? 0,
      minQty: (json['min_qty'] as num?)?.toInt() ?? 1,
      maxQty: (json['max_qty'] as num?)?.toInt(),
      priceNpr: (json['price_npr'] as num?)?.toDouble() ?? 0,
      discountPct: (json['discount_pct'] as num?)?.toDouble(),
      label: json['label'] as String?,
    );
  }

  Map<String, dynamic> toJson() => {
        'min_qty': minQty,
        if (maxQty != null) 'max_qty': maxQty,
        'price_npr': priceNpr,
        if (discountPct != null) 'discount_pct': discountPct,
        if (label != null && label!.isNotEmpty) 'label': label,
      };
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
      itemId: _toInt(json['order_item_id']),
      productId: _toInt(json['product_id']),
      productName: (json['product_name'] ?? '').toString(),
      quantity: _toInt(json['quantity'], 1),
      unitPriceNpr: _toDouble(json['unit_price_npr']),
      totalPriceNpr: _toDouble(json['line_total_npr']),
      sellerEarningNpr: _toDouble(json['seller_earning_npr']),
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

class SellerOrder {
  final int orderId;
  final String orderNo;
  final String? customerName;
  final double totalNpr;
  final String orderStatus;
  final String? paymentStatus;
  final String? courierName;
  final String? trackingCode;
  final String? trackingUrl;
  final String? trackingType;
  final String? deliveryEstimate;
  final DateTime? createdAt;
  final bool delegationEnabled;
  final bool canProcess;
  final String? invoiceUrl;
  final String? labelUrl;
  final List<SellerOrderItem> items;
  final List<OrderTrackingEvent> trackingEvents;

  const SellerOrder({
    required this.orderId,
    required this.orderNo,
    this.customerName,
    required this.totalNpr,
    required this.orderStatus,
    this.paymentStatus,
    this.courierName,
    this.trackingCode,
    this.trackingUrl,
    this.trackingType,
    this.deliveryEstimate,
    this.createdAt,
    this.delegationEnabled = false,
    this.canProcess = false,
    this.invoiceUrl,
    this.labelUrl,
    this.items = const [],
    this.trackingEvents = const [],
  });

  factory SellerOrder.fromJson(Map<String, dynamic> json) {
    final rawItems = (json['items'] as List<dynamic>?) ?? const [];
    final rawEvents = (json['tracking_events'] as List<dynamic>?) ?? const [];
    return SellerOrder(
      orderId: _toInt(json['order_id']),
      orderNo: (json['order_no'] ?? json['order_number'] ?? '').toString(),
      customerName: json['customer_name'] as String?,
      totalNpr: _toDouble(json['total_npr']),
      orderStatus: (json['order_status'] ?? 'pending').toString(),
      paymentStatus: json['payment_status'] as String?,
      courierName: json['courier_name'] as String?,
      trackingCode: (json['tracking_code'] ?? json['tracking_id']) as String?,
      trackingUrl: json['tracking_url'] as String?,
      trackingType: json['tracking_type'] as String?,
      deliveryEstimate: json['delivery_estimate'] as String?,
      createdAt: json['created_at'] != null ? DateTime.tryParse(json['created_at'].toString()) : null,
      delegationEnabled: json['delegation_enabled'] == true || json['delegation_enabled'] == 1,
      canProcess: json['can_process'] == true || json['can_process'] == 1,
      invoiceUrl: json['invoice_url']?.toString(),
      labelUrl: json['label_url']?.toString(),
      items: rawItems.whereType<Map<String, dynamic>>().map(SellerOrderItem.fromJson).toList(),
      trackingEvents: rawEvents.whereType<Map<String, dynamic>>().map(OrderTrackingEvent.fromJson).toList(),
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
