import 'dart:async';
import 'package:connectivity_plus/connectivity_plus.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:go_router/go_router.dart';
import 'package:provider/provider.dart';
import '../../../../core/constants/app_colors.dart';
import '../../../../core/constants/app_sizes.dart';
import '../../../../core/constants/app_strings.dart';
import '../../../../core/services/app_update_service.dart';
import '../../../../core/theme/theme_provider.dart';
import '../../../../shared/widgets/empty_state.dart';
import '../../../../shared/widgets/error_state.dart';
import '../../../cart/presentation/providers/cart_provider.dart';
import '../../../notifications/presentation/providers/notifications_provider.dart';
import '../providers/home_provider.dart';
import '../widgets/campaign_banner.dart';
import '../widgets/category_card.dart';
import '../widgets/home_skeleton.dart';
import '../widgets/product_card.dart';

class HomeScreen extends StatefulWidget {
  const HomeScreen({super.key});

  @override
  State<HomeScreen> createState() => _HomeScreenState();
}

class _HomeScreenState extends State<HomeScreen> {
  StreamSubscription<List<ConnectivityResult>>? _connSub;
  bool _isOffline = false;
  DateTime? _lastBackPress;

  @override
  void initState() {
    super.initState();
    _connSub = Connectivity().onConnectivityChanged.listen((results) {
      if (!mounted) return;
      final offline = results.isEmpty || (results.length == 1 && results.first == ConnectivityResult.none);
      if (offline != _isOffline) {
        setState(() => _isOffline = offline);
      }
    });
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) {
        final provider = context.read<HomeProvider>();
        if (!provider.state.hasData && !provider.state.isLoading) {
          provider.loadHome();
        }
        AppUpdateService.instance.checkAndPromptIfNeeded(context);
      }
    });
  }

  @override
  void dispose() {
    _connSub?.cancel();
    super.dispose();
  }

  void _onNavTap(int index) {
    HapticFeedback.selectionClick();
    switch (index) {
      case 0:
        break;
      case 1:
        context.push('/shop');
        break;
      case 2:
        context.push('/cart');
        break;
      case 3:
        context.push('/orders');
        break;
      case 4:
        context.push('/profile');
        break;
    }
  }

  @override
  Widget build(BuildContext context) {
    final themeProv = context.watch<ThemeProvider?>();
    final primary = Theme.of(context).colorScheme.primary;
    final bannerText = themeProv?.greetingBanner;

    return PopScope(
      canPop: false,
      onPopInvoked: (didPop) {
        if (didPop) return;
        final now = DateTime.now();
        if (_lastBackPress == null || now.difference(_lastBackPress!) > const Duration(seconds: 2)) {
          _lastBackPress = now;
          ScaffoldMessenger.of(context).showSnackBar(
            const SnackBar(
              content: Text('Press back again to exit Trunk'),
              duration: Duration(seconds: 2),
            ),
          );
        } else {
          SystemNavigator.pop();
        }
      },
      child: Scaffold(
      appBar: AppBar(
        title: Text(
          AppStrings.appName,
          style: TextStyle(fontWeight: FontWeight.w800, color: primary),
        ),
        actions: [
          IconButton(
            icon: const Icon(Icons.search),
            onPressed: () => context.push('/shop'),
          ),
          Consumer<CartProvider>(
            builder: (_, cart, __) {
              final count = cart.itemCount;
              return IconButton(
                icon: Badge(
                  isLabelVisible: count > 0,
                  label: Text('$count'),
                  child: const Icon(Icons.shopping_cart_outlined),
                ),
                onPressed: () => context.push('/cart'),
              );
            },
          ),
          Consumer<NotificationsProvider>(
            builder: (_, notif, __) => IconButton(
              icon: Badge(
                isLabelVisible: notif.unreadCount > 0,
                label: Text('${notif.unreadCount}'),
                child: const Icon(Icons.notifications_outlined),
              ),
              onPressed: () => context.push('/notifications'),
            ),
          ),
        ],
      ),
      body: Consumer<HomeProvider>(
        builder: (context, provider, _) {
          final st = provider.state;

          if (st.isLoading && !st.hasData) {
            return const HomeSkeleton();
          }
          if (st.error != null && !st.hasData) {
            return ErrorState(
              message: st.error!,
              onRetry: provider.loadHome,
            );
          }
          if (!st.hasData) {
            return EmptyState(
              title: 'Store is empty',
              subtitle: 'Check back soon for new hampers and deals.',
              actionLabel: 'Refresh',
              onAction: provider.loadHome,
            );
          }

          final retailCategories = st.categories.where((c) => c.categoryType != 'wholesale').toList();

          return RefreshIndicator(
            onRefresh: provider.refresh,
            child: CustomScrollView(
              slivers: [
                if (_isOffline)
                  SliverToBoxAdapter(
                    child: Container(
                      width: double.infinity,
                      color: AppColors.warningLight,
                      padding: const EdgeInsets.symmetric(horizontal: AppSizes.lg, vertical: AppSizes.xs),
                      child: const Row(
                        children: [
                          Icon(Icons.wifi_off_rounded, size: 16, color: AppColors.warning),
                          SizedBox(width: AppSizes.xs),
                          Expanded(
                            child: Text(
                              'You appear offline. Pull down to retry once reconnected.',
                              style: TextStyle(fontSize: AppSizes.fontXs, fontWeight: FontWeight.w600),
                            ),
                          ),
                        ],
                      ),
                    ),
                  ),
                if (bannerText != null)
                  SliverToBoxAdapter(
                    child: Container(
                      margin: const EdgeInsets.fromLTRB(AppSizes.lg, AppSizes.sm, AppSizes.lg, AppSizes.xs),
                      padding: const EdgeInsets.symmetric(horizontal: AppSizes.md, vertical: AppSizes.sm),
                      decoration: BoxDecoration(
                        color: themeProv?.accentTint ?? AppColors.surface,
                        borderRadius: BorderRadius.circular(AppSizes.radiusMd),
                        border: Border.all(color: primary.withOpacity(0.25)),
                      ),
                      child: Row(
                        children: [
                          Icon(
                            themeProv?.mode == SeasonalThemeMode.valentine
                                ? Icons.favorite_rounded
                                : Icons.auto_awesome_rounded,
                            size: 16,
                            color: primary,
                          ),
                          const SizedBox(width: AppSizes.sm),
                          Expanded(
                            child: Text(
                              bannerText,
                              style: TextStyle(
                                fontSize: AppSizes.fontXs,
                                fontWeight: FontWeight.w600,
                                color: primary,
                              ),
                            ),
                          ),
                        ],
                      ),
                    ),
                  ),
                if (st.campaigns.isNotEmpty)
                  SliverToBoxAdapter(
                    child: CampaignBannerCarousel(campaigns: st.campaigns),
                  ),
                if (retailCategories.isNotEmpty) ...[
                  const SliverToBoxAdapter(
                    child: Padding(
                      padding: EdgeInsets.fromLTRB(AppSizes.lg, AppSizes.lg, AppSizes.lg, AppSizes.sm),
                      child: Text(
                        'Shop by Category',
                        style: TextStyle(fontSize: AppSizes.fontLg, fontWeight: FontWeight.w700),
                      ),
                    ),
                  ),
                  SliverToBoxAdapter(
                    child: SizedBox(
                      height: 98,
                      child: ListView.separated(
                        scrollDirection: Axis.horizontal,
                        padding: const EdgeInsets.symmetric(horizontal: AppSizes.lg),
                        itemCount: retailCategories.length,
                        separatorBuilder: (_, __) => const SizedBox(width: AppSizes.sm),
                        itemBuilder: (_, i) => CategoryCard(category: retailCategories[i]),
                      ),
                    ),
                  ),
                ],
                SliverToBoxAdapter(
                  child: Padding(
                    padding: const EdgeInsets.fromLTRB(AppSizes.lg, AppSizes.md, AppSizes.lg, AppSizes.sm),
                    child: Row(
                      mainAxisAlignment: MainAxisAlignment.spaceBetween,
                      children: [
                        const Text(
                          'Latest Picks',
                          style: TextStyle(fontSize: AppSizes.fontLg, fontWeight: FontWeight.w700),
                        ),
                        TextButton(
                          onPressed: () => context.push('/shop'),
                          child: const Text('View All'),
                        ),
                      ],
                    ),
                  ),
                ),
                SliverPadding(
                  padding: const EdgeInsets.symmetric(horizontal: AppSizes.lg),
                  sliver: SliverGrid(
                    gridDelegate: const SliverGridDelegateWithMaxCrossAxisExtent(
                      maxCrossAxisExtent: 220,
                      childAspectRatio: 0.65,
                      crossAxisSpacing: 12,
                      mainAxisSpacing: 12,
                    ),
                    delegate: SliverChildBuilderDelegate(
                      (context, i) => ProductCard(product: st.featuredProducts[i]),
                      childCount: st.featuredProducts.length,
                    ),
                  ),
                ),
                const SliverToBoxAdapter(child: SizedBox(height: AppSizes.xl)),
              ],
            ),
          );
        },
      ),
      bottomNavigationBar: BottomNavigationBar(
        currentIndex: 0,
        type: BottomNavigationBarType.fixed,
        onTap: _onNavTap,
        items: const [
          BottomNavigationBarItem(icon: Icon(Icons.home_rounded), label: 'Home'),
          BottomNavigationBarItem(icon: Icon(Icons.storefront_outlined), label: 'Shop'),
          BottomNavigationBarItem(icon: Icon(Icons.shopping_cart_outlined), label: 'Cart'),
          BottomNavigationBarItem(icon: Icon(Icons.receipt_long_outlined), label: 'Orders'),
          BottomNavigationBarItem(icon: Icon(Icons.person_outline), label: 'Profile'),
        ],
      ),
    ),
    );
  }
}
