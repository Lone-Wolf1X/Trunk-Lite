import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:go_router/go_router.dart';
import 'package:provider/provider.dart';
import '../../../../core/constants/app_colors.dart';
import '../../../../core/constants/app_sizes.dart';
import '../../../../core/utils/formatters.dart';
import '../../../../core/utils/helpers.dart';
import '../../../../shared/widgets/app_button.dart';
import '../../../../shared/widgets/error_state.dart';
import '../../../../shared/widgets/loading_indicator.dart';
import '../../../../shared/widgets/price_text.dart';
import '../../../../shared/widgets/star_rating.dart';
import '../../../auth/presentation/providers/auth_provider.dart';
import '../../../cart/presentation/providers/cart_provider.dart';
import '../../../home/presentation/widgets/product_card.dart';
import '../../../wishlist/presentation/providers/wishlist_provider.dart';
import '../providers/product_detail_provider.dart';
import '../widgets/review_section.dart';

class ProductDetailScreen extends StatefulWidget {
  final String slug;

  const ProductDetailScreen({super.key, required this.slug});

  @override
  State<ProductDetailScreen> createState() => _ProductDetailScreenState();
}

class _ProductDetailScreenState extends State<ProductDetailScreen> {
  final PageController _pageCtrl = PageController();
  int _imgIndex = 0;
  int _qty = 1;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) {
        context.read<ProductDetailProvider>().loadDetail(widget.slug);
      }
    });
  }

  @override
  void dispose() {
    _pageCtrl.dispose();
    super.dispose();
  }

  void _openZoom(String url) {
    showDialog<void>(
      context: context,
      builder: (ctx) => Dialog(
        backgroundColor: Colors.black,
        insetPadding: EdgeInsets.zero,
        child: Stack(
          children: [
            InteractiveViewer(
              minScale: 0.8,
              maxScale: 4.0,
              child: Center(
                child: CachedNetworkImage(imageUrl: url, fit: BoxFit.contain),
              ),
            ),
            Positioned(
              top: 32,
              right: 16,
              child: IconButton(
                icon: const Icon(Icons.close, color: Colors.white, size: 28),
                onPressed: () => Navigator.of(ctx).pop(),
              ),
            ),
          ],
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        actions: [
          Consumer2<ProductDetailProvider, WishlistProvider>(
            builder: (context, det, wish, _) {
              final pid = det.detail?.product.productId;
              final inWish = pid != null && wish.isInWishlist(pid);
              return IconButton(
                icon: Icon(
                  inWish ? Icons.favorite : Icons.favorite_border,
                  color: inWish ? AppColors.danger : null,
                ),
                onPressed: pid == null
                    ? null
                    : () async {
                        if (!context.read<AuthProvider>().isAuthenticated) {
                          context.push('/login');
                          return;
                        }
                        final err = await wish.toggle(pid);
                        if (!context.mounted) return;
                        if (err != null) {
                          AppHelpers.showSnackBar(context, err, isError: true);
                        } else {
                          AppHelpers.showSnackBar(
                            context,
                            inWish ? 'Removed from wishlist.' : 'Added to wishlist.',
                          );
                        }
                      },
              );
            },
          ),
          IconButton(
            icon: const Icon(Icons.share_outlined),
            onPressed: () {
              Clipboard.setData(ClipboardData(text: widget.slug));
              AppHelpers.showSnackBar(context, 'Product link copied.');
            },
          ),
        ],
      ),
      body: Consumer<ProductDetailProvider>(
        builder: (context, provider, _) {
          if (provider.isLoading) {
            return const LoadingIndicator();
          }
          if (provider.error != null || provider.detail == null) {
            return ErrorState(
              message: provider.error ?? 'Product not found.',
              onRetry: () => provider.loadDetail(widget.slug),
            );
          }

          final d = provider.detail!;
          final p = d.product;
          final imgs = d.images;
          final comparePrice = p.mrpNpr ?? p.priceNpr;
          final maxQty = p.stockQty > 0 ? p.stockQty : 1;

          return CustomScrollView(
            slivers: [
              SliverToBoxAdapter(
                child: SizedBox(
                  height: 320,
                  child: Stack(
                    children: [
                      if (imgs.isNotEmpty)
                        PageView.builder(
                          controller: _pageCtrl,
                          itemCount: imgs.length,
                          onPageChanged: (i) => setState(() => _imgIndex = i),
                          itemBuilder: (_, i) {
                            final url = imgs[i].url;
                            if (url == null) return AppHelpers.networkImagePlaceholder(size: 64);
                            return GestureDetector(
                              onTap: () => _openZoom(url),
                              child: CachedNetworkImage(
                                imageUrl: url,
                                fit: BoxFit.cover,
                                placeholder: (_, __) => AppHelpers.networkImagePlaceholder(size: 64),
                                errorWidget: (_, __, ___) => AppHelpers.networkImagePlaceholder(size: 64),
                              ),
                            );
                          },
                        )
                      else
                        AppHelpers.networkImagePlaceholder(size: 64),
                      if (imgs.length > 1)
                        Positioned(
                          bottom: 12,
                          left: 0,
                          right: 0,
                          child: Row(
                            mainAxisAlignment: MainAxisAlignment.center,
                            children: List.generate(imgs.length, (i) {
                              final active = i == _imgIndex;
                              return Container(
                                width: active ? 18 : 7,
                                height: 7,
                                margin: const EdgeInsets.symmetric(horizontal: 3),
                                decoration: BoxDecoration(
                                  color: active ? AppColors.primary : Colors.white.withOpacity(0.8),
                                  borderRadius: BorderRadius.circular(AppSizes.radiusFull),
                                ),
                              );
                            }),
                          ),
                        ),
                    ],
                  ),
                ),
              ),
              SliverToBoxAdapter(
                child: Padding(
                  padding: const EdgeInsets.all(AppSizes.lg),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      if (p.categoryName != null)
                        Container(
                          padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                          decoration: BoxDecoration(
                            color: AppColors.primary.withOpacity(0.1),
                            borderRadius: BorderRadius.circular(AppSizes.radiusSm),
                          ),
                          child: Text(
                            p.categoryName!,
                            style: const TextStyle(
                              color: AppColors.primary,
                              fontSize: AppSizes.fontXs,
                              fontWeight: FontWeight.w600,
                            ),
                          ),
                        ),
                      const SizedBox(height: AppSizes.sm),
                      Text(
                        p.name,
                        style: const TextStyle(fontSize: AppSizes.fontXl, fontWeight: FontWeight.w700),
                      ),
                      const SizedBox(height: AppSizes.xs),
                      StarRating(rating: d.avgRating, reviewCount: d.reviewCount, size: 18),
                      const SizedBox(height: AppSizes.md),
                      PriceText(
                        effectivePrice: p.effectivePriceForQty(_qty),
                        mrpPrice: comparePrice > p.effectivePriceForQty(_qty) ? comparePrice : null,
                        fontSize: AppSizes.fontXl,
                      ),
                      if (p.pricingTiers.isNotEmpty) ...[
                        const SizedBox(height: AppSizes.md),
                        Container(
                          width: double.infinity,
                          padding: const EdgeInsets.all(AppSizes.md),
                          decoration: BoxDecoration(
                            color: AppColors.primary.withOpacity(0.06),
                            borderRadius: BorderRadius.circular(AppSizes.radiusMd),
                            border: Border.all(color: AppColors.primary.withOpacity(0.2)),
                          ),
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              const Text(
                                'Quantity Tier Pricing',
                                style: TextStyle(fontWeight: FontWeight.w700, fontSize: AppSizes.fontSm),
                              ),
                              const SizedBox(height: AppSizes.xs),
                              Wrap(
                                spacing: AppSizes.sm,
                                runSpacing: AppSizes.xs,
                                children: p.pricingTiers.map((tier) {
                                  final isActive = _qty >= tier.minQty &&
                                      (tier.maxQty == null || _qty <= tier.maxQty!);
                                  final qtyText = tier.maxQty != null
                                      ? '${tier.minQty}-${tier.maxQty}'
                                      : '${tier.minQty}+';
                                  final label = tier.label != null && tier.label!.isNotEmpty
                                      ? '${tier.label} ($qtyText)'
                                      : 'Buy $qtyText';
                                  return Container(
                                    padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
                                    decoration: BoxDecoration(
                                      color: isActive ? AppColors.primary : Colors.white,
                                      borderRadius: BorderRadius.circular(AppSizes.radiusSm),
                                      border: Border.all(
                                        color: isActive ? AppColors.primary : AppColors.border,
                                      ),
                                    ),
                                    child: Text(
                                      '$label: ${Formatters.formatPrice(tier.priceNpr)}/ea',
                                      style: TextStyle(
                                        fontSize: AppSizes.fontXs,
                                        fontWeight: FontWeight.w600,
                                        color: isActive ? Colors.white : AppColors.textPrimary,
                                      ),
                                    ),
                                  );
                                }).toList(),
                              ),
                            ],
                          ),
                        ),
                      ],
                      if (p.deal != null && p.deal!.campaignName != null) ...[
                        const SizedBox(height: AppSizes.sm),
                        Container(
                          padding: const EdgeInsets.all(AppSizes.sm),
                          decoration: BoxDecoration(
                            color: AppColors.dangerLight,
                            borderRadius: BorderRadius.circular(AppSizes.radiusSm),
                          ),
                          child: Text(
                            '🔥 ${p.deal!.campaignName} Deal Active',
                            style: const TextStyle(color: AppColors.danger, fontWeight: FontWeight.w600),
                          ),
                        ),
                      ],
                      if (p.isWholesale && p.wholesalePriceNpr != null && p.wholesaleMinQty != null) ...[
                        const SizedBox(height: AppSizes.sm),
                        Container(
                          padding: const EdgeInsets.all(AppSizes.md),
                          decoration: BoxDecoration(
                            color: AppColors.successLight,
                            borderRadius: BorderRadius.circular(AppSizes.radiusSm),
                          ),
                          child: Text(
                            'Wholesale: Buy ${p.wholesaleMinQty}+ at ${Formatters.formatPrice(p.wholesalePriceNpr!)}/unit',
                            style: const TextStyle(color: AppColors.success, fontWeight: FontWeight.w600),
                          ),
                        ),
                      ],
                      const SizedBox(height: AppSizes.md),
                      Row(
                        children: [
                          Icon(
                            p.stockQty > 0 ? Icons.check_circle_outline : Icons.cancel_outlined,
                            size: 18,
                            color: p.stockQty == 0
                                ? AppColors.danger
                                : (p.stockQty <= 5 ? AppColors.warning : AppColors.success),
                          ),
                          const SizedBox(width: 6),
                          Text(
                            p.stockQty == 0
                                ? 'Out of Stock'
                                : (p.stockQty <= 5 ? 'Only ${p.stockQty} left!' : 'In Stock (${p.stockQty})'),
                            style: TextStyle(
                              fontWeight: FontWeight.w600,
                              color: p.stockQty == 0
                                  ? AppColors.danger
                                  : (p.stockQty <= 5 ? AppColors.warning : AppColors.success),
                            ),
                          ),
                          const Spacer(),
                          Text(
                            'Sold by: ${p.vendorName ?? 'TRUNK Official'}',
                            style: const TextStyle(fontSize: AppSizes.fontXs, color: AppColors.textSecondary),
                          ),
                        ],
                      ),
                      const SizedBox(height: AppSizes.md),
                      Row(
                        children: [
                          const Text('Quantity:', style: TextStyle(fontWeight: FontWeight.w600)),
                          const SizedBox(width: AppSizes.md),
                          IconButton(
                            onPressed: _qty > 1 ? () => setState(() => _qty--) : null,
                            icon: const Icon(Icons.remove_circle_outline),
                          ),
                          Text('$_qty', style: const TextStyle(fontSize: AppSizes.fontMd, fontWeight: FontWeight.w700)),
                          IconButton(
                            onPressed: _qty < maxQty ? () => setState(() => _qty++) : null,
                            icon: const Icon(Icons.add_circle_outline),
                          ),
                        ],
                      ),
                      const SizedBox(height: AppSizes.md),
                      // Delivery & Return Trust Badges
                      Container(
                        padding: const EdgeInsets.all(12),
                        decoration: BoxDecoration(
                          color: Colors.white,
                          borderRadius: BorderRadius.circular(12),
                          border: Border.all(color: AppColors.border),
                        ),
                        child: const Row(
                          mainAxisAlignment: MainAxisAlignment.spaceAround,
                          children: [
                            Column(
                              children: [
                                Icon(Icons.local_shipping_outlined, size: 20, color: AppColors.primary),
                                SizedBox(height: 4),
                                Text('1-5 Days', style: TextStyle(fontSize: 11, fontWeight: FontWeight.w700)),
                                Text('All Nepal', style: TextStyle(fontSize: 10, color: AppColors.textMuted)),
                              ],
                            ),
                            Column(
                              children: [
                                Icon(Icons.qr_code_2, size: 20, color: AppColors.success),
                                SizedBox(height: 4),
                                Text('COD / QR', style: TextStyle(fontSize: 11, fontWeight: FontWeight.w700)),
                                Text('Safe Pay', style: TextStyle(fontSize: 10, color: AppColors.textMuted)),
                              ],
                            ),
                            Column(
                              children: [
                                Icon(Icons.verified_user_outlined, size: 20, color: AppColors.warning),
                                SizedBox(height: 4),
                                Text('7-Day Return', style: TextStyle(fontSize: 11, fontWeight: FontWeight.w700)),
                                Text('Damaged*', style: TextStyle(fontSize: 10, color: AppColors.textMuted)),
                              ],
                            ),
                          ],
                        ),
                      ),
                      const SizedBox(height: AppSizes.md),
                      // Clickable Verified Seller Storefront Card
                      Container(
                        padding: const EdgeInsets.all(12),
                        decoration: BoxDecoration(
                          color: Colors.white,
                          borderRadius: BorderRadius.circular(12),
                          border: Border.all(color: AppColors.border),
                        ),
                        child: Row(
                          children: [
                            Expanded(
                              child: InkWell(
                                borderRadius: BorderRadius.circular(10),
                                onTap: (p.vendorId != null && p.vendorId! > 0)
                                    ? () => context.push('/seller-store/${p.vendorId}')
                                    : null,
                                child: Row(
                                  children: [
                                    Container(
                                      width: 44,
                                      height: 44,
                                      decoration: BoxDecoration(
                                        color: AppColors.primary.withOpacity(0.1),
                                        borderRadius: BorderRadius.circular(10),
                                      ),
                                      clipBehavior: Clip.antiAlias,
                                      child: (p.vendorLogo != null && p.vendorLogo!.isNotEmpty)
                                          ? CachedNetworkImage(
                                              imageUrl: p.vendorLogo!,
                                              fit: BoxFit.cover,
                                              errorWidget: (_, __, ___) => const Icon(Icons.storefront, color: AppColors.primary),
                                            )
                                          : const Icon(Icons.storefront, color: AppColors.primary),
                                    ),
                                    const SizedBox(width: 12),
                                    Expanded(
                                      child: Column(
                                        crossAxisAlignment: CrossAxisAlignment.start,
                                        children: [
                                          Row(
                                            children: [
                                              Flexible(
                                                child: Text(
                                                  p.vendorName ?? 'TRUNK Official',
                                                  style: const TextStyle(
                                                    fontWeight: FontWeight.w700,
                                                    fontSize: 14,
                                                  ),
                                                  overflow: TextOverflow.ellipsis,
                                                ),
                                              ),
                                              const SizedBox(width: 4),
                                              const Icon(Icons.verified, size: 15, color: AppColors.success),
                                            ],
                                          ),
                                          Text(
                                            (p.vendorId != null && p.vendorId! > 0)
                                                ? 'Tap to visit store & see all products'
                                                : 'Verified Made in Nepal Store',
                                            style: const TextStyle(fontSize: 11, color: AppColors.textMuted),
                                          ),
                                        ],
                                      ),
                                    ),
                                  ],
                                ),
                              ),
                            ),
                            if (p.vendorId != null && p.vendorId! > 0)
                              OutlinedButton.icon(
                                onPressed: () => context.push(
                                  '/seller-store/${p.vendorId}/chat?product_id=${p.productId}',
                                ),
                                icon: const Icon(Icons.chat_bubble_outline, size: 15),
                                label: const Text('Chat', style: TextStyle(fontSize: 12)),
                                style: OutlinedButton.styleFrom(
                                  padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
                                  minimumSize: Size.zero,
                                  tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                                ),
                              ),
                          ],
                        ),
                      ),
                      const SizedBox(height: AppSizes.xl),
                      const Text(
                        'Description',
                        style: TextStyle(fontSize: AppSizes.fontLg, fontWeight: FontWeight.w700),
                      ),
                      const SizedBox(height: AppSizes.sm),
                      Text(
                        (p.description != null && p.description!.isNotEmpty)
                            ? p.description!
                            : 'No description available.',
                        style: const TextStyle(color: AppColors.textSecondary, height: 1.5),
                      ),
                      const SizedBox(height: AppSizes.xl),
                      const Text(
                        'Customer Reviews',
                        style: TextStyle(fontSize: AppSizes.fontLg, fontWeight: FontWeight.w700),
                      ),
                      const SizedBox(height: AppSizes.md),
                      ReviewSection(
                        productId: p.productId,
                        avgRating: d.avgRating,
                        reviewCount: d.reviewCount,
                        reviews: d.reviews,
                      ),
                      if (d.related.isNotEmpty) ...[
                        const SizedBox(height: AppSizes.xl),
                        const Text(
                          'Related Products',
                          style: TextStyle(fontSize: AppSizes.fontLg, fontWeight: FontWeight.w700),
                        ),
                        const SizedBox(height: AppSizes.md),
                        SizedBox(
                          height: 305,
                          child: ListView.separated(
                            scrollDirection: Axis.horizontal,
                            itemCount: d.related.length,
                            separatorBuilder: (_, __) => const SizedBox(width: AppSizes.md),
                            itemBuilder: (_, i) => SizedBox(
                              width: 170,
                              child: ProductCard(product: d.related[i]),
                            ),
                          ),
                        ),
                      ],
                    ],
                  ),
                ),
              ),
            ],
          );
        },
      ),
      bottomNavigationBar: Consumer<ProductDetailProvider>(
        builder: (context, provider, _) {
          final p = provider.detail?.product;
          if (p == null) return const SizedBox.shrink();
          return SafeArea(
            child: Container(
              padding: const EdgeInsets.fromLTRB(16, 10, 16, 10),
              decoration: BoxDecoration(
                color: Colors.white,
                border: const Border(top: BorderSide(color: AppColors.border)),
                boxShadow: [
                  BoxShadow(
                    color: Colors.black.withOpacity(0.05),
                    blurRadius: 10,
                    offset: const Offset(0, -3),
                  ),
                ],
              ),
              child: Row(
                children: [
                  Expanded(
                    child: AppButton(
                      label: p.stockQty > 0 ? 'Add to Bag' : 'Out of Stock',
                      onPressed: p.stockQty > 0
                          ? () async {
                              if (!context.read<AuthProvider>().isAuthenticated) {
                                context.push('/login');
                                return;
                              }
                              final err = await context
                                  .read<CartProvider>()
                                  .addToCart(p.productId, quantity: _qty);
                              if (!context.mounted) return;
                              if (err != null) {
                                AppHelpers.showSnackBar(context, err, isError: true);
                              } else {
                                AppHelpers.showSnackBar(context, 'Added to bag!');
                              }
                            }
                          : null,
                    ),
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: AppButton(
                      label: 'Buy Now',
                      variant: AppButtonVariant.outline,
                      onPressed: p.stockQty > 0
                          ? () async {
                              if (!context.read<AuthProvider>().isAuthenticated) {
                                context.push('/login');
                                return;
                              }
                              final err = await context
                                  .read<CartProvider>()
                                  .addToCart(p.productId, quantity: _qty);
                              if (!context.mounted) return;
                              if (err != null) {
                                AppHelpers.showSnackBar(context, err, isError: true);
                              } else {
                                context.push('/checkout');
                              }
                            }
                          : null,
                    ),
                  ),
                ],
              ),
            ),
          );
        },
      ),
    );
  }
}
