import '../../../core/utils/helpers.dart';

class ProductImage {
  final int? id;
  final String? url;
  final String? thumb;
  final bool isPrimary;

  const ProductImage({
    this.id,
    this.url,
    this.thumb,
    this.isPrimary = false,
  });

  factory ProductImage.fromJson(Map<String, dynamic> json) {
    return ProductImage(
      id: (json['id'] as num?)?.toInt(),
      url: AppHelpers.imageUrl(json['url'] as String? ?? json['path'] as String?),
      thumb: AppHelpers.imageUrl(json['thumb'] as String? ?? json['url'] as String?),
      isPrimary: json['is_primary'] == true || json['is_primary'] == 1,
    );
  }
}

class CampaignDeal {
  final String? campaignName;
  final String? campaignSlug;
  final double? dealPrice;
  final String? endsAt;
  final String? themeColor;

  const CampaignDeal({
    this.campaignName,
    this.campaignSlug,
    this.dealPrice,
    this.endsAt,
    this.themeColor,
  });

  factory CampaignDeal.fromJson(Map<String, dynamic> json) {
    return CampaignDeal(
      campaignName: json['campaign_name'] as String?,
      campaignSlug: json['campaign_slug'] as String?,
      dealPrice: (json['deal_price'] as num?)?.toDouble(),
      endsAt: json['ends_at'] as String?,
      themeColor: json['theme_color'] as String?,
    );
  }
}

class PricingTier {
  final int id;
  final int minQty;
  final int? maxQty;
  final double priceNpr;
  final double? discountPct;
  final String? label;

  const PricingTier({
    this.id = 0,
    required this.minQty,
    this.maxQty,
    required this.priceNpr,
    this.discountPct,
    this.label,
  });

  factory PricingTier.fromJson(Map<String, dynamic> json) {
    return PricingTier(
      id: (json['id'] as num?)?.toInt() ?? 0,
      minQty: (json['min_qty'] as num?)?.toInt() ?? 1,
      maxQty: (json['max_qty'] as num?)?.toInt(),
      priceNpr: (json['price_npr'] as num?)?.toDouble() ?? 0.0,
      discountPct: (json['discount_pct'] as num?)?.toDouble(),
      label: json['label'] as String?,
    );
  }
}

class Product {
  final int productId;
  final String name;
  final String slug;
  final String? sku;
  final double priceNpr;
  final double? mrpNpr;
  final double? offerPriceNpr;
  final double effectivePrice;
  final int stockQty;
  final bool isWholesale;
  final double? wholesalePriceNpr;
  final int? wholesaleMinQty;
  final String? dealTag;
  final String? dealEndsAt;
  final int? categoryId;
  final String? categoryName;
  final String? categorySlug;
  final String? imageUrl;
  final String? thumbUrl;
  final double avgRating;
  final int reviewCount;
  final CampaignDeal? deal;
  final List<ProductImage> images;
  final String? description;
  final String? gender;
  final String? paymentMode;
  final int? vendorId;
  final String? vendorName;
  final String? vendorLogo;
  final String pricingType;
  final List<PricingTier> pricingTiers;

  const Product({
    required this.productId,
    required this.name,
    required this.slug,
    this.sku,
    required this.priceNpr,
    this.mrpNpr,
    this.offerPriceNpr,
    required this.effectivePrice,
    required this.stockQty,
    this.isWholesale = false,
    this.wholesalePriceNpr,
    this.wholesaleMinQty,
    this.dealTag,
    this.dealEndsAt,
    this.categoryId,
    this.categoryName,
    this.categorySlug,
    this.imageUrl,
    this.thumbUrl,
    this.avgRating = 0.0,
    this.reviewCount = 0,
    this.deal,
    this.images = const [],
    this.description,
    this.gender,
    this.paymentMode,
    this.vendorId,
    this.vendorName,
    this.vendorLogo,
    this.pricingType = 'fixed',
    this.pricingTiers = const [],
  });

  double effectivePriceForQty(int qty) {
    if (deal?.dealPrice != null) return effectivePrice;
    double best = effectivePrice;
    for (final t in pricingTiers) {
      if (qty >= t.minQty && (t.maxQty == null || qty <= t.maxQty!)) {
        if (t.priceNpr > 0 && t.priceNpr < best) {
          best = t.priceNpr;
        }
      }
    }
    return best;
  }

