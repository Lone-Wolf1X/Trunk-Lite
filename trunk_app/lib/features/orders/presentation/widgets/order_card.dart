import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import '../../../../core/constants/app_colors.dart';
import '../../../../core/constants/app_sizes.dart';
import '../../../../core/utils/formatters.dart';
import '../../data/order_models.dart';

class OrderCard extends StatelessWidget {
  final Order order;

  const OrderCard({super.key, required this.order});

  Color _statusColor(String status) {
    return switch (status) {
      'pending' => AppColors.warning,
      'confirmed' => AppColors.info,
      'dispatched' || 'shipped' || 'packed' => AppColors.primary,
      'delivered' => AppColors.success,
      'cancelled' || 'rto' => AppColors.danger,
      _ => AppColors.textSecondary,
    };
  }

  @override
  Widget build(BuildContext context) {
    final c = _statusColor(order.orderStatus);

    return Card(
      child: InkWell(
        onTap: () => context.push('/order/${order.orderId}'),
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
                    padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                    decoration: BoxDecoration(
                      color: c.withOpacity(0.12),
                      borderRadius: BorderRadius.circular(AppSizes.radiusSm),
                    ),
                    child: Text(
                      Formatters.formatOrderStatus(order.orderStatus),
                      style: TextStyle(color: c, fontSize: 11, fontWeight: FontWeight.w600),
                    ),
                  ),
                ],
              ),
              if (order.createdAt != null) ...[
                const SizedBox(height: 2),
                Text(
                  Formatters.formatDate(order.createdAt!),
                  style: const TextStyle(fontSize: 12, color: AppColors.textMuted),
                ),
              ],
              if (order.thumbnails.isNotEmpty) ...[
                const SizedBox(height: AppSizes.sm),
                Row(
                  children: order.thumbnails.take(3).map((url) {
                    return Padding(
                      padding: const EdgeInsets.only(right: 6),
                      child: ClipRRect(
                        borderRadius: BorderRadius.circular(6),
                        child: CachedNetworkImage(
                          imageUrl: url,
                          width: 44,
                          height: 44,
                          fit: BoxFit.cover,
                          errorWidget: (_, __, ___) => const SizedBox(width: 44, height: 44),
                        ),
                      ),
                    );
                  }).toList(),
                ),
              ],
              const SizedBox(height: AppSizes.sm),
              Row(
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  Text('${order.itemCount} items', style: const TextStyle(color: AppColors.textSecondary)),
                  Text(
                    Formatters.formatPrice(order.totalNpr),
                    style: const TextStyle(fontWeight: FontWeight.w700, color: AppColors.primary),
                  ),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }
}
