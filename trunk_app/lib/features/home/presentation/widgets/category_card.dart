import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:go_router/go_router.dart';
import '../../../../core/constants/app_colors.dart';
import '../../../../core/constants/app_sizes.dart';
import '../../data/home_models.dart';

class CategoryCard extends StatelessWidget {
  final Category category;

  const CategoryCard({super.key, required this.category});

  IconData _fallbackIcon(String name) {
    final lower = name.toLowerCase();
    if (lower.contains('fashion') || lower.contains('cloth') || lower.contains('apparel')) {
      return Icons.checkroom_rounded;
    }
    if (lower.contains('electr') || lower.contains('mobile') || lower.contains('gadget')) {
      return Icons.devices_rounded;
    }
    if (lower.contains('beauty') || lower.contains('skin') || lower.contains('care') || lower.contains('perfume')) {
      return Icons.spa_rounded;
    }
    if (lower.contains('home') || lower.contains('furnit') || lower.contains('kitchen')) {
      return Icons.chair_rounded;
    }
    if (lower.contains('gift') || lower.contains('hamper') || lower.contains('craft')) {
      return Icons.card_giftcard_rounded;
    }
    if (lower.contains('grocer') || lower.contains('food') || lower.contains('choc')) {
      return Icons.local_grocery_store_rounded;
    }
    if (lower.contains('sport') || lower.contains('fit')) {
      return Icons.sports_soccer_rounded;
    }
    if (lower.contains('baby') || lower.contains('kid') || lower.contains('toy')) {
      return Icons.child_care_rounded;
    }
    if (lower.contains('jewel') || lower.contains('watch')) {
      return Icons.watch_rounded;
    }
    if (lower.contains('book')) {
      return Icons.menu_book_rounded;
    }
    if (lower.contains('auto')) {
      return Icons.directions_car_rounded;
    }
    if (lower.contains('pet')) {
      return Icons.pets_rounded;
    }
    if (lower.contains('garden') || lower.contains('plant')) {
      return Icons.eco_rounded;
    }
    if (lower.contains('travel')) {
      return Icons.luggage_rounded;
    }
    return Icons.category_rounded;
  }

  @override
  Widget build(BuildContext context) {
    final primary = Theme.of(context).colorScheme.primary;
    final palette = [
      const Color(0xFFEFF6FF),
      const Color(0xFFECFDF5),
      const Color(0xFFFFF7ED),
      const Color(0xFFFDF2F8),
      const Color(0xFFF5F3FF),
    ];
    final bgColor = palette[category.categoryId.abs() % palette.length];

    return Material(
      color: Colors.transparent,
      child: InkWell(
        borderRadius: BorderRadius.circular(AppSizes.radiusMd),
        onTap: () {
          HapticFeedback.selectionClick();
          context.push('/shop?category=${Uri.encodeComponent(category.slug)}');
        },
        child: SizedBox(
          width: 78,
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Container(
                width: 58,
                height: 58,
                decoration: BoxDecoration(
                  color: bgColor,
                  borderRadius: BorderRadius.circular(18),
                  border: Border.all(color: const Color(0xFFE5E7EB)),
                ),
                clipBehavior: Clip.antiAlias,
                alignment: Alignment.center,
                child: category.iconUrl != null
                    ? CachedNetworkImage(
                        imageUrl: category.iconUrl!,
                        memCacheWidth: 160,
                        memCacheHeight: 160,
                        fit: BoxFit.cover,
                        width: 58,
                        height: 58,
                        errorWidget: (_, __, ___) => Icon(
                          _fallbackIcon(category.name),
                          color: primary,
                          size: 26,
                        ),
                      )
                    : Icon(
                        _fallbackIcon(category.name),
                        color: primary,
                        size: 26,
                      ),
              ),
              const SizedBox(height: 6),
              Text(
                category.name,
                maxLines: 2,
                overflow: TextOverflow.ellipsis,
                textAlign: TextAlign.center,
                style: const TextStyle(
                  fontSize: 11,
                  height: 1.15,
                  fontWeight: FontWeight.w600,
                  color: AppColors.textPrimary,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
