import '../../../core/utils/helpers.dart';
import '../../products/data/product_models.dart';

class Category {
  final int categoryId;
  final String name;
  final String slug;
  final String? iconPath;
  final String? iconUrl;
  final int? parentId;
  final String categoryType;
  final bool isSeasonal;
  final String? seasonTag;
  final int childCount;
  final int productCount;
  final List<Category> children;

  const Category({
    required this.categoryId,
    required this.name,
    required this.slug,
    this.iconPath,
    this.iconUrl,
    this.parentId,
    this.categoryType = 'both',
    this.isSeasonal = false,
    this.seasonTag,
    this.childCount = 0,
    this.productCount = 0,
    this.children = const [],
  });

  factory Category.fromJson(Map<String, dynamic> json) {
    final rawChildren = (json['children'] as List<dynamic>?) ?? const [];
    return Category(
      categoryId: (json['id'] as num?)?.toInt() ?? (json['category_id'] as num?)?.toInt() ?? 0,
      name: (json['name'] ?? '') as String,
      slug: (json['slug'] ?? '') as String,
      iconPath: json['icon_path'] as String?,
      iconUrl: AppHelpers.imageUrl((json['icon_url'] ?? json['icon_path']) as String?),
      parentId: (json['parent_id'] as num?)?.toInt(),
      categoryType: (json['category_type'] ?? 'both') as String,
      isSeasonal: json['is_seasonal'] == true || json['is_seasonal'] == 1,
      seasonTag: json['season_tag'] as String?,
      childCount: (json['child_count'] as num?)?.toInt() ?? 0,
      productCount: (json['product_count'] as num?)?.toInt() ?? 0,
      children: rawChildren.whereType<Map<String, dynamic>>().map(Category.fromJson).toList(),
    );
  }
}

class Campaign {
  final int id;
  final String name;
  final String slug;
  final String seasonTag;
  final String? description;
  final String? bannerUrl;
  final String? videoUrl;
  final DateTime? startAt;
  final DateTime? endAt;
  final String themeColor;
  final int dealCount;
  final String endsInText;

  const Campaign({
    required this.id,
    required this.name,
    required this.slug,
    required this.seasonTag,
    this.description,
    this.bannerUrl,
    this.videoUrl,
    this.startAt,
    this.endAt,
    this.themeColor = '#2563EB',
    this.dealCount = 0,
    this.endsInText = '',
  });

  factory Campaign.fromJson(Map<String, dynamic> json) {
    return Campaign(
      id: (json['id'] as num?)?.toInt() ?? 0,
      name: (json['name'] ?? '') as String,
      slug: (json['slug'] ?? '') as String,
      seasonTag: (json['season_tag'] ?? '') as String,
      description: json['description'] as String?,
      bannerUrl: AppHelpers.imageUrl(json['banner_url'] as String?),
      videoUrl: AppHelpers.imageUrl(json['video_url'] as String?),
      startAt: json['start_at'] != null ? DateTime.tryParse(json['start_at'].toString()) : null,
      endAt: json['end_at'] != null ? DateTime.tryParse(json['end_at'].toString()) : null,
      themeColor: (json['theme_color'] ?? '#2563EB') as String,
      dealCount: (json['deal_count'] as num?)?.toInt() ?? 0,
      endsInText: (json['ends_in_text'] ?? '') as String,
    );
  }
}

class HomeData {
  final List<Campaign> campaigns;
  final List<Category> categories;
  final List<Product> featuredProducts;

  const HomeData({
    required this.campaigns,
    required this.categories,
    required this.featuredProducts,
  });
}
