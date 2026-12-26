import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import '../../../../core/constants/api_endpoints.dart';
import '../../../../core/constants/app_colors.dart';
import '../../../../core/constants/app_sizes.dart';
import '../../../../core/network/api_client.dart';
import '../../../../core/utils/helpers.dart';
import '../../../../shared/widgets/empty_state.dart';
import '../../../../shared/widgets/error_state.dart';
import '../../../../shared/widgets/loading_indicator.dart';
import '../../../../shared/widgets/star_rating.dart';
import '../../../home/presentation/widgets/product_card.dart';
import '../../data/product_models.dart';

class SellerStoreScreen extends StatefulWidget {
  final int vendorId;

  const SellerStoreScreen({super.key, required this.vendorId});

  @override
  State<SellerStoreScreen> createState() => _SellerStoreScreenState();
}

class _SellerStoreScreenState extends State<SellerStoreScreen> {
  bool _loading = true;
  String? _error;
  Map<String, dynamic> _seller = const {};
  List<Product> _products = const [];

  @override
  void initState() {
    super.initState();
    _loadStore();
  }

  Future<void> _loadStore() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final res = await ApiClient.instance.get(ApiEndpoints.sellerStore(widget.vendorId));
      final data = (res.data as Map<String, dynamic>?)?['data'] as Map<String, dynamic>? ?? {};
      final seller = (data['seller'] as Map<String, dynamic>?) ?? {};
      final rawProds = (data['products'] as List<dynamic>?) ?? const [];
      if (!mounted) return;
      setState(() {
        _seller = seller;
        _products = rawProds.whereType<Map<String, dynamic>>().map(Product.fromJson).toList();
        _loading = false;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _error = e.toString();
        _loading = false;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final shopName = (_seller['shop_name'] ?? 'Seller Store').toString();
    final logoUrl = AppHelpers.imageUrl(_seller['logo_url'] as String?);
    final bannerUrl = AppHelpers.imageUrl(_seller['banner_url'] as String?);
    final isVerified = _seller['is_verified'] == true || _seller['is_verified'] == 1;
    final avgRating = double.tryParse(_seller['avg_rating']?.toString() ?? '') ?? 0.0;
    final reviewCount = int.tryParse(_seller['review_count']?.toString() ?? '') ?? 0;
    final productCount = int.tryParse(_seller['product_count']?.toString() ?? '') ?? _products.length;
    final city = (_seller['city'] ?? '').toString();
    final province = (_seller['province'] ?? '').toString();
    final desc = (_seller['short_description'] ?? '').toString();

    return Scaffold(
      appBar: AppBar(
        title: Text(shopName),
        actions: [
          IconButton(
            icon: const Icon(Icons.chat_bubble_outline),
            tooltip: 'Chat with Seller',
            onPressed: () => context.push('/seller-store/${widget.vendorId}/chat'),
          ),
        ],
      ),
      body: _loading
          ? const LoadingIndicator()
          : _error != null
              ? ErrorState(message: _error!, onRetry: _loadStore)
              : RefreshIndicator(
                  onRefresh: _loadStore,
                  child: CustomScrollView(
                    slivers: [
                      SliverToBoxAdapter(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            // Store Banner + Profile Header
                            Stack(
                              clipBehavior: Clip.none,
                              children: [
                                Container(
                                  height: 130,
                                  width: double.infinity,
                                  decoration: BoxDecoration(
                                    gradient: const LinearGradient(
                                      colors: [Color(0xFF0F3D5E), AppColors.primary],
                                      begin: Alignment.topLeft,
                                      end: Alignment.bottomRight,
                                    ),
                                    image: bannerUrl != null
                                        ? DecorationImage(
                                            image: CachedNetworkImageProvider(bannerUrl),
                                            fit: BoxFit.cover,
                                          )
                                        : null,
                                  ),
                                ),
                                Positioned(
                                  bottom: -28,
                                  left: 16,
                                  child: Container(
                                    width: 68,
                                    height: 68,
                                    decoration: BoxDecoration(
                                      color: Colors.white,
                                      borderRadius: BorderRadius.circular(16),
                                      border: Border.all(color: Colors.white, width: 3),
                                      boxShadow: [
                                        BoxShadow(
                                          color: Colors.black.withOpacity(0.1),
                                          blurRadius: 10,
                                          offset: const Offset(0, 4),
                                        ),
                                      ],
                                    ),
                                    child: ClipRRect(
                                      borderRadius: BorderRadius.circular(13),
                                      child: logoUrl != null
                                          ? CachedNetworkImage(imageUrl: logoUrl, fit: BoxFit.cover)
                                          : const Icon(Icons.storefront, size: 32, color: AppColors.primary),
                                    ),
                                  ),
                                ),
                              ],
                            ),
                            const SizedBox(height: 38),
                            Padding(
                              padding: const EdgeInsets.symmetric(horizontal: AppSizes.lg),
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Row(
                                    children: [
                                      Expanded(
                                        child: Text(
                                          shopName,
                                          style: const TextStyle(
                                            fontSize: 20,
                                            fontWeight: FontWeight.w800,
                                            color: AppColors.textPrimary,
                                          ),
                                        ),
                                      ),
                                      if (isVerified)
                                        Container(
                                          padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                                          decoration: BoxDecoration(
                                            color: AppColors.success.withOpacity(0.12),
                                            borderRadius: BorderRadius.circular(99),
                                          ),
                                          child: const Row(
                                            mainAxisSize: MainAxisSize.min,
                                            children: [
                                              Icon(Icons.verified, size: 14, color: AppColors.success),
                                              SizedBox(width: 4),
                                              Text(
                                                'Verified Seller',
                                                style: TextStyle(
                                                  fontSize: 11,
                                                  fontWeight: FontWeight.w700,
                                                  color: AppColors.success,
                                                ),
                                              ),
                                            ],
                                          ),
                                        ),
                                    ],
                                  ),
                                  const SizedBox(height: 6),
                                  Row(
                                    children: [
                                      StarRating(rating: avgRating, reviewCount: reviewCount),
                                      const SizedBox(width: 12),
                                      Text(
                                        '$productCount Products',
                                        style: const TextStyle(
                                          fontSize: 12,
                                          fontWeight: FontWeight.w600,
                                          color: AppColors.textSecondary,
                                        ),
                                      ),
                                      if (city.isNotEmpty || province.isNotEmpty) ...[
                                        const SizedBox(width: 12),
                                        const Icon(Icons.location_on_outlined, size: 14, color: AppColors.textMuted),
                                        const SizedBox(width: 2),
                                        Flexible(
                                          child: Text(
                                            [city, province].where((s) => s.isNotEmpty).join(', '),
                                            style: const TextStyle(fontSize: 12, color: AppColors.textMuted),
                                            overflow: TextOverflow.ellipsis,
                                          ),
                                        ),
                                      ],
                                    ],
                                  ),
                                  if (desc.isNotEmpty) ...[
                                    const SizedBox(height: 10),
                                    Text(
                                      desc,
                                      style: const TextStyle(fontSize: 13, color: AppColors.textSecondary, height: 1.4),
                                    ),
                                  ],
                                  const SizedBox(height: 14),
                                  SizedBox(
                                    width: double.infinity,
                                    child: ElevatedButton.icon(
                                      onPressed: () => context.push('/seller-store/${widget.vendorId}/chat'),
                                      icon: const Icon(Icons.chat_bubble_outline, size: 18),
                                      label: const Text('Chat with Seller'),
                                      style: ElevatedButton.styleFrom(
                                        backgroundColor: AppColors.primary,
                                        foregroundColor: Colors.white,
                                        padding: const EdgeInsets.symmetric(vertical: 12),
                                        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
                                      ),
                                    ),
                                  ),
                                  const SizedBox(height: 18),
                                  const Text(
                                    'Store Products',
                                    style: TextStyle(fontSize: 16, fontWeight: FontWeight.w800),
                                  ),
                                  const SizedBox(height: 10),
                                ],
                              ),
                            ),
                          ],
                        ),
                      ),
                      if (_products.isEmpty)
                        const SliverFillRemaining(
                          hasScrollBody: false,
                          child: EmptyState(
                            icon: Icons.inventory_2_outlined,
                            title: 'No products listed',
                            subtitle: 'This store has no active products yet.',
                          ),
                        )
                      else
                        SliverPadding(
                          padding: const EdgeInsets.fromLTRB(AppSizes.lg, 0, AppSizes.lg, 24),
                          sliver: SliverGrid(
                            gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
                              crossAxisCount: 2,
                              mainAxisSpacing: 12,
                              crossAxisSpacing: 12,
                              mainAxisExtent: 298,
                            ),
                            delegate: SliverChildBuilderDelegate(
                              (context, i) {
                                final p = _products[i];
                                return ProductCard(product: p);
                              },
                              childCount: _products.length,
                            ),
                          ),
                        ),
                    ],
                  ),
                ),
    );
  }
}
