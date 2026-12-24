import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:provider/provider.dart';
import '../../../../core/constants/app_colors.dart';
import '../../../../core/constants/app_sizes.dart';
import '../../../../core/utils/formatters.dart';
import '../../../../core/utils/helpers.dart';
import '../../../../shared/widgets/app_button.dart';
import '../../../../shared/widgets/empty_state.dart';
import '../../../../shared/widgets/error_state.dart';
import '../../../../shared/widgets/loading_indicator.dart';
import '../providers/cart_provider.dart';
import '../widgets/cart_item_card.dart';

class CartScreen extends StatefulWidget {
  const CartScreen({super.key});

  @override
  State<CartScreen> createState() => _CartScreenState();
}

class _CartScreenState extends State<CartScreen> {
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) {
        context.read<CartProvider>().loadCart();
      }
    });
  }

  Future<void> _clearCart() async {
    final ok = await AppHelpers.showConfirmDialog(
      context,
      'Clear Cart',
      'Remove all items from your cart?',
    );
    if (ok && mounted) {
      await context.read<CartProvider>().clearCart();
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('My Cart'),
        actions: [
          Consumer<CartProvider>(
            builder: (_, cart, __) {
              if (cart.cart == null || cart.cart!.items.isEmpty) {
                return const SizedBox.shrink();
              }
              return IconButton(
                icon: const Icon(Icons.delete_sweep_outlined),
                onPressed: cart.isUpdating ? null : _clearCart,
              );
            },
          ),
        ],
      ),
      body: Consumer<CartProvider>(
        builder: (context, provider, _) {
          if (provider.isLoading && provider.cart == null) {
            return const LoadingIndicator();
          }
          if (provider.error != null && provider.cart == null) {
            return ErrorState(message: provider.error!, onRetry: provider.loadCart);
          }
          final cart = provider.cart;
          if (cart == null || cart.items.isEmpty) {
            return EmptyState(
              icon: Icons.shopping_cart_outlined,
              title: 'Your cart is empty',
              subtitle: 'Add products to get started.',
              actionLabel: 'Start Shopping',
              onAction: () => context.go('/shop'),
            );
          }

          final s = cart.summary;
          return Column(
            children: [
              Expanded(
                child: ListView.separated(
                  padding: const EdgeInsets.all(AppSizes.lg),
                  itemCount: cart.items.length,
                  separatorBuilder: (_, __) => const SizedBox(height: AppSizes.sm),
                  itemBuilder: (_, i) {
                    final item = cart.items[i];
                    return CartItemCard(
                      item: item,
                      disabled: provider.isUpdating,
                      onQuantityChanged: (qty) async {
                        final err = await provider.updateItem(item.cartId, qty);
                        if (err != null && context.mounted) {
                          AppHelpers.showSnackBar(context, err, isError: true);
                        }
                      },
                      onRemove: () async {
                        final ok = await AppHelpers.showConfirmDialog(
                          context,
                          'Remove Item',
                          'Remove ${item.name} from cart?',
                        );
                        if (ok && context.mounted) {
                          await provider.removeItem(item.cartId);
                        }
                      },
                    );
                  },
                ),
              ),
              Container(
                padding: const EdgeInsets.all(AppSizes.lg),
                decoration: const BoxDecoration(
                  color: AppColors.surface,
                  border: Border(top: BorderSide(color: AppColors.border)),
                ),
                child: SafeArea(
                  top: false,
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Row(
                        mainAxisAlignment: MainAxisAlignment.spaceBetween,
                        children: [
                          const Text('Subtotal'),
                          Text(Formatters.formatPrice(s.subtotal)),
                        ],
                      ),
                      const SizedBox(height: AppSizes.xs),
                      Row(
                        mainAxisAlignment: MainAxisAlignment.spaceBetween,
                        children: [
                          const Text('Shipping'),
                          Text(
                            s.shipping == 0 ? 'Free' : Formatters.formatPrice(s.shipping),
                            style: TextStyle(
                              color: s.shipping == 0 ? AppColors.success : AppColors.textPrimary,
                              fontWeight: FontWeight.w600,
                            ),
                          ),
                        ],
                      ),
                      const Align(
                        alignment: Alignment.centerLeft,
                        child: Text(
                          'Free shipping on orders above Rs. 2,000',
                          style: TextStyle(fontSize: 11, color: AppColors.textMuted),
                        ),
                      ),
                      const Divider(height: AppSizes.lg),
                      Row(
                        mainAxisAlignment: MainAxisAlignment.spaceBetween,
                        children: [
                          const Text('Total', style: TextStyle(fontSize: AppSizes.fontLg, fontWeight: FontWeight.w700)),
                          Text(
                            Formatters.formatPrice(s.total),
                            style: const TextStyle(
                              fontSize: AppSizes.fontLg,
                              fontWeight: FontWeight.w700,
                              color: AppColors.primary,
                            ),
                          ),
                        ],
                      ),
                      const SizedBox(height: AppSizes.md),
                      AppButton(
                        label: 'Proceed to Checkout',
                        onPressed: provider.isUpdating ? null : () => context.push('/checkout'),
                      ),
                    ],
                  ),
                ),
              ),
            ],
          );
        },
      ),
    );
  }
}
