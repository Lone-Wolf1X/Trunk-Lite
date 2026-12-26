import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:go_router/go_router.dart';
import 'package:provider/provider.dart';
import '../../../../core/constants/app_colors.dart';
import '../../../../core/constants/app_sizes.dart';
import '../../../../core/services/app_update_service.dart';
import '../../../../core/utils/formatters.dart';
import '../../../../shared/widgets/error_state.dart';
import '../../../../shared/widgets/loading_indicator.dart';
import '../providers/seller_provider.dart';
import '../widgets/kpi_card.dart';
import '../widgets/product_status_chart.dart';
import '../widgets/sales_chart.dart';
import '../widgets/settlement_card.dart';

class SellerDashboardScreen extends StatefulWidget {
  const SellerDashboardScreen({super.key});

  @override
  State<SellerDashboardScreen> createState() => _SellerDashboardScreenState();
}

class _SellerDashboardScreenState extends State<SellerDashboardScreen> {
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) {
        context.read<SellerProvider>().loadDashboard();
        AppUpdateService.instance.checkAndPromptIfNeeded(context);
      }
    });
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppColors.background,
      appBar: AppBar(
        backgroundColor: Colors.white,
        surfaceTintColor: Colors.transparent,
        title: Row(
          children: [
            Image.asset(
              'assets/images/trunk_logo.png',
              height: 24,
              fit: BoxFit.contain,
              errorBuilder: (_, __, ___) => const Text('TRUNK', style: TextStyle(fontWeight: FontWeight.w800)),
            ),
            const SizedBox(width: 8),
            Container(
              padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
              decoration: BoxDecoration(
                color: AppColors.primary.withOpacity(0.1),
                borderRadius: BorderRadius.circular(99),
              ),
              child: const Text(
                'SELLER',
                style: TextStyle(fontSize: 10, fontWeight: FontWeight.w800, color: AppColors.primary),
              ),
            ),
          ],
        ),
        actions: [
          Consumer<SellerProvider>(
            builder: (_, p, __) => IconButton(
              icon: Badge(
                isLabelVisible: p.unreadCount > 0,
                label: Text('${p.unreadCount}'),
                child: const Icon(Icons.notifications_outlined),
              ),
              onPressed: () => context.push('/seller/notifications'),
            ),
          ),
          IconButton(
            icon: const Icon(Icons.person_outline_rounded),
            onPressed: () => context.push('/seller/profile'),
          ),
        ],
      ),
      body: Consumer<SellerProvider>(
        builder: (context, provider, _) {
          if (provider.isLoading && provider.dashboard == null) {
            return const LoadingIndicator();
          }
          if (provider.error != null && provider.dashboard == null) {
            return ErrorState(message: provider.error!, onRetry: provider.loadDashboard);
          }

          final d = provider.dashboard;
          if (d == null) return const SizedBox.shrink();
          final k = d.kpis;
          final shopName = provider.sellerUser?.shopName ?? 'Your Store';

          return RefreshIndicator(
            onRefresh: provider.loadDashboard,
            child: SingleChildScrollView(
              physics: const AlwaysScrollableScrollPhysics(parent: BouncingScrollPhysics()),
              padding: const EdgeInsets.all(AppSizes.lg),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  // Gradient Hero Wallet Card
                  Container(
                    padding: const EdgeInsets.all(AppSizes.lg),
                    decoration: BoxDecoration(
                      gradient: const LinearGradient(
                        begin: Alignment.topLeft,
                        end: Alignment.bottomRight,
                        colors: [Color(0xFF0F3D5E), Color(0xFF0F766E)],
                      ),
                      borderRadius: BorderRadius.circular(20),
                      boxShadow: [
                        BoxShadow(
                          color: const Color(0xFF0F766E).withOpacity(0.24),
                          blurRadius: 18,
                          offset: const Offset(0, 8),
                        ),
                      ],
                    ),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Row(
                          mainAxisAlignment: MainAxisAlignment.spaceBetween,
                          children: [
                            Expanded(
                              child: Text(
                                shopName,
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                style: const TextStyle(color: Colors.white70, fontSize: AppSizes.fontSm, fontWeight: FontWeight.w600),
                              ),
                            ),
                            Container(
                              padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                              decoration: BoxDecoration(
                                color: Colors.white.withOpacity(0.16),
                                borderRadius: BorderRadius.circular(99),
                              ),
                              child: Row(
                                mainAxisSize: MainAxisSize.min,
                                children: [
                                  const Icon(Icons.star_rounded, size: 14, color: Colors.amber),
                                  const SizedBox(width: 4),
                                  Text(
                                    Formatters.formatRating(k.avgRating),
                                    style: const TextStyle(color: Colors.white, fontSize: 12, fontWeight: FontWeight.w700),
                                  ),
                                ],
                              ),
                            ),
                          ],
                        ),
                        const SizedBox(height: AppSizes.md),
                        const Text('Available Pending Balance', style: TextStyle(color: Colors.white70, fontSize: 12)),
                        const SizedBox(height: 2),
                        Text(
                          Formatters.formatPrice(k.pendingBalanceNpr),
                          style: const TextStyle(color: Colors.white, fontSize: 28, fontWeight: FontWeight.w800),
                        ),
                        const SizedBox(height: AppSizes.md),
                        Row(
                          children: [
                            Expanded(
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  const Text('Total Earnings', style: TextStyle(color: Colors.white70, fontSize: 11)),
                                  Text(
                                    Formatters.formatPrice(k.totalEarningsNpr),
                                    style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w700, fontSize: 14),
                                  ),
                                ],
                              ),
                            ),
                            Expanded(
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  const Text('Total Settled', style: TextStyle(color: Colors.white70, fontSize: 11)),
                                  Text(
                                    Formatters.formatPrice(k.totalSettledNpr),
                                    style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w700, fontSize: 14),
                                  ),
                                ],
                              ),
                            ),
                            FilledButton.tonal(
                              onPressed: () {
                                HapticFeedback.selectionClick();
                                context.push('/seller/settlements');
                              },
                              style: FilledButton.styleFrom(
                                backgroundColor: Colors.white,
                                foregroundColor: const Color(0xFF0F766E),
                                padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 8),
                                minimumSize: Size.zero,
                              ),
                              child: const Text('Payouts', style: TextStyle(fontWeight: FontWeight.w700, fontSize: 12)),
                            ),
                          ],
                        ),
                      ],
                    ),
                  ),
                  const SizedBox(height: AppSizes.lg),
                  GridView.count(
                    crossAxisCount: 2,
                    shrinkWrap: true,
                    physics: const NeverScrollableScrollPhysics(),
                    crossAxisSpacing: 10,
                    mainAxisSpacing: 10,
                    childAspectRatio: 1.55,
                    children: [
                      KpiCard(icon: Icons.receipt_long_outlined, color: AppColors.primary, label: 'Total Orders', value: '${k.totalOrders}'),
                      KpiCard(icon: Icons.inventory_2_outlined, color: AppColors.success, label: 'Active Products', value: '${k.activeProducts}'),
                      KpiCard(icon: Icons.hourglass_top_outlined, color: AppColors.warning, label: 'Pending Review', value: '${k.pendingProducts}'),
                      KpiCard(icon: Icons.account_balance_outlined, color: AppColors.info, label: 'Settled Payouts', value: Formatters.formatPrice(k.totalSettledNpr)),
                    ],
                  ),
                  const SizedBox(height: AppSizes.lg),
                  const Text('Quick Actions', style: TextStyle(fontSize: AppSizes.fontMd, fontWeight: FontWeight.w700)),
                  const SizedBox(height: AppSizes.sm),
                  GridView.count(
                    crossAxisCount: 3,
                    shrinkWrap: true,
                    physics: const NeverScrollableScrollPhysics(),
                    crossAxisSpacing: 8,
                    mainAxisSpacing: 8,
                    childAspectRatio: 1.15,
                    children: [
                      _QuickTile(icon: Icons.add_box_rounded, label: 'Add Product', color: AppColors.primary, onTap: () => context.push('/seller/products/new')),
                      _QuickTile(icon: Icons.inventory_rounded, label: 'Products', color: const Color(0xFF0F766E), onTap: () => context.push('/seller/products')),
                      _QuickTile(icon: Icons.local_shipping_rounded, label: 'Orders', color: const Color(0xFFD97706), onTap: () => context.push('/seller/orders')),
                      _QuickTile(icon: Icons.warehouse_rounded, label: 'Inventory', color: const Color(0xFF7C3AED), onTap: () => context.push('/seller/inventory')),
                      _QuickTile(icon: Icons.chat_bubble_outline_rounded, label: 'Buyer Chats', color: const Color(0xFFDB2777), onTap: () => context.push('/seller/chats')),
                      _QuickTile(icon: Icons.reviews_outlined, label: 'Reviews', color: const Color(0xFF0284C7), onTap: () => context.push('/seller/reviews')),
                    ],
                  ),
                  const SizedBox(height: AppSizes.md),
                  SalesChart(points: d.salesLast30Days),
                  const SizedBox(height: AppSizes.md),
                  ProductStatusChart(counts: d.productStatus),
                  const SizedBox(height: AppSizes.md),
                  Row(
                    mainAxisAlignment: MainAxisAlignment.spaceBetween,
                    children: [
                      const Text('Recent Settlements', style: TextStyle(fontSize: AppSizes.fontLg, fontWeight: FontWeight.w700)),
                      TextButton(onPressed: () => context.push('/seller/settlements'), child: const Text('View All')),
                    ],
                  ),
                  if (d.recentSettlements.isEmpty)
                    const Text('No settlements yet.', style: TextStyle(color: AppColors.textSecondary))
                  else
                    ...d.recentSettlements.map((s) => SettlementCard(settlement: s, onTap: () => context.push('/seller/settlements/${s.settlementId}'))),
                ],
              ),
            ),
          );
        },
      ),
    );
  }
}

class _QuickTile extends StatelessWidget {
  final IconData icon;
  final String label;
  final Color color;
  final VoidCallback onTap;

  const _QuickTile({required this.icon, required this.label, required this.color, required this.onTap});

  @override
  Widget build(BuildContext context) {
    return Material(
      color: Colors.white,
      borderRadius: BorderRadius.circular(14),
      child: InkWell(
        borderRadius: BorderRadius.circular(14),
        onTap: () {
          HapticFeedback.selectionClick();
          onTap();
        },
        child: Container(
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(14),
            border: Border.all(color: AppColors.border),
          ),
          padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 10),
          child: Column(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              Container(
                padding: const EdgeInsets.all(8),
                decoration: BoxDecoration(
                  color: color.withOpacity(0.1),
                  shape: BoxShape.circle,
                ),
                child: Icon(icon, size: 20, color: color),
              ),
              const SizedBox(height: 6),
              Text(
                label,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: const TextStyle(fontSize: 11, fontWeight: FontWeight.w600),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
