import 'package:flutter/material.dart';
import '../../../../core/constants/app_colors.dart';
import '../../../../core/constants/app_sizes.dart';
import '../../../../core/utils/formatters.dart';
import '../../data/seller_models.dart';

class SettlementCard extends StatelessWidget {
  final SellerSettlement settlement;
  final VoidCallback onTap;

  const SettlementCard({super.key, required this.settlement, required this.onTap});

  Color _color(String s) => switch (s) {
        'completed' => AppColors.success,
        'processing' => AppColors.info,
        'disputed' || 'failed' || 'rejected' => AppColors.danger,
        _ => AppColors.warning,
      };

  @override
  Widget build(BuildContext context) {
    final c = _color(settlement.status);
    return Card(
      child: ListTile(
        onTap: onTap,
        title: Text(settlement.settlementNo, style: const TextStyle(fontWeight: FontWeight.w700)),
        subtitle: Text('${settlement.medium.toUpperCase()} • ${settlement.createdAt != null ? Formatters.formatDate(settlement.createdAt!) : ''}'),
        trailing: Column(
          mainAxisAlignment: MainAxisAlignment.center,
          crossAxisAlignment: CrossAxisAlignment.end,
          children: [
            Text(Formatters.formatPrice(settlement.amountNpr), style: const TextStyle(fontWeight: FontWeight.w700, color: AppColors.primary)),
            const SizedBox(height: 2),
            Container(
              padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 2),
              decoration: BoxDecoration(color: c.withOpacity(0.12), borderRadius: BorderRadius.circular(AppSizes.radiusSm)),
              child: Text(Formatters.formatSettlementStatus(settlement.status), style: TextStyle(color: c, fontSize: 10, fontWeight: FontWeight.w600)),
            ),
          ],
        ),
      ),
    );
  }
}
