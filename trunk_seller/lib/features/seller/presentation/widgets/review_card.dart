import 'package:flutter/material.dart';
import '../../../../core/constants/app_colors.dart';
import '../../../../core/constants/app_sizes.dart';
import '../../../../shared/widgets/star_rating.dart';
import '../../data/seller_models.dart';

class SellerReviewCard extends StatelessWidget {
  final SellerReview review;
  final VoidCallback? onFlag;

  const SellerReviewCard({super.key, required this.review, this.onFlag});

  @override
  Widget build(BuildContext context) {
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(AppSizes.md),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                Expanded(child: Text(review.productName, style: const TextStyle(fontWeight: FontWeight.w700))),
                StarRating(rating: review.rating.toDouble(), size: 14),
              ],
            ),
            const SizedBox(height: 4),
            Text('${review.customerName} • ${review.status.toUpperCase()}', style: const TextStyle(fontSize: 11, color: AppColors.textMuted)),
            if (review.title != null && review.title!.isNotEmpty) ...[
              const SizedBox(height: 4),
              Text(review.title!, style: const TextStyle(fontWeight: FontWeight.w600)),
            ],
            const SizedBox(height: 4),
            Text(review.review, style: const TextStyle(color: AppColors.textSecondary)),
            if (onFlag != null && (review.status == 'pending' || review.status == 'approved')) ...[
              const SizedBox(height: AppSizes.xs),
              Align(
                alignment: Alignment.centerRight,
                child: TextButton.icon(
                  onPressed: onFlag,
                  icon: const Icon(Icons.flag_outlined, size: 16, color: AppColors.danger),
                  label: const Text('Flag', style: TextStyle(color: AppColors.danger)),
                ),
              ),
            ],
          ],
        ),
      ),
    );
  }
}
