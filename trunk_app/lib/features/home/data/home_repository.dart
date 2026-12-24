import '../../../core/constants/api_endpoints.dart';
import '../../../core/network/api_client.dart';
import '../../products/data/product_models.dart';
import 'home_models.dart';

class HomeRepository {
  final ApiClient _client;

  HomeRepository({ApiClient? client}) : _client = client ?? ApiClient.instance;

  Future<List<Category>> getCategories({bool withChildren = true}) async {
    final res = await _client.get(
      ApiEndpoints.categories,
      query: {'with_children': withChildren ? 1 : 0},
    );
    final root = res.data as Map<String, dynamic>;
    final data = (root['data'] as Map<String, dynamic>?) ?? root;
    final list = (data['categories'] as List<dynamic>?) ?? const [];
    return list.whereType<Map<String, dynamic>>().map(Category.fromJson).toList();
  }

  Future<List<Campaign>> getCampaigns() async {
    final res = await _client.get(ApiEndpoints.campaigns);
    final root = res.data as Map<String, dynamic>;
    final data = (root['data'] as Map<String, dynamic>?) ?? root;
    final list = (data['campaigns'] as List<dynamic>?) ?? const [];
    return list.whereType<Map<String, dynamic>>().map(Campaign.fromJson).toList();
  }

  Future<List<Product>> getFeaturedProducts({int limit = 8}) async {
    final res = await _client.get(
      ApiEndpoints.products,
      query: {'sort': 'newest', 'per_page': limit},
    );
    return ProductListResponse.fromJson(res.data as Map<String, dynamic>).products;
  }
}