  factory Product.fromJson(Map<String, dynamic> json) {
    final cat = json['category'] is Map<String, dynamic>
        ? json['category'] as Map<String, dynamic>
        : const <String, dynamic>{};

    final rawImages = (json['images'] as List<dynamic>?) ?? const [];
    final parsedImages = rawImages
        .whereType<Map<String, dynamic>>()
        .map(ProductImage.fromJson)
        .toList();

    final primary = parsedImages.isNotEmpty
        ? parsedImages.firstWhere((e) => e.isPrimary, orElse: () => parsedImages.first)
        : null;

    final price = (json['price_npr'] as num?)?.toDouble() ?? 0.0;
    final eff = (json['effective_price'] as num?)?.toDouble() ?? price;

    return Product(
      productId: (json['id'] as num?)?.toInt() ?? (json['product_id'] as num?)?.toInt() ?? 0,
      name: (json['name'] ?? '') as String,
      slug: (json['slug'] ?? '') as String,
      sku: json['sku'] as String?,
      priceNpr: price,
      mrpNpr: (json['mrp_npr'] as num?)?.toDouble(),
      offerPriceNpr: (json['offer_price_npr'] as num?)?.toDouble(),
      effectivePrice: eff,
      stockQty: (json['stock_qty'] as num?)?.toInt() ?? 0,
      isWholesale: json['is_wholesale'] == true || json['is_wholesale'] == 1,
      wholesalePriceNpr: (json['wholesale_price_npr'] as num?)?.toDouble(),
      wholesaleMinQty: (json['wholesale_min_qty'] as num?)?.toInt(),
      dealTag: json['deal_tag'] as String?,
      dealEndsAt: json['deal_ends_at'] as String?,
      categoryId: (cat['id'] as num?)?.toInt() ?? (json['category_id'] as num?)?.toInt(),
      categoryName: (cat['name'] as String?) ?? (json['category_name'] as String?),
      categorySlug: (cat['slug'] as String?) ?? (json['category_slug'] as String?),
      imageUrl: primary?.url ?? AppHelpers.imageUrl(json['image_url'] as String?),
      thumbUrl: primary?.thumb ?? AppHelpers.imageUrl(json['thumb_url'] as String?),
      avgRating: (json['avg_rating'] as num?)?.toDouble() ?? 0.0,
      reviewCount: (json['review_count'] as num?)?.toInt() ?? 0,
      deal: json['deal'] is Map<String, dynamic>
          ? CampaignDeal.fromJson(json['deal'] as Map<String, dynamic>)
          : null,
      images: parsedImages,
      description: json['description'] as String?,
      gender: json['gender'] as String?,
      paymentMode: json['payment_mode'] as String?,
      vendorId: json['vendor_id'] is num
          ? (json['vendor_id'] as num).toInt()
          : int.tryParse(json['vendor_id']?.toString() ?? ''),
      vendorName: json['vendor_name'] as String?,
      vendorLogo: AppHelpers.imageUrl(json['vendor_logo'] as String?),
      pricingType: (json['pricing_type'] ?? 'fixed') as String,
      pricingTiers: ((json['pricing_tiers'] as List<dynamic>?) ?? const [])
          .whereType<Map<String, dynamic>>()
          .map(PricingTier.fromJson)
          .toList(),
    );
  }
}

class ProductListResponse {
  final List<Product> products;
  final int total;
  final int pages;
  final int page;
  final int perPage;

  const ProductListResponse({
    required this.products,
    required this.total,
    required this.pages,
    required this.page,
    required this.perPage,
  });

  factory ProductListResponse.fromJson(Map<String, dynamic> json) {
    final data = (json['data'] as Map<String, dynamic>?) ?? json;
    final pag = (data['pagination'] as Map<String, dynamic>?) ?? const <String, dynamic>{};
    final list = (data['products'] as List<dynamic>?) ?? const [];

    return ProductListResponse(
      products: list.whereType<Map<String, dynamic>>().map(Product.fromJson).toList(),
      total: (pag['total'] as num?)?.toInt() ?? list.length,
      pages: (pag['pages'] as num?)?.toInt() ?? 1,
      page: (pag['page'] as num?)?.toInt() ?? 1,
      perPage: (pag['per_page'] as num?)?.toInt() ?? 24,
    );
  }
}
