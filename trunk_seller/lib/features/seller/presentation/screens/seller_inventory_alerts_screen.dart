import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../../../core/constants/app_colors.dart';
import '../../../../core/constants/app_sizes.dart';
import '../../../../core/utils/helpers.dart';
import '../../../../shared/widgets/empty_state.dart';
import '../../../../shared/widgets/loading_indicator.dart';
import '../providers/seller_provider.dart';

class SellerInventoryAlertsScreen extends StatefulWidget {
  const SellerInventoryAlertsScreen({super.key});

  @override
  State<SellerInventoryAlertsScreen> createState() => _SellerInventoryAlertsScreenState();
}

class _SellerInventoryAlertsScreenState extends State<SellerInventoryAlertsScreen> {
  String _status = 'open';

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) context.read<SellerProvider>().loadInventoryAlerts(status: _status);
    });
  }

  String _alertLabel(String type) {
    switch (type) {
      case 'out_of_stock':
        return 'Out of Stock';
      case 'expiry_soon':
        return 'Expiring Soon';
      case 'low_stock':
      default:
        return 'Low Stock';
    }
  }

  Color _alertColor(String type) {
    switch (type) {
      case 'out_of_stock':
        return AppColors.danger;
      case 'expiry_soon':
        return Colors.deepOrange;
      case 'low_stock':
      default:
        return AppColors.warning;
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('Inventory Alerts'),
      ),
      body: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(AppSizes.lg, AppSizes.sm, AppSizes.lg, AppSizes.xs),
            child: SegmentedButton<String>(
              segments: const [
                ButtonSegment(value: 'open', label: Text('Open')),
                ButtonSegment(value: 'resolved', label: Text('Resolved')),
                ButtonSegment(value: 'all', label: Text('All')),
              ],
              selected: {_status},
              onSelectionChanged: (s) {
                setState(() => _status = s.first);
                context.read<SellerProvider>().loadInventoryAlerts(status: _status);
              },
            ),
          ),
          Expanded(
            child: Consumer<SellerProvider>(
              builder: (context, provider, _) {
                if (provider.isLoading && provider.inventoryAlerts.isEmpty) {
                  return const LoadingIndicator();
                }
                if (provider.inventoryAlerts.isEmpty) {
                  return EmptyState(
                    title: _status == 'open' ? 'No open alerts' : 'No alerts found',
                    subtitle: 'All stock levels are looking healthy.',
                  );
                }

                return RefreshIndicator(
                  onRefresh: () => provider.loadInventoryAlerts(status: _status),
                  child: ListView.separated(
                    padding: const EdgeInsets.all(AppSizes.lg),
                    itemCount: provider.inventoryAlerts.length,
                    separatorBuilder: (_, __) => const SizedBox(height: AppSizes.xs),
                    itemBuilder: (_, i) {
                      final a = provider.inventoryAlerts[i];
                      final color = _alertColor(a.alertType);
                      return Card(
                        child: ListTile(
                          leading: CircleAvatar(
                            backgroundColor: color.withOpacity(0.12),
                            child: Icon(Icons.warning_amber_rounded, color: color),
                          ),
                          title: Text(a.productName, style: const TextStyle(fontWeight: FontWeight.w600)),
                          subtitle: Text(
                            '${_alertLabel(a.alertType)} • Stock: ${a.stockQty} (Threshold: ${a.threshold})'
                            '${a.sku != null ? '\nSKU: ${a.sku}' : ''}',
                          ),
                          isThreeLine: a.sku != null,
                          trailing: a.isResolved
                              ? const Chip(label: Text('Resolved'))
                              : TextButton(
                                  onPressed: () async {
                                    final err = await provider.resolveInventoryAlert(a.id, status: _status);
                                    if (!context.mounted) return;
                                    AppHelpers.showSnackBar(
                                      context,
                                      err ?? 'Alert resolved.',
                                      isError: err != null,
                                    );
                                  },
                                  child: const Text('Resolve'),
                                ),
                        ),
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
