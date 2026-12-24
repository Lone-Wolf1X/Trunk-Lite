import 'package:flutter/material.dart';
import '../../core/constants/app_colors.dart';
import '../../core/constants/app_sizes.dart';
import '../../core/utils/formatters.dart';

class PriceText extends StatelessWidget {
  final double effectivePrice;
  final double? mrpPrice;
  final double fontSize;

  const PriceText({
    super.key,
    required this.effectivePrice,
    this.mrpPrice,
    this.fontSize = AppSizes.fontMd,
  });

  @override
  Widget build(BuildContext context) {
    final hasDiscount = mrpPrice != null && mrpPrice! > effectivePrice;
    final pctOff = hasDiscount
        ? (((mrpPrice! - effectivePrice) / mrpPrice!) * 100).round()
        : 0;

    return Wrap(
      crossAxisAlignment: WrapCrossAlignment.center,
      spacing: AppSizes.sm,
      children: [
        Text(
          Formatters.formatPrice(effectivePrice),
          style: TextStyle(
            fontSize: fontSize,
            fontWeight: FontWeight.w700,
            color: AppColors.primary,
          ),
        ),
        if (hasDiscount) ...[
          Text(
            Formatters.formatPrice(mrpPrice!),
            style: TextStyle(
              fontSize: fontSize * 0.8,
              color: AppColors.textMuted,
              decoration: TextDecoration.lineThrough,
            ),
          ),
          if (pctOff > 0)
            Container(
              padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 2),
              decoration: BoxDecoration(
                color: AppColors.dangerLight,
                borderRadius: BorderRadius.circular(AppSizes.radiusSm),
              ),
              child: Text(
                '$pctOff% OFF',
                style: TextStyle(
                  fontSize: fontSize * 0.65,
                  fontWeight: FontWeight.w700,
                  color: AppColors.danger,
                ),
              ),
            ),
        ],
      ],
    );
  }
}
