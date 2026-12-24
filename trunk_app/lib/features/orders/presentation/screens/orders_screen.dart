import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:provider/provider.dart';
import '../../../../core/constants/app_sizes.dart';
import '../../../../shared/widgets/empty_state.dart';
import '../../../../shared/widgets/error_state.dart';
import '../../../../shared/widgets/loading_indicator.dart';
import '../providers/orders_provider.dart';
import '../widgets/order_card.dart';

class OrdersScreen extends StatefulWidget {
  const OrdersScreen({super.key});

  @override
  State<OrdersScreen> createState() => _OrdersScreenState();
}

class _OrdersScreenState extends State<OrdersScreen> {
  final _scrollCtrl = ScrollController();

  @override
  void initState() {
    super.initState();
    _scrollCtrl.addListener(() {
      if (_scrollCtrl.hasClients &&
          _scrollCtrl.position.pixels >= _scrollCtrl.position.maxScrollExtent - 200) {
        context.read<OrdersProvider>().loadMore();
      }
    });
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) {
        context.read<OrdersProvider>().loadOrders();
      }
    });
  }

  @override
  void dispose() {
    _scrollCtrl.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return DefaultTabController(
      length: 6,
      child: Scaffold(
        appBar: AppBar(
          title: const Text('My Orders'),
          bottom: const TabBar(
            isScrollable: true,
            tabs: [
              Tab(text: 'All'),
              Tab(text: 'Pending'),
              Tab(text: 'Confirmed'),
              Tab(text: 'Dispatched'),
              Tab(text: 'Delivered'),
              Tab(text: 'Cancelled'),
            ],
          ),
        ),
        body: Consumer<OrdersProvider>(
          builder: (context, provider, _) {
            if (provider.isLoading && provider.orders.isEmpty) {
              return const LoadingIndicator();
            }
            if (provider.error != null && provider.orders.isEmpty) {
              return ErrorState(message: provider.error!, onRetry: provider.loadOrders);
            }

            const tabStatuses = [null, 'pending', 'confirmed', 'dispatched', 'delivered', 'cancelled'];
            return TabBarView(
              children: tabStatuses.map((status) {
                final filtered = status == null
                    ? provider.orders
                    : provider.orders.where((o) => o.orderStatus == status).toList();
                if (filtered.isEmpty) {
                  return EmptyState(
                    icon: Icons.receipt_long_outlined,
                    title: 'No orders yet',
                    actionLabel: 'Start Shopping',
                    onAction: () => context.go('/shop'),
                  );
                }
                return RefreshIndicator(
                  onRefresh: provider.loadOrders,
                  child: ListView.separated(
                    controller: _scrollCtrl,
                    padding: const EdgeInsets.all(AppSizes.lg),
                    itemCount: filtered.length,
                    separatorBuilder: (_, __) => const SizedBox(height: AppSizes.sm),
                    itemBuilder: (_, i) => OrderCard(order: filtered[i]),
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
