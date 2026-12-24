import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:provider/provider.dart';
import '../../../../core/constants/app_colors.dart';
import '../../../../core/constants/app_sizes.dart';
import '../../../../core/utils/formatters.dart';
import '../../../../shared/widgets/app_button.dart';
import '../../../../shared/widgets/empty_state.dart';
import '../../../../shared/widgets/star_rating.dart';
import '../../../auth/presentation/providers/auth_provider.dart';
import '../../data/review_models.dart';
import 'review_form_modal.dart';

class ReviewSection extends StatelessWidget {
  final int productId;
  final double avgRating;
  final int reviewCount;
  final List<Review> reviews;

  const ReviewSection({
    super.key,
    required this.productId,
    required this.avgRating,
    required this.reviewCount,
    required this.reviews,
  });

  void _openReviewForm(BuildContext context) {
    final isAuth = context.read<AuthProvider>().isAuthenticated;
    if (!isAuth) {
      showDialog<void>(
        context: context,
        builder: (ctx) => AlertDialog(
          title: const Text('Login Required'),
          content: const Text('Please login to write a product review.'),
          actions: [
            TextButton(onPressed: () => Navigator.of(ctx).pop(), child: const Text('Cancel')),
            ElevatedButton(
              onPressed: () {
                Navigator.of(ctx).pop();
                context.push('/login');
              },
              child: const Text('Login'),
            ),
          ],
        ),
      );
      return;
    }

    showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      builder: (_) => ReviewFormModal(productId: productId),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Row(
          children: [
            Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  Formatters.formatRating(avgRating),
                  style: const TextStyle(fontSize: 32, fontWeight: FontWeight.w700),
                ),
                StarRating(rating: avgRating, size: 18),
                const SizedBox(height: 2),
                Text(
                  '$reviewCount reviews',
                  style: const TextStyle(color: AppColors.textSecondary, fontSize: AppSizes.fontXs),
                ),
              ],
            ),
            const Spacer(),
            AppButton(
              label: 'Write a Review',
              variant: AppButtonVariant.outline,
              fullWidth: false,
              onPressed: () => _openReviewForm(context),
            ),
          ],
        ),
        const SizedBox(height: AppSizes.lg),
        if (reviews.isEmpty)
          const EmptyState(
            icon: Icons.rate_review_outlined,
            title: 'No reviews yet',
            subtitle: 'Be the first to review this product.',
          )
        else
          ...reviews.map((r) {
            final initial = r.customerName.isNotEmpty ? r.customerName[0].toUpperCase() : 'C';
            return Padding(
              padding: const EdgeInsets.only(bottom: AppSizes.md),
              child: Container(
                padding: const EdgeInsets.all(AppSizes.md),
                decoration: BoxDecoration(
                  color: AppColors.surface,
                  borderRadius: BorderRadius.circular(AppSizes.radiusMd),
                  border: Border.all(color: AppColors.border),
                ),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      children: [
                        CircleAvatar(
                          radius: 16,
                          backgroundColor: AppColors.primary.withOpacity(0.1),
                          child: Text(
                            initial,
                            style: const TextStyle(color: AppColors.primary, fontWeight: FontWeight.w700),
                          ),
                        ),
                        const SizedBox(width: AppSizes.sm),
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(r.customerName, style: const TextStyle(fontWeight: FontWeight.w600)),
                              if (r.createdAt != null)
                                Text(
                                  Formatters.formatDate(r.createdAt!),
                                  style: const TextStyle(fontSize: 11, color: AppColors.textMuted),
                                ),
                            ],
                          ),
                        ),
                        StarRating(rating: r.rating.toDouble(), size: 14),
                      ],
                    ),
                    if (r.title != null && r.title!.isNotEmpty) ...[
                      const SizedBox(height: AppSizes.sm),
                      Text(r.title!, style: const TextStyle(fontWeight: FontWeight.w600)),
                    ],
                    const SizedBox(height: AppSizes.xs),
                    Text(r.review, style: const TextStyle(color: AppColors.textSecondary)),
                  ],
                ),
              ),
            );
          }),
      ],
    );
  }
}
