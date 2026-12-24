import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:provider/provider.dart';
import '../../../../core/constants/app_colors.dart';
import '../../../../core/constants/app_sizes.dart';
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
      }
    });
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('Dashboard', style: TextStyle(fontWeight: FontWeight.w700)),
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
            icon: const Icon(Icons.person_outline),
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

          return RefreshIndicator(
            onRefresh: provider.loadDashboard,
            child: SingleChildScrollView(
              padding: const EdgeInsets.all(AppSizes.lg),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  GridView.count(
                    crossAxisCount: 2,
                    shrinkWrap: true,
                    physics: const NeverScrollableScrollPhysics(),
                    crossAxisSpacing: 10,
                    mainAxisSpacing: 10,
                    childAspectRatio: 1.45,
                    children: [
                      KpiCard(icon: Icons.account_balance_wallet_outlined, color: AppColors.warning, label: 'Pending Balance', value: Formatters.formatPrice(k.pendingBalanceNpr)),
                      KpiCard(icon: Icons.trending_up, color: AppColors.success, label: 'Total Earnings', value: Formatters.formatPrice(k.totalEarningsNpr)),
                      KpiCard(icon: Icons.receipt_long_outlined, color: AppColors.primary, label: 'Total Orders', value: '${k.totalOrders}'),
                      KpiCard(icon: Icons.inventory_2_outlined, color: AppColors.info, label: 'Active Products', value: '${k.activeProducts}'),
                      KpiCard(icon: Icons.hourglass_top_outlined, color: AppColors.warning, label: 'Pending Approval', value: '${k.pendingProducts}'),
                      KpiCard(icon: Icons.star_outline, color: AppColors.warning, label: 'Avg Rating', value: Formatters.formatRating(k.avgRating)),
                    ],
                  ),
                  const SizedBox(height: AppSizes.md),
                  Wrap(
                    spacing: AppSizes.sm,
                    runSpacing: AppSizes.sm,
                    children: [
                      ActionChip(avatar: const Icon(Icons.add, size: 16), label: const Text('Add Product'), onPressed: () => context.push('/seller/products/new')),
                      ActionChip(avatar: const Icon(Icons.inventory, size: 16), label: const Text('Products'), onPressed: () => context.push('/seller/products')),
                      ActionChip(avatar: const Icon(Icons.warehouse_outlined, size: 16), label: const Text('Inventory'), onPressed: () => context.push('/seller/inventory')),
                      ActionChip(avatar: const Icon(Icons.local_shipping_outlined, size: 16), label: const Text('Orders'), onPressed: () => context.push('/seller/orders')),
                      ActionChip(avatar: const Icon(Icons.payments_outlined, size: 16), label: const Text('Earnings'), onPressed: () => context.push('/seller/earnings')),
                      ActionChip(avatar: const Icon(Icons.reviews_outlined, size: 16), label: const Text('Reviews'), onPressed: () => context.push('/seller/reviews')),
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
