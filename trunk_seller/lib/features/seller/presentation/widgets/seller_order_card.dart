import 'package:flutter/material.dart';
import '../../../../core/constants/app_colors.dart';
import '../../../../core/constants/app_sizes.dart';
import '../../../../core/utils/formatters.dart';
import '../../data/seller_models.dart';

class SellerOrderCard extends StatelessWidget {
  final SellerOrder order;
  final VoidCallback onTap;

  const SellerOrderCard({super.key, required this.order, required this.onTap});

  Color _color(String s) => switch (s) {
        'pending' => AppColors.warning,
        'confirmed' => AppColors.info,
        'dispatched' || 'packed' => AppColors.primary,
        'delivered' => AppColors.success,
        'cancelled' => AppColors.danger,
        _ => AppColors.textSecondary,
      };

  @override
  Widget build(BuildContext context) {
    final c = _color(order.orderStatus);
    return Card(
      child: InkWell(
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.all(AppSizes.md),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  Text(order.orderNo, style: const TextStyle(fontWeight: FontWeight.w700)),
                  Container(
                    padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
                    decoration: BoxDecoration(color: c.withOpacity(0.12), borderRadius: BorderRadius.circular(4)),
                    child: Text(Formatters.formatOrderStatus(order.orderStatus), style: TextStyle(color: c, fontSize: 11, fontWeight: FontWeight.w600)),
                  ),
                ],
              ),
              const SizedBox(height: 4),
              Text('${order.customerName ?? 'Customer'} • ${order.items.length} item(s)', style: const TextStyle(color: AppColors.textSecondary, fontSize: 13)),
              const SizedBox(height: 4),
              Row(
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  if (order.createdAt != null)
                    Text(Formatters.formatDate(order.createdAt!), style: const TextStyle(fontSize: 11, color: AppColors.textMuted)),
                  Text(Formatters.formatPrice(order.totalNpr), style: const TextStyle(fontWeight: FontWeight.w700, color: AppColors.primary)),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }
}
