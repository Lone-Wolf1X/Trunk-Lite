import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:provider/provider.dart';
import '../../../../core/constants/app_sizes.dart';
import '../../../../shared/widgets/empty_state.dart';
import '../../../../shared/widgets/error_state.dart';
import '../../../../shared/widgets/loading_indicator.dart';
import '../../../home/presentation/widgets/product_card.dart';
import '../providers/wishlist_provider.dart';

class WishlistScreen extends StatefulWidget {
  const WishlistScreen({super.key});

  @override
  State<WishlistScreen> createState() => _WishlistScreenState();
}

class _WishlistScreenState extends State<WishlistScreen> {
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) {
        context.read<WishlistProvider>().loadWishlist();
      }
    });
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Wishlist')),
      body: Consumer<WishlistProvider>(
        builder: (context, provider, _) {
          if (provider.isLoading && provider.items.isEmpty) {
            return const LoadingIndicator();
          }
          if (provider.error != null && provider.items.isEmpty) {
            return ErrorState(message: provider.error!, onRetry: provider.loadWishlist);
          }
          if (provider.items.isEmpty) {
            return EmptyState(
              icon: Icons.favorite_border,
              title: 'No items in wishlist',
              actionLabel: 'Start Shopping',
              onAction: () => context.go('/shop'),
            );
          }

          return GridView.builder(
            padding: const EdgeInsets.all(AppSizes.lg),
            itemCount: provider.items.length,
            gridDelegate: const SliverGridDelegateWithMaxCrossAxisExtent(
              maxCrossAxisExtent: 220,
              childAspectRatio: 0.65,
              crossAxisSpacing: 12,
              mainAxisSpacing: 12,
            ),
            itemBuilder: (_, i) => ProductCard(product: provider.items[i]),
          );
        },
      ),
    );
  }
}
