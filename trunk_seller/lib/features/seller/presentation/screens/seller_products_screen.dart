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

  static const _statuses = [
    ('all', 'All'),
    ('draft', 'Draft'),
    ('returned', 'Returned'),
    ('pending', 'Pending'),
    ('approved', 'Live'),
    ('rejected', 'Rejected'),
  ];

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
          TextButton.icon(
            onPressed: () => context.push('/seller/products/bulk-csv'),
            icon: const Icon(Icons.upload_file_outlined, size: 18),
            label: const Text('Bulk CSV'),
          ),
        ],
      ),
      floatingActionButton: FloatingActionButton.extended(
        onPressed: () => context.push('/seller/products/new'),
        icon: const Icon(Icons.add),
        label: const Text('Add Product'),
      ),
      body: Column(
        children: [
          SizedBox(
            height: 46,
            child: ListView.separated(
              scrollDirection: Axis.horizontal,
              padding: const EdgeInsets.symmetric(horizontal: AppSizes.lg, vertical: 6),
              itemCount: _statuses.length,
              separatorBuilder: (_, __) => const SizedBox(width: 8),
              itemBuilder: (_, i) {
                final (val, label) = _statuses[i];
                final selected = _status == val;
                return ChoiceChip(
                  label: Text(label),
                  selected: selected,
                  onSelected: (_) {
                    setState(() => _status = val);
                    context.read<SellerProvider>().loadProducts(approvalStatus: val);
                  },
                );
              },
            ),
          ),
          Expanded(
            child: Consumer<SellerProvider>(
              builder: (context, provider, _) {
                if (provider.isLoading && provider.products.isEmpty) {
                  return const LoadingIndicator();
                }
                if (provider.error != null && provider.products.isEmpty) {
                  return EmptyState(
                    title: 'Could not load products',
                    subtitle: provider.error!,
                    actionLabel: 'Retry',
                    onAction: () => provider.loadProducts(approvalStatus: _status),
                  );
                }
                if (provider.products.isEmpty) {
                  return EmptyState(
                    title: 'No products found',
                    subtitle: 'Add a single product or upload a CSV prepared on your PC.',
                    actionLabel: 'Add Product',
                    onAction: () => context.push('/seller/products/new'),
                  );
                }

                return RefreshIndicator(
                  onRefresh: () => provider.loadProducts(approvalStatus: _status),
                  child: ListView.separated(
                    padding: const EdgeInsets.fromLTRB(AppSizes.lg, AppSizes.sm, AppSizes.lg, 88),
                    itemCount: provider.products.length,
                    separatorBuilder: (_, __) => const SizedBox(height: AppSizes.xs),
                    itemBuilder: (_, i) {
                      final p = provider.products[i];
                      return SellerProductCard(
                        product: p,
                        onEdit: () => context.push('/seller/products/${p.productId}/edit'),
                        onSubmit: () async {
                          final err = await provider.submitProduct(p.productId);
                          if (!context.mounted) return;
                          AppHelpers.showSnackBar(
                            context,
                            err ?? 'Submitted "${p.name}" for Admin review!',
                            isError: err != null,
                          );
                        },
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
          ),
        ],
      ),
    );
  }
}
