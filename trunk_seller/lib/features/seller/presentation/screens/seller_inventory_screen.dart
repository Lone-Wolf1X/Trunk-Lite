import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:provider/provider.dart';
import '../../../../core/constants/app_colors.dart';
import '../../../../core/constants/app_sizes.dart';
import '../../../../core/utils/formatters.dart';
import '../../../../core/utils/helpers.dart';
import '../../../../shared/widgets/empty_state.dart';
import '../../../../shared/widgets/loading_indicator.dart';
import '../../data/seller_models.dart';
import '../providers/seller_provider.dart';

class SellerInventoryScreen extends StatefulWidget {
  const SellerInventoryScreen({super.key});

  @override
  State<SellerInventoryScreen> createState() => _SellerInventoryScreenState();
}

class _SellerInventoryScreenState extends State<SellerInventoryScreen> {
  String _filter = 'all';

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) context.read<SellerProvider>().loadInventory(filter: _filter);
    });
  }

  void _setFilter(String filter) {
    setState(() => _filter = filter);
    context.read<SellerProvider>().loadInventory(filter: filter);
  }

  void _showRestockDialog(InventoryItem item) {
    final qtyCtrl = TextEditingController(text: '10');
    final costCtrl = TextEditingController(
      text: item.costPriceNpr != null ? item.costPriceNpr!.toStringAsFixed(0) : '',
    );
    final batchCtrl = TextEditingController();
    final expiryCtrl = TextEditingController();
    final notesCtrl = TextEditingController(text: 'Manual restock');

    showDialog<void>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text('Restock ${item.name}'),
        content: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              TextField(
                controller: qtyCtrl,
                keyboardType: TextInputType.number,
                decoration: const InputDecoration(labelText: 'Quantity to add *'),
              ),
              const SizedBox(height: AppSizes.sm),
              TextField(
                controller: costCtrl,
                keyboardType: const TextInputType.numberWithOptions(decimal: true),
                decoration: const InputDecoration(labelText: 'Cost Price (NPR, optional)'),
              ),
              const SizedBox(height: AppSizes.sm),
              TextField(
                controller: batchCtrl,
                decoration: const InputDecoration(labelText: 'Batch No (optional)'),
              ),
              const SizedBox(height: AppSizes.sm),
              TextField(
                controller: expiryCtrl,
                readOnly: true,
                decoration: const InputDecoration(
                  labelText: 'Expiry Date (optional)',
                  hintText: 'YYYY-MM-DD',
                  suffixIcon: Icon(Icons.calendar_today_outlined, size: 18),
                ),
                onTap: () async {
                  final picked = await showDatePicker(
                    context: ctx,
                    initialDate: DateTime.now().add(const Duration(days: 90)),
                    firstDate: DateTime.now(),
                    lastDate: DateTime.now().add(const Duration(days: 3650)),
                  );
                  if (picked != null) {
                    expiryCtrl.text =
                        '${picked.year}-${picked.month.toString().padLeft(2, '0')}-${picked.day.toString().padLeft(2, '0')}';
                  }
                },
              ),
              const SizedBox(height: AppSizes.sm),
              TextField(
                controller: notesCtrl,
                decoration: const InputDecoration(labelText: 'Notes / Reason'),
              ),
            ],
          ),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.of(ctx).pop(), child: const Text('Cancel')),
          ElevatedButton(
            onPressed: () async {
              final q = int.tryParse(qtyCtrl.text.trim()) ?? 0;
              if (q <= 0) return;
              Navigator.of(ctx).pop();
              final err = await context.read<SellerProvider>().restock(
                    item.productId,
                    q,
                    notesCtrl.text.trim(),
                    batchNo: batchCtrl.text.trim(),
                    costPriceNpr: double.tryParse(costCtrl.text.trim()),
                    expiryDate: expiryCtrl.text.trim(),
                    currentFilter: _filter,
                  );
              if (!mounted) return;
              AppHelpers.showSnackBar(context, err ?? 'Batch restocked.', isError: err != null);
            },
            child: const Text('Restock'),
          ),
        ],
      ),
    );
  }

  void _showAdjustDialog(InventoryItem item) {
    final qtyCtrl = TextEditingController(text: '-1');
    final reasonCtrl = TextEditingController(text: 'Damaged / Shrinkage');

    showDialog<void>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text('Adjust ${item.name}'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text('Current Stock: ${item.stockQty}', style: const TextStyle(fontWeight: FontWeight.w600)),
            const SizedBox(height: AppSizes.sm),
            TextField(
              controller: qtyCtrl,
              keyboardType: const TextInputType.numberWithOptions(signed: true),
              decoration: const InputDecoration(
                labelText: 'Quantity Change (e.g. -2 or +5)',
              ),
            ),
            const SizedBox(height: AppSizes.sm),
            TextField(
              controller: reasonCtrl,
              decoration: const InputDecoration(labelText: 'Reason *'),
            ),
          ],
        ),
        actions: [
          TextButton(onPressed: () => Navigator.of(ctx).pop(), child: const Text('Cancel')),
          ElevatedButton(
            onPressed: () async {
              final q = int.tryParse(qtyCtrl.text.trim()) ?? 0;
              if (q == 0) return;
              Navigator.of(ctx).pop();
              final err = await context.read<SellerProvider>().adjustStock(
                    item.productId,
                    q,
                    reasonCtrl.text.trim(),
                    currentFilter: _filter,
                  );
              if (!mounted) return;
              AppHelpers.showSnackBar(context, err ?? 'Stock adjusted.', isError: err != null);
            },
            child: const Text('Apply'),
          ),
        ],
      ),
    );
  }

  void _showHistoryModal(InventoryItem item) {
    showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      builder: (ctx) => DraggableScrollableSheet(
        initialChildSize: 0.72,
        minChildSize: 0.45,
        maxChildSize: 0.92,
        expand: false,
        builder: (_, scrollCtrl) => DefaultTabController(
          length: 2,
          child: Column(
            children: [
              Padding(
                padding: const EdgeInsets.fromLTRB(AppSizes.lg, AppSizes.md, AppSizes.sm, 0),
                child: Row(
                  children: [
                    Expanded(
                      child: Text(
                        'History • ${item.name}',
                        style: const TextStyle(fontSize: AppSizes.fontLg, fontWeight: FontWeight.w700),
                        overflow: TextOverflow.ellipsis,
                      ),
                    ),
                    IconButton(
                      icon: const Icon(Icons.close),
                      onPressed: () => Navigator.of(ctx).pop(),
                    ),
                  ],
                ),
              ),
              const TabBar(
                tabs: [
                  Tab(text: 'Stock Logs'),
                  Tab(text: 'Batches'),
                ],
              ),
              Expanded(
                child: FutureBuilder<(List<InventoryLog>, List<InventoryBatch>)>(
                  future: context.read<SellerProvider>().getInventoryHistory(item.productId),
                  builder: (_, snap) {
                    if (snap.connectionState == ConnectionState.waiting) {
                      return const LoadingIndicator();
                    }
                    if (snap.hasError) {
                      return Center(child: Text('Failed to load history: ${snap.error}'));
                    }
                    final (logs, batches) = snap.data ?? (const <InventoryLog>[], const <InventoryBatch>[]);
                    return TabBarView(
                      children: [
                        logs.isEmpty
                            ? const EmptyState(title: 'No stock logs yet')
                            : ListView.separated(
                                controller: scrollCtrl,
                                padding: const EdgeInsets.all(AppSizes.md),
                                itemCount: logs.length,
                                separatorBuilder: (_, __) => const Divider(height: 1),
                                itemBuilder: (_, i) {
                                  final l = logs[i];
                                  final pos = l.quantityChange >= 0;
                                  return ListTile(
                                    dense: true,
                                    leading: CircleAvatar(
                                      radius: 16,
                                      backgroundColor: (pos ? AppColors.success : AppColors.danger).withOpacity(0.12),
                                      child: Text(
                                        pos ? '+${l.quantityChange}' : '${l.quantityChange}',
                                        style: TextStyle(
                                          fontSize: 11,
                                          fontWeight: FontWeight.w700,
                                          color: pos ? AppColors.success : AppColors.danger,
                                        ),
                                      ),
                                    ),
                                    title: Text(l.reason ?? l.changeType),
                                    subtitle: Text('${l.quantityBefore} → ${l.quantityAfter} • ${l.createdAt ?? ''}'),
                                  );
                                },
                              ),
                        batches.isEmpty
                            ? const EmptyState(title: 'No batches recorded')
                            : ListView.separated(
                                controller: scrollCtrl,
                                padding: const EdgeInsets.all(AppSizes.md),
                                itemCount: batches.length,
                                separatorBuilder: (_, __) => const Divider(height: 1),
                                itemBuilder: (_, i) {
                                  final b = batches[i];
                                  return ListTile(
                                    dense: true,
                                    title: Text('${b.batchNo} (Qty: ${b.quantity})'),
                                    subtitle: Text(
                                      '${b.costPriceNpr != null ? 'Cost: ${Formatters.formatPrice(b.costPriceNpr!)} • ' : ''}'
                                      '${b.expiryDate != null ? 'Exp: ${b.expiryDate}' : 'No expiry'}',
                                    ),
                                  );
                                },
                              ),
                      ],
                    );
                  },
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _kpiChip(String label, String value, Color color) {
    return Container(
      width: 118,
      padding: const EdgeInsets.all(AppSizes.sm),
      decoration: BoxDecoration(
        color: color.withOpacity(0.08),
        borderRadius: BorderRadius.circular(AppSizes.radiusMd),
        border: Border.all(color: color.withOpacity(0.25)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        mainAxisAlignment: MainAxisAlignment.center,
        children: [
          Text(value, style: TextStyle(fontSize: AppSizes.fontLg, fontWeight: FontWeight.w700, color: color)),
          const SizedBox(height: 2),
          Text(label, style: const TextStyle(fontSize: 11, color: AppColors.textSecondary), maxLines: 1, overflow: TextOverflow.ellipsis),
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
          Consumer<SellerProvider>(
            builder: (_, provider, __) {
              final alerts = provider.inventoryKpis.openAlertsCount;
              return IconButton(
                tooltip: 'Inventory Alerts',
                icon: Badge(
                  isLabelVisible: alerts > 0,
                  label: Text('$alerts'),
                  child: const Icon(Icons.notifications_active_outlined),
                ),
                onPressed: () => context.push('/seller/inventory/alerts'),
              );
            },
          ),
        ],
      ),
      body: Consumer<SellerProvider>(
        builder: (context, provider, _) {
          final kpis = provider.inventoryKpis;

          return Column(
            children: [
              SizedBox(
                height: 76,
                child: ListView(
                  scrollDirection: Axis.horizontal,
                  padding: const EdgeInsets.fromLTRB(AppSizes.lg, AppSizes.sm, AppSizes.lg, 0),
                  children: [
                    _kpiChip('Total Units', '${kpis.totalStockUnits}', AppColors.primary),
                    const SizedBox(width: AppSizes.sm),
                    _kpiChip('Low Stock', '${kpis.lowStockCount}', AppColors.warning),
                    const SizedBox(width: AppSizes.sm),
                    _kpiChip('Out of Stock', '${kpis.outOfStockCount}', AppColors.danger),
                    const SizedBox(width: AppSizes.sm),
                    _kpiChip('Expiring Soon', '${kpis.expiringSoonCount}', Colors.deepOrange),
                    const SizedBox(width: AppSizes.sm),
                    _kpiChip('Stock Value', Formatters.formatPrice(kpis.inventoryValueNpr), AppColors.success),
                  ],
                ),
              ),
              SizedBox(
                height: 48,
                child: ListView(
                  scrollDirection: Axis.horizontal,
                  padding: const EdgeInsets.symmetric(horizontal: AppSizes.lg, vertical: 6),
                  children: [
                    for (final tab in const [
                      ('all', 'All'),
                      ('low', 'Low'),
                      ('out', 'Out'),
                      ('expiring', 'Expiring'),
                    ])
                      Padding(
                        padding: const EdgeInsets.only(right: AppSizes.xs),
                        child: ChoiceChip(
                          label: Text(tab.$2),
                          selected: _filter == tab.$1,
                          onSelected: (_) => _setFilter(tab.$1),
                        ),
                      ),
                  ],
                ),
              ),
              Expanded(
                child: provider.isLoading && provider.inventory.isEmpty
                    ? const LoadingIndicator()
                    : provider.inventory.isEmpty
                        ? const EmptyState(title: 'No inventory items')
                        : RefreshIndicator(
                            onRefresh: () => provider.loadInventory(filter: _filter),
                            child: ListView.separated(
                              padding: const EdgeInsets.all(AppSizes.lg),
                              itemCount: provider.inventory.length,
                              separatorBuilder: (_, __) => const SizedBox(height: AppSizes.xs),
                              itemBuilder: (_, i) {
                                final item = provider.inventory[i];
                                final statusColor = item.outOfStock
                                    ? AppColors.danger
                                    : (item.lowStock ? AppColors.warning : AppColors.success);
                                return Card(
                                  child: Padding(
                                    padding: const EdgeInsets.all(AppSizes.md),
                                    child: Column(
                                      crossAxisAlignment: CrossAxisAlignment.start,
                                      children: [
                                        Row(
                                          children: [
                                            Expanded(
                                              child: Column(
                                                crossAxisAlignment: CrossAxisAlignment.start,
                                                children: [
                                                  Text(item.name, style: const TextStyle(fontWeight: FontWeight.w700)),
                                                  const SizedBox(height: 2),
                                                  Text(
                                                    'SKU: ${item.sku ?? '-'} • Threshold: ${item.lowStockThreshold}'
                                                    '${item.nearestExpiry != null ? ' • Exp: ${item.nearestExpiry}' : ''}',
                                                    style: const TextStyle(fontSize: 12, color: AppColors.textSecondary),
                                                  ),
                                                ],
                                              ),
                                            ),
                                            Container(
                                              padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                                              decoration: BoxDecoration(
                                                color: statusColor.withOpacity(0.12),
                                                borderRadius: BorderRadius.circular(AppSizes.radiusSm),
                                              ),
                                              child: Text(
                                                '${item.stockQty} in stock',
                                                style: TextStyle(fontWeight: FontWeight.w700, fontSize: 12, color: statusColor),
                                              ),
                                            ),
                                          ],
                                        ),
                                        const SizedBox(height: AppSizes.xs),
                                        Row(
                                          mainAxisAlignment: MainAxisAlignment.end,
                                          children: [
                                            TextButton.icon(
                                              onPressed: () => _showHistoryModal(item),
                                              icon: const Icon(Icons.history, size: 16),
                                              label: const Text('History'),
                                            ),
                                            TextButton.icon(
                                              onPressed: () => _showAdjustDialog(item),
                                              icon: const Icon(Icons.tune, size: 16),
                                              label: const Text('Adjust'),
                                            ),
                                            TextButton.icon(
                                              onPressed: () => _showRestockDialog(item),
                                              icon: const Icon(Icons.add_box_outlined, size: 16),
                                              label: const Text('Restock'),
                                            ),
                                          ],
                                        ),
                                      ],
                                    ),
                                  ),
                                );
                              },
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
