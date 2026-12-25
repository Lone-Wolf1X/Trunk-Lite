import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:provider/provider.dart';
import '../../../../core/constants/app_sizes.dart';
import '../../../../shared/widgets/empty_state.dart';
import '../../../../shared/widgets/loading_indicator.dart';
import '../providers/seller_provider.dart';
import '../widgets/seller_order_card.dart';

class SellerOrdersScreen extends StatefulWidget {
  const SellerOrdersScreen({super.key});

  @override
  State<SellerOrdersScreen> createState() => _SellerOrdersScreenState();
}

class _SellerOrdersScreenState extends State<SellerOrdersScreen> {
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) context.read<SellerProvider>().loadOrders();
    });
  }

  @override
  Widget build(BuildContext context) {
    return DefaultTabController(
      length: 7,
      child: Scaffold(
        appBar: AppBar(
          title: const Text('Orders'),
          bottom: const TabBar(
            isScrollable: true,
            tabs: [
              Tab(text: 'All'),
              Tab(text: 'Pending'),
              Tab(text: 'Confirmed'),
              Tab(text: 'Packed'),
              Tab(text: 'Dispatched'),
              Tab(text: 'Delivered'),
              Tab(text: 'Cancelled'),
            ],
          ),
        ),
        body: Consumer<SellerProvider>(
          builder: (context, provider, _) {
            if (provider.isLoading && provider.orders.isEmpty) return const LoadingIndicator();
            const statuses = [
              null,
              'pending',
              'confirmed',
              'packed',
              'dispatched',
              'delivered',
              'cancelled',
            ];
            return TabBarView(
              children: statuses.map((st) {
                final list = st == null ? provider.orders : provider.orders.where((o) => o.orderStatus == st).toList();
                if (list.isEmpty) return const EmptyState(title: 'No orders');
                return RefreshIndicator(
                  onRefresh: () => provider.loadOrders(),
                  child: ListView.separated(
                    padding: const EdgeInsets.all(AppSizes.lg),
                    itemCount: list.length,
                    separatorBuilder: (_, __) => const SizedBox(height: AppSizes.xs),
                    itemBuilder: (_, i) => SellerOrderCard(
                      order: list[i],
                      onTap: () => context.push('/seller/orders/${list[i].orderId}'),
                    ),
                  ),
                );
              }).toList(),
            );
          },
        ),
      ),
    );
  }
}
