import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import '../../../../core/constants/app_colors.dart';
import '../../../../core/constants/app_sizes.dart';
import '../../../../core/utils/formatters.dart';
import '../../../../core/utils/helpers.dart';
import '../../../../shared/widgets/price_text.dart';
import '../../data/cart_models.dart';

class CartItemCard extends StatelessWidget {
  final CartItem item;
  final bool disabled;
  final ValueChanged<int> onQuantityChanged;
  final VoidCallback onRemove;

  const CartItemCard({
    super.key,
    required this.item,
    this.disabled = false,
    required this.onQuantityChanged,
    required this.onRemove,
  });

  @override
  Widget build(BuildContext context) {
    return Card(
      child: InkWell(
        onTap: () => context.push('/product/${item.slug}'),
        child: Padding(
          padding: const EdgeInsets.all(AppSizes.md),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              ClipRRect(
                borderRadius: BorderRadius.circular(AppSizes.radiusSm),
                child: SizedBox(
                  width: 80,
                  height: 80,
                  child: item.image != null
                      ? CachedNetworkImage(
                          imageUrl: item.image!,
                          fit: BoxFit.cover,
                          errorWidget: (_, __, ___) => AppHelpers.networkImagePlaceholder(),
                        )
                      : AppHelpers.networkImagePlaceholder(),
                ),
              ),
              const SizedBox(width: AppSizes.md),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      item.name,
                      maxLines: 2,
                      overflow: TextOverflow.ellipsis,
                      style: const TextStyle(fontWeight: FontWeight.w600),
                    ),
                    if (item.categoryName != null)
                      Text(
                        item.categoryName!,
                        style: const TextStyle(fontSize: 11, color: AppColors.textMuted),
                      ),
                    const SizedBox(height: AppSizes.xs),
                    PriceText(
                      effectivePrice: item.effectivePrice,
                      mrpPrice: item.unitPrice > item.effectivePrice ? item.unitPrice : null,
                      fontSize: AppSizes.fontSm,
                    ),
                    if (item.wholesaleApplied || item.dealApplied) ...[
                      const SizedBox(height: AppSizes.xs),
                      Wrap(
                        spacing: 6,
                        children: [
                          if (item.dealApplied)
                            const Chip(
                              label: Text('Deal Applied', style: TextStyle(fontSize: 10)),
                              visualDensity: VisualDensity.compact,
                            ),
                          if (item.wholesaleApplied)
                            const Chip(
                              label: Text('Wholesale Price', style: TextStyle(fontSize: 10)),
                              visualDensity: VisualDensity.compact,
                            ),
                        ],
                      ),
                    ],
                    const SizedBox(height: AppSizes.xs),
                    Row(
                      children: [
                        IconButton(
                          visualDensity: VisualDensity.compact,
                          onPressed: !disabled && item.quantity > 1
                              ? () => onQuantityChanged(item.quantity - 1)
                              : null,
                          icon: const Icon(Icons.remove_circle_outline, size: 20),
                        ),
                        Text(
                          '${item.quantity}',
                          style: const TextStyle(fontWeight: FontWeight.w700),
                        ),
                        IconButton(
                          visualDensity: VisualDensity.compact,
                          onPressed: !disabled && item.quantity < item.stockQty
                              ? () => onQuantityChanged(item.quantity + 1)
                              : null,
                          icon: const Icon(Icons.add_circle_outline, size: 20),
                        ),
                        const Spacer(),
                        Text(
                          Formatters.formatPrice(item.subtotal),
                          style: const TextStyle(fontWeight: FontWeight.w700),
                        ),
                      ],
                    ),
                  ],
                ),
              ),
              IconButton(
                icon: const Icon(Icons.delete_outline, color: AppColors.danger),
                onPressed: disabled ? null : onRemove,
              ),
            ],
          ),
        ),
      ),
    );
  }
}
