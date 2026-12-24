import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:provider/provider.dart';
import '../../../../core/constants/app_sizes.dart';
import '../../../../shared/widgets/empty_state.dart';
import '../../../../shared/widgets/loading_indicator.dart';
import '../providers/seller_provider.dart';
import '../widgets/settlement_card.dart';

class SellerSettlementsScreen extends StatefulWidget {
  const SellerSettlementsScreen({super.key});

  @override
  State<SellerSettlementsScreen> createState() => _SellerSettlementsScreenState();
}

class _SellerSettlementsScreenState extends State<SellerSettlementsScreen> {
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) context.read<SellerProvider>().loadSettlements();
    });
  }

  @override
  Widget build(BuildContext context) {
    return DefaultTabController(
      length: 5,
      child: Scaffold(
        appBar: AppBar(
          title: const Text('Settlements'),
          bottom: const TabBar(
            isScrollable: true,
            tabs: [
              Tab(text: 'All'),
              Tab(text: 'Pending'),
              Tab(text: 'Processing'),
              Tab(text: 'Completed'),
              Tab(text: 'Disputed'),
            ],
          ),
        ),
        body: Consumer<SellerProvider>(
          builder: (context, provider, _) {
            if (provider.isLoading && provider.settlements.isEmpty) return const LoadingIndicator();
            const statuses = [null, 'pending', 'processing', 'completed', 'disputed'];
            return TabBarView(
              children: statuses.map((st) {
                final list = st == null ? provider.settlements : provider.settlements.where((s) => s.status == st).toList();
                if (list.isEmpty) return const EmptyState(title: 'No settlements');
                return RefreshIndicator(
                  onRefresh: () => provider.loadSettlements(),
                  child: ListView.separated(
                    padding: const EdgeInsets.all(AppSizes.lg),
                    itemCount: list.length,
                    separatorBuilder: (_, __) => const SizedBox(height: AppSizes.xs),
                    itemBuilder: (_, i) => SettlementCard(
                      settlement: list[i],
                      onTap: () => context.push('/seller/settlements/${list[i].settlementId}'),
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
