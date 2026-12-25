import '../../../core/constants/api_endpoints.dart';
import '../../../core/network/api_client.dart';
import 'product_models.dart';
import 'review_models.dart';

class ProductRepository {
  final ApiClient _client;

  ProductRepository({ApiClient? client}) : _client = client ?? ApiClient.instance;

  Future<ProductListResponse> getProducts({
    String? category,
    String? q,
    String? gender,
    double? minPrice,
    double? maxPrice,
    bool onSale = false,
    String sort = 'newest',
    int page = 1,
    int perPage = 24,
  }) async {
    final hasOtherFilters = (q != null && q.isNotEmpty) ||
        (gender != null && gender.isNotEmpty) ||
        minPrice != null ||
        maxPrice != null ||
        onSale;

    if (category != null && category.isNotEmpty && !hasOtherFilters) {
      final res = await _client.get(
        ApiEndpoints.categoryDetail(category),
        query: {'sort': sort, 'page': page, 'per_page': perPage},
      );
      return ProductListResponse.fromJson(res.data as Map<String, dynamic>);
    }

    final query = <String, dynamic>{
      'sort': sort,
      'page': page,
      'per_page': perPage,
    };
    if (category != null && category.isNotEmpty) query['category'] = category;
    if (q != null && q.isNotEmpty) query['q'] = q;
    if (gender != null && gender.isNotEmpty) query['gender'] = gender;
    if (minPrice != null) query['min_price'] = minPrice;
    if (maxPrice != null) query['max_price'] = maxPrice;
    if (onSale) query['on_sale'] = 1;

    final res = await _client.get(ApiEndpoints.products, query: query);
    return ProductListResponse.fromJson(res.data as Map<String, dynamic>);
  }

  Future<ProductDetail> getProductDetail(String slug) async {
    final res = await _client.get(ApiEndpoints.productDetail(slug));
    return ProductDetail.fromJson(res.data as Map<String, dynamic>);
  }

  Future<ReviewListResponse> getProductReviews(
    int productId, {
    int page = 1,
    int perPage = 10,
  }) async {
    final res = await _client.get(
      ApiEndpoints.productReviews(productId),
      query: {'page': page, 'per_page': perPage},
    );
    return ReviewListResponse.fromJson(res.data as Map<String, dynamic>);
  }

  Future<bool> submitReview(
    int productId, {
    required int rating,
    String? title,
    required String review,
  }) async {
    final res = await _client.post(
      ApiEndpoints.productSubmitReview(productId),
      data: {
        'rating': rating,
        if (title != null && title.trim().isNotEmpty) 'title': title.trim(),
        'review': review.trim(),
      },
    );
    return res.statusCode == 201 || (res.data is Map && res.data['ok'] == true);
  }

  Future<CampaignDetail> getCampaignDetail(String slug) async {
    final res = await _client.get(ApiEndpoints.campaignDetail(slug));
    return CampaignDetail.fromJson(res.data as Map<String, dynamic>);
  }
}
