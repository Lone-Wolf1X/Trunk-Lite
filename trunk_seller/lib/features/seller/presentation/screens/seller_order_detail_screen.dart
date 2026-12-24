import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../../../core/constants/app_colors.dart';
import '../../../../core/constants/app_sizes.dart';
import '../../../../core/utils/formatters.dart';
import '../../../../core/utils/helpers.dart';
import '../../../../shared/widgets/app_button.dart';
import '../../../../shared/widgets/empty_state.dart';
import '../providers/seller_provider.dart';

class SellerOrderDetailScreen extends StatefulWidget {
  final int orderId;

  const SellerOrderDetailScreen({super.key, required this.orderId});

  @override
  State<SellerOrderDetailScreen> createState() => _SellerOrderDetailScreenState();
}

class _SellerOrderDetailScreenState extends State<SellerOrderDetailScreen> {
  Future<void> _updateStatus(String status, {String? courier, String? tracking}) async {
    final err = await context.read<SellerProvider>().updateOrderStatus(
          widget.orderId,
          status,
          courier: courier,
          trackingId: tracking,
        );
    if (!mounted) return;
    AppHelpers.showSnackBar(context, err ?? 'Order status updated to $status.', isError: err != null);
  }

  void _showDispatchDialog() {
    final courierCtrl = TextEditingController();
    final trackCtrl = TextEditingController();
    showDialog<void>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Dispatch Order'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            TextField(controller: courierCtrl, decoration: const InputDecoration(labelText: 'Courier Name')),
            const SizedBox(height: AppSizes.sm),
            TextField(controller: trackCtrl, decoration: const InputDecoration(labelText: 'Tracking ID')),
          ],
        ),
        actions: [
          TextButton(onPressed: () => Navigator.of(ctx).pop(), child: const Text('Cancel')),
          ElevatedButton(
            onPressed: () {
              Navigator.of(ctx).pop();
              _updateStatus('dispatched', courier: courierCtrl.text.trim(), tracking: trackCtrl.text.trim());
            },
            child: const Text('Dispatch'),
          ),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final order = context.watch<SellerProvider>().orders.where((o) => o.orderId == widget.orderId).firstOrNull;
    if (order == null) {
      return Scaffold(appBar: AppBar(title: const Text('Order Detail')), body: const EmptyState(title: 'Order not found'));
    }

    return Scaffold(
      appBar: AppBar(title: Text(order.orderNo)),
      body: SingleChildScrollView(
        padding: const EdgeInsets.all(AppSizes.lg),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Card(
              child: Padding(
                padding: const EdgeInsets.all(AppSizes.md),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text('Customer: ${order.customerName ?? 'Guest'}', style: const TextStyle(fontWeight: FontWeight.w600)),
                    Text('Status: ${Formatters.formatOrderStatus(order.orderStatus)}'),
                    if (order.courierName != null) Text('Courier: ${order.courierName} (${order.trackingCode ?? ''})'),
                    Text('Total: ${Formatters.formatPrice(order.totalNpr)}', style: const TextStyle(fontWeight: FontWeight.w700, color: AppColors.primary)),
                  ],
                ),
              ),
            ),
            const SizedBox(height: AppSizes.md),
            const Text('Your Items', style: TextStyle(fontWeight: FontWeight.w700)),
            const SizedBox(height: AppSizes.sm),
            ...order.items.map((it) => Card(
                  child: ListTile(
                    title: Text(it.productName),
                    subtitle: Text('Qty: ${it.quantity} × ${Formatters.formatPrice(it.unitPriceNpr)}'),
                    trailing: Text(Formatters.formatPrice(it.sellerEarningNpr), style: const TextStyle(fontWeight: FontWeight.w700, color: AppColors.success)),
                  ),
                )),
            const SizedBox(height: AppSizes.lg),
            if (order.orderStatus == 'pending')
              AppButton(label: 'Confirm Order', onPressed: () => _updateStatus('confirmed')),
            if (order.orderStatus == 'confirmed' || order.orderStatus == 'packed')
              AppButton(label: 'Pack & Dispatch', onPressed: _showDispatchDialog),
            if (order.orderStatus == 'dispatched')
              AppButton(label: 'Mark Delivered', onPressed: () => _updateStatus('delivered')),
          ],
        ),
      ),
    );
  }
}
