import 'package:flutter/material.dart';
import '../../core/constants/app_colors.dart';
import '../../core/constants/app_sizes.dart';

class StarRating extends StatelessWidget {
  final double rating;
  final int? reviewCount;
  final double size;
  final ValueChanged<int>? onChanged;

  const StarRating({
    super.key,
    required this.rating,
    this.reviewCount,
    this.size = 16,
    this.onChanged,
  });

  @override
  Widget build(BuildContext context) {
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        for (int i = 1; i <= 5; i++)
          GestureDetector(
            onTap: onChanged != null ? () => onChanged!(i) : null,
            child: Icon(
              i <= rating.round() ? Icons.star_rounded : Icons.star_border_rounded,
              color: AppColors.warning,
              size: size,
            ),
          ),
        if (reviewCount != null) ...[
          const SizedBox(width: AppSizes.xs),
          Text(
            '($reviewCount)',
            style: TextStyle(fontSize: size * 0.75, color: AppColors.textSecondary),
          ),
        ],
      ],
    );
  }
}
