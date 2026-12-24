import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:provider/provider.dart';
import '../../../../core/constants/app_sizes.dart';
import '../../../../core/utils/helpers.dart';
import '../../../../shared/widgets/empty_state.dart';
import '../../../../shared/widgets/loading_indicator.dart';
import '../providers/seller_provider.dart';
import '../widgets/seller_product_card.dart';

class SellerProductsScreen extends StatefulWidget {
  const SellerProductsScreen({super.key});

  @override
  State<SellerProductsScreen> createState() => _SellerProductsScreenState();
}

class _SellerProductsScreenState extends State<SellerProductsScreen> {
  String _status = 'all';

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) context.read<SellerProvider>().loadProducts();
    });
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('My Products'),
        actions: [
          PopupMenuButton<String>(
            icon: const Icon(Icons.filter_list),
            onSelected: (v) {
              setState(() => _status = v);
              context.read<SellerProvider>().loadProducts(approvalStatus: v);
            },
            itemBuilder: (_) => const [
              PopupMenuItem(value: 'all', child: Text('All')),
              PopupMenuItem(value: 'approved', child: Text('Approved')),
              PopupMenuItem(value: 'pending', child: Text('Pending')),
              PopupMenuItem(value: 'rejected', child: Text('Rejected')),
            ],
          ),
        ],
      ),
      floatingActionButton: FloatingActionButton.extended(
        onPressed: () => context.push('/seller/products/new'),
        icon: const Icon(Icons.add),
        label: const Text('Add Product'),
      ),
      body: Consumer<SellerProvider>(
        builder: (context, provider, _) {
          if (provider.isLoading && provider.products.isEmpty) {
            return const LoadingIndicator();
          }
          if (provider.products.isEmpty) {
            return EmptyState(
              title: 'No products found',
              subtitle: 'Tap below to submit your first product.',
              actionLabel: 'Add Product',
              onAction: () => context.push('/seller/products/new'),
            );
          }

          return RefreshIndicator(
            onRefresh: () => provider.loadProducts(approvalStatus: _status),
            child: ListView.separated(
              padding: const EdgeInsets.all(AppSizes.lg),
              itemCount: provider.products.length,
              separatorBuilder: (_, __) => const SizedBox(height: AppSizes.xs),
              itemBuilder: (_, i) {
                final p = provider.products[i];
                return SellerProductCard(
                  product: p,
                  onEdit: () => context.push('/seller/products/${p.productId}/edit'),
                  onDelete: () async {
                    final ok = await AppHelpers.showConfirmDialog(context, 'Deactivate Product', 'Deactivate ${p.name}?');
                    if (ok && context.mounted) {
                      await provider.deleteProduct(p.productId);
                    }
                  },
                );
              },
            ),
          );
        },
      ),
    );
  }
}
