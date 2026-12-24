import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../../../core/constants/app_colors.dart';
import '../../../../core/constants/app_sizes.dart';
import '../../../../core/utils/helpers.dart';
import '../../../../shared/widgets/empty_state.dart';
import '../../../../shared/widgets/loading_indicator.dart';
import '../providers/seller_provider.dart';

class SellerInventoryScreen extends StatefulWidget {
  const SellerInventoryScreen({super.key});

  @override
  State<SellerInventoryScreen> createState() => _SellerInventoryScreenState();
}

class _SellerInventoryScreenState extends State<SellerInventoryScreen> {
  bool _lowOnly = false;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) context.read<SellerProvider>().loadInventory();
    });
  }

  void _showRestockDialog(int productId, String name) {
    final qtyCtrl = TextEditingController(text: '10');
    final reasonCtrl = TextEditingController(text: 'Manual restock');
    showDialog<void>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text('Restock $name'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            TextField(controller: qtyCtrl, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Quantity to add')),
            const SizedBox(height: AppSizes.sm),
            TextField(controller: reasonCtrl, decoration: const InputDecoration(labelText: 'Reason')),
          ],
        ),
        actions: [
          TextButton(onPressed: () => Navigator.of(ctx).pop(), child: const Text('Cancel')),
          ElevatedButton(
            onPressed: () async {
              final q = int.tryParse(qtyCtrl.text.trim()) ?? 0;
              if (q <= 0) return;
              Navigator.of(ctx).pop();
              final err = await context.read<SellerProvider>().restock(productId, q, reasonCtrl.text.trim());
              if (!mounted) return;
              AppHelpers.showSnackBar(context, err ?? 'Stock updated.', isError: err != null);
            },
            child: const Text('Restock'),
          ),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('Inventory'),
        actions: [
          FilterChip(
            label: const Text('Low Stock'),
            selected: _lowOnly,
            onSelected: (v) {
              setState(() => _lowOnly = v);
              context.read<SellerProvider>().loadInventory(lowStock: v);
            },
          ),
          const SizedBox(width: AppSizes.sm),
        ],
      ),
      body: Consumer<SellerProvider>(
        builder: (context, provider, _) {
          if (provider.isLoading && provider.inventory.isEmpty) return const LoadingIndicator();
          if (provider.inventory.isEmpty) return const EmptyState(title: 'No inventory items');

          return ListView.separated(
            padding: const EdgeInsets.all(AppSizes.lg),
            itemCount: provider.inventory.length,
            separatorBuilder: (_, __) => const SizedBox(height: AppSizes.xs),
            itemBuilder: (_, i) {
              final item = provider.inventory[i];
              return Card(
                child: ListTile(
                  title: Text(item.name, style: const TextStyle(fontWeight: FontWeight.w600)),
                  subtitle: Text('SKU: ${item.sku ?? '-'} • Stock: ${item.stockQty}'),
                  trailing: Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      if (item.lowStock)
                        const Padding(
                          padding: EdgeInsets.only(right: 8),
                          child: Icon(Icons.warning_amber_rounded, color: AppColors.warning),
                        ),
                      TextButton(
                        onPressed: () => _showRestockDialog(item.productId, item.name),
                        child: const Text('Restock'),
                      ),
                    ],
                  ),
                ),
              );
            },
          );
        },
      ),
    );
  }
}
