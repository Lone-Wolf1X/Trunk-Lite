import '../../home/data/home_models.dart';
import 'product_models.dart';

class Review {
  final int id;
  final String customerName;
  final int rating;
  final String? title;
  final String review;
  final DateTime? createdAt;

  const Review({
    required this.id,
    required this.customerName,
    required this.rating,
    this.title,
    required this.review,
    this.createdAt,
  });

  factory Review.fromJson(Map<String, dynamic> json) {
    return Review(
      id: (json['id'] as num?)?.toInt() ?? (json['review_id'] as num?)?.toInt() ?? 0,
      customerName: (json['customer_name'] ?? 'Customer') as String,
      rating: (json['rating'] as num?)?.toInt() ?? 5,
      title: json['title'] as String?,
      review: (json['review'] ?? '') as String,
      createdAt: json['created_at'] != null ? DateTime.tryParse(json['created_at'].toString()) : null,
    );
  }
}

class ReviewListResponse {
  final List<Review> reviews;
  final int total;
  final int pages;
  final int page;
  final int perPage;
  final double avgRating;

  const ReviewListResponse({
    required this.reviews,
    required this.total,
    required this.pages,
    required this.page,
    required this.perPage,
    required this.avgRating,
  });

  factory ReviewListResponse.fromJson(Map<String, dynamic> json) {
    final data = (json['data'] as Map<String, dynamic>?) ?? json;
    final pag = (data['pagination'] as Map<String, dynamic>?) ?? const <String, dynamic>{};
    final list = (data['reviews'] as List<dynamic>?) ?? const [];
    return ReviewListResponse(
      reviews: list.whereType<Map<String, dynamic>>().map(Review.fromJson).toList(),
      total: (pag['total'] as num?)?.toInt() ?? list.length,
      pages: (pag['pages'] as num?)?.toInt() ?? 1,
      page: (pag['page'] as num?)?.toInt() ?? 1,
      perPage: (pag['per_page'] as num?)?.toInt() ?? 10,
      avgRating: (data['avg_rating'] as num?)?.toDouble() ?? 0.0,
    );
  }
}

class ProductDetail {
  final Product product;
  final List<ProductImage> images;
  final List<Review> reviews;
  final double avgRating;
  final int reviewCount;
  final List<Product> related;

  const ProductDetail({
    required this.product,
    required this.images,
    required this.reviews,
    required this.avgRating,
    required this.reviewCount,
    required this.related,
  });

  factory ProductDetail.fromJson(Map<String, dynamic> json) {
    final data = (json['data'] as Map<String, dynamic>?) ?? json;
    final prodMap = (data['product'] as Map<String, dynamic>?) ?? const <String, dynamic>{};
    final rawImgs = (data['images'] as List<dynamic>?) ?? const [];
    final rawRevs = (data['reviews'] as List<dynamic>?) ?? const [];
    final rawRel = (data['related'] as List<dynamic>?) ?? const [];

    return ProductDetail(
      product: Product.fromJson(prodMap),
      images: rawImgs.whereType<Map<String, dynamic>>().map(ProductImage.fromJson).toList(),
      reviews: rawRevs.whereType<Map<String, dynamic>>().map(Review.fromJson).toList(),
      avgRating: (data['avg_rating'] as num?)?.toDouble() ?? 0.0,
      reviewCount: (data['review_count'] as num?)?.toInt() ?? 0,
      related: rawRel.whereType<Map<String, dynamic>>().map(Product.fromJson).toList(),
    );
  }
}

class CampaignDetail {
  final Campaign campaign;
  final List<Product> products;
  final int total;

  const CampaignDetail({
    required this.campaign,
    required this.products,
    required this.total,
  });

  factory CampaignDetail.fromJson(Map<String, dynamic> json) {
    final data = (json['data'] as Map<String, dynamic>?) ?? json;
    final campMap = (data['campaign'] as Map<String, dynamic>?) ?? const <String, dynamic>{};
    final rawProds = (data['products'] as List<dynamic>?) ?? const [];
    return CampaignDetail(
      campaign: Campaign.fromJson(campMap),
      products: rawProds.whereType<Map<String, dynamic>>().map(Product.fromJson).toList(),
      total: (data['total'] as num?)?.toInt() ?? rawProds.length,
    );
  }
}
