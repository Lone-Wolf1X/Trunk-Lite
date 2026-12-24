import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:provider/provider.dart';
import '../../../../core/constants/app_colors.dart';
import '../../../../core/constants/app_sizes.dart';
import '../../../../core/utils/formatters.dart';
import '../../../../core/utils/helpers.dart';
import '../../../../shared/widgets/app_button.dart';
import '../../../../shared/widgets/error_state.dart';
import '../../../../shared/widgets/loading_indicator.dart';
import '../../data/order_models.dart';
import '../providers/orders_provider.dart';
import '../widgets/status_timeline.dart';

class OrderDetailScreen extends StatefulWidget {
  final int orderId;

  const OrderDetailScreen({super.key, required this.orderId});

  @override
  State<OrderDetailScreen> createState() => _OrderDetailScreenState();
}

class _OrderDetailScreenState extends State<OrderDetailScreen> {
  Order? _order;
  bool _loading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final o = await context.read<OrdersProvider>().getDetail(widget.orderId);
      if (!mounted) return;
      setState(() {
        _order = o;
        _loading = false;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _error = e.toString();
        _loading = false;
      });
    }
  }

  Future<void> _cancel() async {
    final ok = await AppHelpers.showConfirmDialog(
      context,
      'Cancel Order',
      'Are you sure you want to cancel this order?',
    );
    if (!ok || !mounted) return;

    final err = await context.read<OrdersProvider>().cancelOrder(widget.orderId);
    if (!mounted) return;
    if (err != null) {
      AppHelpers.showSnackBar(context, err, isError: true);
    } else {
      AppHelpers.showSnackBar(context, 'Order cancelled.');
      await _load();
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Order Details')),
      body: _loading
          ? const LoadingIndicator()
          : (_error != null || _order == null)
              ? ErrorState(message: _error ?? 'Order not found.', onRetry: _load)
              : SingleChildScrollView(
                  padding: const EdgeInsets.all(AppSizes.lg),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      Row(
                        children: [
                          Text(
                            _order!.orderNo,
                            style: const TextStyle(fontSize: AppSizes.fontXl, fontWeight: FontWeight.w700),
                          ),
                          IconButton(
                            icon: const Icon(Icons.copy, size: 18),
                            onPressed: () {
                              Clipboard.setData(ClipboardData(text: _order!.orderNo));
                              AppHelpers.showSnackBar(context, 'Order number copied.');
                            },
                          ),
                        ],
                      ),
                      if (_order!.createdAt != null)
                        Text(
                          Formatters.formatDateTime(_order!.createdAt!),
                          style: const TextStyle(color: AppColors.textMuted, fontSize: AppSizes.fontXs),
                        ),
                      const SizedBox(height: AppSizes.lg),
                      StatusTimeline(currentStatus: _order!.orderStatus),
                      const SizedBox(height: AppSizes.xl),
                      const Text('Items', style: TextStyle(fontSize: AppSizes.fontLg, fontWeight: FontWeight.w700)),
                      const SizedBox(height: AppSizes.sm),
                      ..._order!.items.map((it) => Card(
                            child: ListTile(
                              title: Text(it.productName, style: const TextStyle(fontWeight: FontWeight.w600)),
                              subtitle: Text('Qty: ${it.quantity} × ${Formatters.formatPrice(it.unitPriceNpr)}'),
                              trailing: Text(
                                Formatters.formatPrice(it.totalPriceNpr),
                                style: const TextStyle(fontWeight: FontWeight.w700),
                              ),
                            ),
                          )),
                      const SizedBox(height: AppSizes.lg),
                      Card(
                        child: Padding(
                          padding: const EdgeInsets.all(AppSizes.md),
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              const Text('Shipping & Payment', style: TextStyle(fontWeight: FontWeight.w700)),
                              const SizedBox(height: AppSizes.xs),
                              Text('${_order!.customerName ?? ''} • ${_order!.customerPhone ?? ''}'),
                              Text('${_order!.shippingAddress ?? ''}, ${_order!.shippingCity ?? ''}'),
                              const SizedBox(height: AppSizes.xs),
                              Text('Payment: ${_order!.paymentMode.toUpperCase()} (${_order!.paymentStatus})'),
                              if (_order!.courierName != null)
                                Text('Courier: ${_order!.courierName} (${_order!.trackingCode ?? ''})'),
                            ],
                          ),
                        ),
                      ),
                      const SizedBox(height: AppSizes.md),
                      Card(
                        child: Padding(
                          padding: const EdgeInsets.all(AppSizes.md),
                          child: Column(
                            children: [
                              Row(
                                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                                children: [
                                  const Text('Subtotal'),
                                  Text(Formatters.formatPrice(_order!.subtotalNpr)),
                                ],
                              ),
                              Row(
                                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                                children: [
                                  const Text('Shipping'),
                                  Text(Formatters.formatPrice(_order!.shippingNpr)),
                                ],
                              ),
                              const Divider(),
                              Row(
                                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                                children: [
                                  const Text('Total', style: TextStyle(fontWeight: FontWeight.w700)),
                                  Text(
                                    Formatters.formatPrice(_order!.totalNpr),
                                    style: const TextStyle(fontWeight: FontWeight.w700, color: AppColors.primary),
                                  ),
                                ],
                              ),
                            ],
                          ),
                        ),
                      ),
                      if (_order!.orderStatus == 'pending') ...[
                        const SizedBox(height: AppSizes.lg),
                        AppButton(
                          label: 'Cancel Order',
                          variant: AppButtonVariant.danger,
                          onPressed: _cancel,
                        ),
                      ],
                    ],
                  ),
                ),
    );
  }
}
