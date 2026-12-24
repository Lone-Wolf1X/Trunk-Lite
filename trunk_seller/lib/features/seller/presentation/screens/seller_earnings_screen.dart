import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../../../core/constants/app_colors.dart';
import '../../../../core/constants/app_sizes.dart';
import '../../../../core/utils/formatters.dart';
import '../../../../shared/widgets/empty_state.dart';
import '../../../../shared/widgets/loading_indicator.dart';
import '../providers/seller_provider.dart';

class SellerEarningsScreen extends StatefulWidget {
  const SellerEarningsScreen({super.key});

  @override
  State<SellerEarningsScreen> createState() => _SellerEarningsScreenState();
}

class _SellerEarningsScreenState extends State<SellerEarningsScreen> {
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) context.read<SellerProvider>().loadEarnings();
    });
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Earnings')),
      body: Consumer<SellerProvider>(
        builder: (context, provider, _) {
          if (provider.isLoading && provider.earnings.isEmpty) return const LoadingIndicator();
          final s = provider.earningsSummary;
          return Column(
            children: [
              if (s != null)
                Padding(
                  padding: const EdgeInsets.all(AppSizes.lg),
                  child: Row(
                    children: [
                      Expanded(child: Card(child: Padding(padding: const EdgeInsets.all(12), child: Column(children: [const Text('Earned', style: TextStyle(fontSize: 11)), Text(Formatters.formatPrice(s.totalEarningsNpr), style: const TextStyle(fontWeight: FontWeight.w700))])))),
                      Expanded(child: Card(child: Padding(padding: const EdgeInsets.all(12), child: Column(children: [const Text('Settled', style: TextStyle(fontSize: 11)), Text(Formatters.formatPrice(s.totalSettledNpr), style: const TextStyle(fontWeight: FontWeight.w700, color: AppColors.success))])))),
                      Expanded(child: Card(child: Padding(padding: const EdgeInsets.all(12), child: Column(children: [const Text('Pending', style: TextStyle(fontSize: 11)), Text(Formatters.formatPrice(s.pendingBalanceNpr), style: const TextStyle(fontWeight: FontWeight.w700, color: AppColors.warning))])))),
                    ],
                  ),
                ),
              Expanded(
                child: provider.earnings.isEmpty
                    ? const EmptyState(title: 'No earnings yet')
                    : ListView.separated(
                        padding: const EdgeInsets.symmetric(horizontal: AppSizes.lg),
                        itemCount: provider.earnings.length,
                        separatorBuilder: (_, __) => const SizedBox(height: 6),
                        itemBuilder: (_, i) {
                          final e = provider.earnings[i];
                          return Card(
                            child: ListTile(
                              title: Text('${e.orderNo} • ${e.productName}'),
                              subtitle: Text('Qty: ${e.quantity} • Comm: ${Formatters.formatPrice(e.commissionNpr)}'),
                              trailing: Column(
                                mainAxisAlignment: MainAxisAlignment.center,
                                crossAxisAlignment: CrossAxisAlignment.end,
                                children: [
                                  Text(Formatters.formatPrice(e.sellerEarningNpr), style: const TextStyle(fontWeight: FontWeight.w700, color: AppColors.success)),
                                  Text(e.isSettled ? 'Settled' : 'Unsettled', style: const TextStyle(fontSize: 10)),
                                ],
                              ),
                            ),
                          );
                        },
                      ),
              ),
            ],
          );
        },
      ),
    );
  }
}
