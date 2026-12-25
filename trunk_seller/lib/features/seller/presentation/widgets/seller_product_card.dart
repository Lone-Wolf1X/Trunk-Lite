import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';
import '../../../../core/constants/app_colors.dart';
import '../../../../core/constants/app_sizes.dart';
import '../../../../core/utils/formatters.dart';
import '../../../../core/utils/helpers.dart';
import '../../data/seller_models.dart';

class SellerProductCard extends StatelessWidget {
  final SellerProduct product;
  final VoidCallback onEdit;
  final VoidCallback onDelete;
  final VoidCallback? onSubmit;

  const SellerProductCard({
    super.key,
    required this.product,
    required this.onEdit,
    required this.onDelete,
    this.onSubmit,
  });

  Color _statusColor(String status) => switch (status) {
        'approved' => AppColors.success,
        'rejected' => AppColors.danger,
        'returned' => AppColors.info,
        'draft' => AppColors.textSecondary,
        _ => AppColors.warning,
      };

  @override
  Widget build(BuildContext context) {
    final c = _statusColor(product.approvalStatus);
    final canSubmit = product.approvalStatus == 'draft' ||
        product.approvalStatus == 'returned' ||
        product.approvalStatus == 'rejected';

    return Card(
      child: ListTile(
        onTap: onEdit,
        leading: ClipRRect(
          borderRadius: BorderRadius.circular(AppSizes.radiusSm),
          child: SizedBox(
            width: 52,
            height: 52,
            child: product.imageUrl != null
                ? CachedNetworkImage(
                    imageUrl: product.imageUrl!,
                    fit: BoxFit.cover,
                    errorWidget: (_, __, ___) => AppHelpers.networkImagePlaceholder(),
                  )
                : AppHelpers.networkImagePlaceholder(),
          ),
        ),
        title: Text(product.name, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(fontWeight: FontWeight.w600)),
        subtitle: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text('${Formatters.formatPrice(product.priceNpr)} • Stock: ${product.stockQty}'),
            const SizedBox(height: 3),
            Wrap(
              spacing: 6,
              runSpacing: 2,
              children: [
                Container(
                  padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 2),
                  decoration: BoxDecoration(color: c.withOpacity(0.12), borderRadius: BorderRadius.circular(4)),
                  child: Text(product.approvalStatus.toUpperCase(), style: TextStyle(color: c, fontSize: 10, fontWeight: FontWeight.w700)),
                ),
                Container(
                  padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 2),
                  decoration: BoxDecoration(color: AppColors.primary.withOpacity(0.08), borderRadius: BorderRadius.circular(4)),
                  child: Text(product.vatRate > 0 ? '13% VAT' : 'PAN 0%', style: const TextStyle(color: AppColors.primary, fontSize: 10, fontWeight: FontWeight.w600)),
                ),
              ],
            ),
            if ((product.approvalStatus == 'returned' || product.approvalStatus == 'rejected') && (product.rejectionReason ?? '').isNotEmpty)
              Padding(
                padding: const EdgeInsets.only(top: 2),
                child: Text(
                  '${product.approvalStatus == 'returned' ? 'Return Note' : 'Reason'}: ${product.rejectionReason}',
                  style: TextStyle(color: product.approvalStatus == 'returned' ? AppColors.info : AppColors.danger, fontSize: 11),
                ),
              ),
          ],
        ),
        trailing: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            if (canSubmit && onSubmit != null)
              TextButton(
                onPressed: onSubmit,
                style: TextButton.styleFrom(padding: const EdgeInsets.symmetric(horizontal: 8), minimumSize: const Size(0, 32)),
                child: const Text('Submit', style: TextStyle(fontWeight: FontWeight.w700)),
              ),
            IconButton(
              icon: const Icon(Icons.delete_outline, color: AppColors.danger),
              onPressed: onDelete,
            ),
          ],
        ),
      ),
    );
  }
}
