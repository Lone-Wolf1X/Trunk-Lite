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
  Timer? _updateTimer;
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
      if (!mounted) return;
      final provider = context.read<HomeProvider>();
      if (!provider.state.hasData && !provider.state.isLoading) {
        provider.loadHome();
      }
      // Delay background update check slightly so first render stays silky smooth
      _updateTimer = Timer(const Duration(seconds: 2), () {
        if (mounted) {
          AppUpdateService.instance.checkAndPromptIfNeeded(context);
        }
      });
    });
  }

  @override
  void dispose() {
    _connSub?.cancel();
    _updateTimer?.cancel();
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
        backgroundColor: AppColors.background,
        appBar: AppBar(
          backgroundColor: Colors.white,
          surfaceTintColor: Colors.transparent,
          elevation: 0,
          titleSpacing: AppSizes.lg,
          title: Row(
            children: [
              Image.asset(
                'assets/images/trunk_logo.png',
                height: 28,
                fit: BoxFit.contain,
                errorBuilder: (_, __, ___) => Text(
                  AppStrings.appName,
                  style: TextStyle(fontWeight: FontWeight.w800, color: primary),
                ),
              ),
              const SizedBox(width: 8),
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 7, vertical: 2),
                decoration: BoxDecoration(
                  color: const Color(0xFFECFDF5),
                  borderRadius: BorderRadius.circular(99),
                  border: Border.all(color: const Color(0xFFA7F3D0)),
                ),
                child: const Text(
                  'NEPAL',
                  style: TextStyle(
                    fontSize: 9,
                    fontWeight: FontWeight.w800,
                    color: Color(0xFF047857),
                    letterSpacing: 0.6,
                  ),
                ),
              ),
            ],
          ),
          actions: [
            IconButton(
              icon: const Icon(Icons.favorite_outline_rounded),
              tooltip: 'Wishlist',
              onPressed: () {
                HapticFeedback.selectionClick();
                context.push('/wishlist');
              },
            ),
            Consumer<NotificationsProvider>(
              builder: (_, notif, __) => IconButton(
                icon: Badge(
                  isLabelVisible: notif.unreadCount > 0,
                  label: Text('${notif.unreadCount}'),
                  child: const Icon(Icons.notifications_outlined),
                ),
                tooltip: 'Notifications',
                onPressed: () {
                  HapticFeedback.selectionClick();
                  context.push('/notifications');
                },
              ),
            ),
            const SizedBox(width: 4),
          ],
          bottom: PreferredSize(
            preferredSize: const Size.fromHeight(56),
            child: Container(
              color: Colors.white,
              padding: const EdgeInsets.fromLTRB(AppSizes.lg, 0, AppSizes.lg, 10),
              child: InkWell(
                borderRadius: BorderRadius.circular(14),
                onTap: () {
                  HapticFeedback.selectionClick();
                  context.push('/shop');
                },
                child: Container(
                  height: 42,
                  padding: const EdgeInsets.symmetric(horizontal: 14),
                  decoration: BoxDecoration(
                    color: const Color(0xFFF3F4F6),
                    borderRadius: BorderRadius.circular(14),
                    border: Border.all(color: const Color(0xFFE5E7EB)),
                  ),
                  child: Row(
                    children: [
                      Icon(Icons.search_rounded, size: 20, color: primary),
                      const SizedBox(width: 10),
                      const Expanded(
                        child: Text(
                          'Search hampers, beauty, electronics...',
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: TextStyle(fontSize: 13, color: AppColors.textSecondary),
                        ),
                      ),
                      const Icon(Icons.tune_rounded, size: 18, color: AppColors.textMuted),
                    ],
                  ),
                ),
              ),
            ),
          ),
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
              color: primary,
              child: CustomScrollView(
                cacheExtent: 600,
                physics: const AlwaysScrollableScrollPhysics(parent: BouncingScrollPhysics()),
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
                        margin: const EdgeInsets.fromLTRB(AppSizes.lg, AppSizes.sm, AppSizes.lg, 2),
                        padding: const EdgeInsets.symmetric(horizontal: AppSizes.md, vertical: AppSizes.sm),
                        decoration: BoxDecoration(
                          color: themeProv?.accentTint ?? AppColors.surface,
                          borderRadius: BorderRadius.circular(14),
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
                                style: TextStyle(fontSize: AppSizes.fontXs, fontWeight: FontWeight.w600, color: primary),
                              ),
                            ),
                          ],
                        ),
                      ),
                    ),
                  const SliverToBoxAdapter(child: SizedBox(height: AppSizes.sm)),
                  // Official Grand Opening Branded Banner Card or Campaign Carousel
                  if (st.campaigns.isNotEmpty)
                    SliverToBoxAdapter(
                      child: CampaignBannerCarousel(campaigns: st.campaigns),
                    )
                  else
                    SliverToBoxAdapter(
                      child: _GrandOpeningHeroCard(
                        onTap: () => context.push('/shop'),
                      ),
                    ),
                  // Compact trust badges strip
                  const SliverToBoxAdapter(
                    child: SingleChildScrollView(
                      scrollDirection: Axis.horizontal,
                      padding: EdgeInsets.fromLTRB(AppSizes.lg, AppSizes.md, AppSizes.lg, AppSizes.xs),
                      child: Row(
                        children: [
                          _TrustChip(icon: Icons.verified_rounded, label: 'Verified Sellers', color: Color(0xFF047857)),
                          SizedBox(width: 8),
                          _TrustChip(icon: Icons.qr_code_2_rounded, label: 'eSewa / Khalti / Bank', color: Color(0xFF1D4ED8)),
                          SizedBox(width: 8),
                          _TrustChip(icon: Icons.local_shipping_outlined, label: 'All-Nepal Delivery', color: Color(0xFFB45309)),
                        ],
                      ),
                    ),
                  ),
                  if (retailCategories.isNotEmpty) ...[
                    SliverToBoxAdapter(
                      child: Padding(
                        padding: const EdgeInsets.fromLTRB(AppSizes.lg, AppSizes.md, AppSizes.lg, AppSizes.sm),
                        child: Row(
                          mainAxisAlignment: MainAxisAlignment.spaceBetween,
                          children: [
                            const Text(
                              'Shop by Category',
                              style: TextStyle(fontSize: AppSizes.fontLg, fontWeight: FontWeight.w800),
                            ),
                            InkWell(
                              onTap: () => context.push('/shop'),
                              child: Text(
                                'See All',
                                style: TextStyle(fontSize: 12, fontWeight: FontWeight.w700, color: primary),
                              ),
                            ),
                          ],
                        ),
                      ),
                    ),
                    SliverToBoxAdapter(
                      child: SizedBox(
                        height: 98,
                        child: ListView.separated(
                          scrollDirection: Axis.horizontal,
                          physics: const BouncingScrollPhysics(),
                          padding: const EdgeInsets.symmetric(horizontal: AppSizes.lg),
                          itemCount: retailCategories.length,
                          separatorBuilder: (_, __) => const SizedBox(width: 10),
                          itemBuilder: (_, i) => CategoryCard(category: retailCategories[i]),
                        ),
                      ),
                    ),
                  ],
                  // Mid-page brand poster when campaigns exist (gives rich visual variety)
                  if (st.campaigns.isNotEmpty)
                    SliverToBoxAdapter(
                      child: Padding(
                        padding: const EdgeInsets.only(top: AppSizes.sm),
                        child: _GrandOpeningHeroCard(
                          onTap: () => context.push('/shop'),
                          compact: true,
                        ),
                      ),
                    ),
                  SliverToBoxAdapter(
                    child: Padding(
                      padding: const EdgeInsets.fromLTRB(AppSizes.lg, AppSizes.md, AppSizes.lg, AppSizes.sm),
                      child: Row(
                        mainAxisAlignment: MainAxisAlignment.spaceBetween,
                        children: [
                          const Text(
                            'Latest Picks',
                            style: TextStyle(fontSize: AppSizes.fontLg, fontWeight: FontWeight.w800),
                          ),
                          TextButton(
                            onPressed: () => context.push('/shop'),
                            child: const Text('View All →'),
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
                        childAspectRatio: 0.64,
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
        bottomNavigationBar: Consumer<CartProvider>(
          builder: (_, cart, __) {
            final count = cart.itemCount;
            return NavigationBar(
              selectedIndex: 0,
              height: 64,
              backgroundColor: Colors.white,
              surfaceTintColor: Colors.transparent,
              indicatorColor: primary.withOpacity(0.12),
              onDestinationSelected: _onNavTap,
              destinations: [
                NavigationDestination(
                  icon: const Icon(Icons.home_outlined),
                  selectedIcon: Icon(Icons.home_rounded, color: primary),
                  label: 'Home',
                ),
                const NavigationDestination(
                  icon: Icon(Icons.storefront_outlined),
                  selectedIcon: Icon(Icons.storefront_rounded),
                  label: 'Shop',
                ),
                NavigationDestination(
                  icon: Badge(
                    isLabelVisible: count > 0,
                    label: Text('$count'),
                    child: const Icon(Icons.shopping_bag_outlined),
                  ),
                  selectedIcon: Badge(
                    isLabelVisible: count > 0,
                    label: Text('$count'),
                    child: const Icon(Icons.shopping_bag_rounded),
                  ),
                  label: 'Bag',
                ),
                const NavigationDestination(
                  icon: Icon(Icons.receipt_long_outlined),
                  selectedIcon: Icon(Icons.receipt_long_rounded),
                  label: 'Orders',
                ),
                const NavigationDestination(
                  icon: Icon(Icons.person_outline_rounded),
                  selectedIcon: Icon(Icons.person_rounded),
                  label: 'Profile',
                ),
              ],
            );
          },
        ),
      ),
    );
  }
}

class _GrandOpeningHeroCard extends StatelessWidget {
  final VoidCallback onTap;
  final bool compact;

  const _GrandOpeningHeroCard({required this.onTap, this.compact = false});

  @override
  Widget build(BuildContext context) {
    return RepaintBoundary(
      child: GestureDetector(
        onTap: onTap,
        child: Container(
          height: compact ? 132 : 172,
          margin: const EdgeInsets.symmetric(horizontal: AppSizes.lg),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(20),
            border: Border.all(color: const Color(0xFFD1FAE5)),
            boxShadow: [
              BoxShadow(
                color: Colors.black.withOpacity(0.05),
                blurRadius: 14,
                offset: const Offset(0, 6),
              ),
            ],
          ),
          clipBehavior: Clip.antiAlias,
          child: Image.asset(
            'assets/images/grand_opening_banner.jpg',
            fit: BoxFit.cover,
            alignment: Alignment.topCenter,
            width: double.infinity,
          ),
        ),
      ),
    );
  }
}

class _TrustChip extends StatelessWidget {
  final IconData icon;
  final String label;
  final Color color;

  const _TrustChip({required this.icon, required this.label, required this.color});

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(99),
        border: Border.all(color: const Color(0xFFE5E7EB)),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(icon, size: 14, color: color),
          const SizedBox(width: 5),
          Text(
            label,
            style: const TextStyle(fontSize: 11, fontWeight: FontWeight.w600, color: AppColors.textPrimary),
          ),
        ],
      ),
    );
  }
}
