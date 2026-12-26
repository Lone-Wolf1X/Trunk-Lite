import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:provider/provider.dart';
import 'package:url_launcher/url_launcher.dart';
import '../../../../core/constants/app_colors.dart';
import '../../../../core/constants/app_sizes.dart';
import '../../../../core/utils/formatters.dart';
import '../../../../core/utils/helpers.dart';
import '../../../../shared/widgets/app_button.dart';
import '../../../../shared/widgets/empty_state.dart';
import '../../data/seller_models.dart';
import '../providers/seller_provider.dart';

class SellerOrderDetailScreen extends StatefulWidget {
  final int orderId;

  const SellerOrderDetailScreen({super.key, required this.orderId});

  @override
  State<SellerOrderDetailScreen> createState() => _SellerOrderDetailScreenState();
}

class _SellerOrderDetailScreenState extends State<SellerOrderDetailScreen> {
  static const List<String> _couriers = [
    'Pathao Parcel',
    'Upaya City Cargo',
    'Nepal Can Move',
    'Aramex Nepal',
    'Self Delivery',
    'Other',
  ];

  static const List<String> _eventTypes = [
    'packed',
    'picked_up',
    'in_transit',
    'out_for_delivery',
    'delivered',
    'exception',
  ];

  Future<void> _updateStatus(
    String status, {
    String? courier,
    String? tracking,
    String? trackingUrl,
    String? deliveryEstimate,
  }) async {
    final err = await context.read<SellerProvider>().updateOrderStatus(
          widget.orderId,
          status,
          courier: courier,
          trackingId: tracking,
          trackingUrl: trackingUrl,
          deliveryEstimate: deliveryEstimate,
        );
    if (!mounted) return;
    AppHelpers.showSnackBar(
      context,
      err ?? 'Order status updated to ${Formatters.formatOrderStatus(status)}.',
      isError: err != null,
    );
  }

  Future<void> _addTrackingEvent({
    required String eventType,
    required String eventTitle,
    String? eventDescription,
    String? location,
  }) async {
    final err = await context.read<SellerProvider>().addTrackingEvent(
          widget.orderId,
          eventType: eventType,
          eventTitle: eventTitle,
          eventDescription: eventDescription,
          location: location,
        );
    if (!mounted) return;
    AppHelpers.showSnackBar(
      context,
      err ?? 'Tracking event added.',
      isError: err != null,
    );
  }

  void _showDispatchDialog() {
    String selectedCourier = _couriers.first;
    final customCourierCtrl = TextEditingController();
    final trackCtrl = TextEditingController();
    final urlCtrl = TextEditingController();
    final estimateCtrl = TextEditingController();

    showDialog<void>(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setDialogState) => AlertDialog(
          title: const Text('Dispatch Order'),
          content: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                DropdownButtonFormField<String>(
                  value: selectedCourier,
                  decoration: const InputDecoration(labelText: 'Courier'),
                  items: _couriers
                      .map((c) => DropdownMenuItem(value: c, child: Text(c)))
                      .toList(),
                  onChanged: (val) {
                    if (val != null) {
                      setDialogState(() => selectedCourier = val);
                    }
                  },
                ),
                if (selectedCourier == 'Other') ...[
                  const SizedBox(height: AppSizes.sm),
                  TextField(
                    controller: customCourierCtrl,
                    decoration: const InputDecoration(labelText: 'Custom Courier Name'),
                  ),
                ],
                const SizedBox(height: AppSizes.sm),
                TextField(
                  controller: trackCtrl,
                  decoration: const InputDecoration(labelText: 'Tracking Code'),
                ),
                const SizedBox(height: AppSizes.sm),
                TextField(
                  controller: urlCtrl,
                  decoration: const InputDecoration(
                    labelText: 'Tracking URL (optional)',
                    hintText: 'https://...',
                  ),
                  keyboardType: TextInputType.url,
                ),
                const SizedBox(height: AppSizes.sm),
                TextField(
                  controller: estimateCtrl,
                  decoration: const InputDecoration(
                    labelText: 'Delivery Estimate (optional)',
                    hintText: 'e.g. 2-3 business days',
                  ),
                ),
              ],
            ),
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.of(ctx).pop(),
              child: const Text('Cancel'),
            ),
            ElevatedButton(
              onPressed: () {
                final courierName = selectedCourier == 'Other'
                    ? customCourierCtrl.text.trim()
                    : selectedCourier;
                Navigator.of(ctx).pop();
                _updateStatus(
                  'dispatched',
                  courier: courierName,
                  tracking: trackCtrl.text.trim(),
                  trackingUrl: urlCtrl.text.trim(),
                  deliveryEstimate: estimateCtrl.text.trim(),
                );
              },
              child: const Text('Mark Dispatched'),
            ),
          ],
        ),
      ),
    );
  }

  void _showAddTrackingEventDialog() {
    String selectedType = 'in_transit';
    final titleCtrl = TextEditingController();
    final descCtrl = TextEditingController();
    final locCtrl = TextEditingController();

    showDialog<void>(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setDialogState) => AlertDialog(
          title: const Text('Add Tracking Event'),
          content: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Text(
                  'Quick Presets',
                  style: TextStyle(fontSize: 12, fontWeight: FontWeight.w700, color: AppColors.textMuted),
                ),
                const SizedBox(height: 6),
                Wrap(
                  spacing: 6,
                  runSpacing: 6,
                  children: [
                    ('picked', 'Packaging'),
                    ('picked', 'Courier Partner Assigned'),
                    ('picked', 'Dispatched by Seller'),
                    ('in_transit', 'Logistics Hub Processing'),
                    ('in_transit', 'In Transit'),
                    ('in_transit', 'Received at Destination Hub'),
                    ('out_for_delivery', 'Out for Delivery'),
                    ('delivered', 'Delivered'),
                  ].map((preset) {
                    return ActionChip(
                      label: Text(preset.$2, style: const TextStyle(fontSize: 11)),
                      onPressed: () {
                        setDialogState(() {
                          selectedType = preset.$1;
                          titleCtrl.text = preset.$2;
                        });
                      },
                    );
                  }).toList(),
                ),
                const SizedBox(height: AppSizes.sm),
                DropdownButtonFormField<String>(
                  value: selectedType,
                  decoration: const InputDecoration(labelText: 'Event Type'),
                  items: _eventTypes
                      .map((t) => DropdownMenuItem(
                            value: t,
                            child: Text(Formatters.formatOrderStatus(t)),
                          ))
                      .toList(),
                  onChanged: (val) {
                    if (val != null) {
                      setDialogState(() => selectedType = val);
                    }
                  },
                ),
                const SizedBox(height: AppSizes.sm),
                TextField(
                  controller: titleCtrl,
                  decoration: const InputDecoration(
                    labelText: 'Event Title *',
                    hintText: 'e.g. Arrived at Kathmandu Hub',
                  ),
                ),
                const SizedBox(height: AppSizes.sm),
                TextField(
                  controller: descCtrl,
                  decoration: const InputDecoration(
                    labelText: 'Description (optional)',
                  ),
                  maxLines: 2,
                ),
                const SizedBox(height: AppSizes.sm),
                TextField(
                  controller: locCtrl,
                  decoration: const InputDecoration(
                    labelText: 'Location (optional)',
                    hintText: 'e.g. Kathmandu, Nepal',
                  ),
                ),
              ],
            ),
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.of(ctx).pop(),
              child: const Text('Cancel'),
            ),
            ElevatedButton(
              onPressed: () {
                final title = titleCtrl.text.trim();
                if (title.isEmpty) {
                  AppHelpers.showSnackBar(
                    context,
                    'Event title is required.',
                    isError: true,
                  );
                  return;
                }
                Navigator.of(ctx).pop();
                _addTrackingEvent(
                  eventType: selectedType,
                  eventTitle: title,
                  eventDescription: descCtrl.text.trim(),
                  location: locCtrl.text.trim(),
                );
              },
              child: const Text('Add Event'),
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildStatusTimeline(String currentStatus) {
    if (currentStatus == 'cancelled' || currentStatus == 'rto') {
      return Container(
        padding: const EdgeInsets.all(AppSizes.md),
        decoration: BoxDecoration(
          color: AppColors.dangerLight,
          borderRadius: BorderRadius.circular(AppSizes.radiusSm),
        ),
        child: Text(
          'Order ${currentStatus.toUpperCase()}',
          style: const TextStyle(color: AppColors.danger, fontWeight: FontWeight.w700),
        ),
      );
    }

    const steps = ['pending', 'confirmed', 'packed', 'dispatched', 'delivered'];
    const labels = ['Pending', 'Confirmed', 'Packed', 'Dispatched', 'Delivered'];
    final activeIdx = steps.indexOf(currentStatus);

    return Row(
      children: List.generate(steps.length, (i) {
        final done = i <= activeIdx;
        return Expanded(
          child: Column(
            children: [
              Row(
                children: [
                  if (i > 0)
                    Expanded(
                      child: Container(
                        height: 2,
                        color: done ? AppColors.success : AppColors.border,
                      ),
                    ),
                  Icon(
                    done ? Icons.check_circle : Icons.radio_button_unchecked,
                    size: 20,
                    color: done ? AppColors.success : AppColors.textMuted,
                  ),
                  if (i < steps.length - 1)
                    Expanded(
                      child: Container(
                        height: 2,
                        color: i < activeIdx ? AppColors.success : AppColors.border,
                      ),
                    ),
                ],
              ),
              const SizedBox(height: 4),
              Text(
                labels[i],
                style: TextStyle(
                  fontSize: 10,
                  fontWeight: done ? FontWeight.w600 : FontWeight.w400,
                  color: done ? AppColors.textPrimary : AppColors.textMuted,
                ),
              ),
            ],
          ),
        );
      }),
    );
  }

  Widget _buildTrackingSection(SellerOrder order) {
    final hasTracking = (order.courierName != null && order.courierName!.isNotEmpty) ||
        (order.trackingCode != null && order.trackingCode!.isNotEmpty) ||
        (order.trackingUrl != null && order.trackingUrl!.isNotEmpty) ||
        (order.deliveryEstimate != null && order.deliveryEstimate!.isNotEmpty) ||
        order.trackingEvents.isNotEmpty;

    if (!hasTracking) return const SizedBox.shrink();

    return Card(
      child: Padding(
        padding: const EdgeInsets.all(AppSizes.md),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            const Text('Shipment & Tracking', style: TextStyle(fontWeight: FontWeight.w700)),
            const SizedBox(height: AppSizes.xs),
            if (order.courierName != null && order.courierName!.isNotEmpty)
              Text('Courier: ${order.courierName}'),
            if (order.trackingCode != null && order.trackingCode!.isNotEmpty)
              Text('Tracking Code: ${order.trackingCode}'),
            if (order.deliveryEstimate != null && order.deliveryEstimate!.isNotEmpty)
              Text('Delivery Estimate: ${order.deliveryEstimate}'),
            if (order.orderStatus != 'delivered' &&
                order.trackingUrl != null &&
                order.trackingUrl!.trim().isNotEmpty) ...[
              const SizedBox(height: AppSizes.xs),
              OutlinedButton.icon(
                onPressed: () async {
                  final uri = Uri.tryParse(order.trackingUrl!.trim());
                  if (uri != null) {
                    await launchUrl(uri, mode: LaunchMode.externalApplication);
                  }
                },
                icon: const Icon(Icons.open_in_new, size: 16),
                label: const Text('Open Tracking URL'),
              ),
            ],
            if (order.trackingEvents.isNotEmpty) ...[
              const Divider(height: AppSizes.lg),
              const Text('Tracking Events', style: TextStyle(fontWeight: FontWeight.w700)),
              const SizedBox(height: AppSizes.sm),
              ...List.generate(order.trackingEvents.length, (i) {
                final ev = order.trackingEvents[i];
                final isFirst = i == 0;
                final isLast = i == order.trackingEvents.length - 1;
                return IntrinsicHeight(
                  child: Row(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      SizedBox(
                        width: 24,
                        child: Column(
                          children: [
                            Container(
                              width: 10,
                              height: 10,
                              margin: const EdgeInsets.only(top: 4),
                              decoration: BoxDecoration(
                                shape: BoxShape.circle,
                                color: isFirst ? AppColors.primary : AppColors.textMuted,
                              ),
                            ),
                            if (!isLast)
                              Expanded(
                                child: Container(width: 2, color: AppColors.border),
                              ),
                          ],
                        ),
                      ),
                      const SizedBox(width: AppSizes.xs),
                      Expanded(
                        child: Padding(
                          padding: const EdgeInsets.only(bottom: AppSizes.sm),
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(
                                ev.eventTitle,
                                style: TextStyle(
                                  fontWeight: isFirst ? FontWeight.w700 : FontWeight.w600,
                                ),
                              ),
                              if (ev.eventDescription != null && ev.eventDescription!.isNotEmpty)
                                Text(
                                  ev.eventDescription!,
                                  style: const TextStyle(
                                    fontSize: AppSizes.fontXs,
                                    color: AppColors.textSecondary,
                                  ),
                                ),
                              if ((ev.location != null && ev.location!.isNotEmpty) ||
                                  ev.eventTime != null)
                                Text(
                                  [
                                    if (ev.location != null && ev.location!.isNotEmpty) ev.location!,
                                    if (ev.eventTime != null)
                                      Formatters.formatDateTime(ev.eventTime!),
                                  ].join(' • '),
                                  style: const TextStyle(fontSize: 11, color: AppColors.textMuted),
                                ),
                            ],
                          ),
                        ),
                      ),
                    ],
                  ),
                );
              }),
            ],
          ],
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final order =
        context.watch<SellerProvider>().orders.where((o) => o.orderId == widget.orderId).firstOrNull;
    if (order == null) {
      return Scaffold(
        appBar: AppBar(title: const Text('Order Detail')),
        body: const EmptyState(title: 'Order not found'),
      );
    }

    return Scaffold(
      appBar: AppBar(title: Text(order.orderNo)),
      body: SingleChildScrollView(
        padding: const EdgeInsets.all(AppSizes.lg),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            _buildStatusTimeline(order.orderStatus),
            if (order.invoiceUrl != null || order.labelUrl != null) ...[
              const SizedBox(height: AppSizes.md),
              Row(
                children: [
                  if (order.invoiceUrl != null && order.invoiceUrl!.isNotEmpty)
                    Expanded(
                      child: OutlinedButton.icon(
                        onPressed: () async {
                          final uri = Uri.tryParse(order.invoiceUrl!);
                          if (uri != null) {
                            await launchUrl(uri, mode: LaunchMode.externalApplication);
                          }
                        },
                        icon: const Icon(Icons.receipt_long_outlined, size: 18),
                        label: const Text('Print Invoice'),
                      ),
                    ),
                  if (order.invoiceUrl != null && order.labelUrl != null)
                    const SizedBox(width: 8),
                  if (order.labelUrl != null && order.labelUrl!.isNotEmpty)
                    Expanded(
                      child: OutlinedButton.icon(
                        onPressed: () async {
                          final uri = Uri.tryParse(order.labelUrl!);
                          if (uri != null) {
                            await launchUrl(uri, mode: LaunchMode.externalApplication);
                          }
                        },
                        icon: const Icon(Icons.qr_code_2_outlined, size: 18),
                        label: const Text('Barcode Label'),
                      ),
                    ),
                ],
              ),
            ],
            const SizedBox(height: AppSizes.lg),
            Card(
              child: Padding(
                padding: const EdgeInsets.all(AppSizes.md),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      'Customer: ${order.customerName ?? 'Guest'}',
                      style: const TextStyle(fontWeight: FontWeight.w600),
                    ),
                    Text('Status: ${Formatters.formatOrderStatus(order.orderStatus)}'),
                    Text(
                      'Total: ${Formatters.formatPrice(order.totalNpr)}',
                      style: const TextStyle(fontWeight: FontWeight.w700, color: AppColors.primary),
                    ),
                  ],
                ),
              ),
            ),
            const SizedBox(height: AppSizes.md),
            _buildTrackingSection(order),
            const SizedBox(height: AppSizes.md),
            const Text('Your Items', style: TextStyle(fontWeight: FontWeight.w700)),
            const SizedBox(height: AppSizes.sm),
            ...order.items.map((it) => Card(
                  child: ListTile(
                    title: Text(it.productName),
                    subtitle: Text('Qty: ${it.quantity} × ${Formatters.formatPrice(it.unitPriceNpr)}'),
                    trailing: Text(
                      Formatters.formatPrice(it.sellerEarningNpr),
                      style: const TextStyle(fontWeight: FontWeight.w700, color: AppColors.success),
                    ),
                  ),
                )),
            if (order.invoiceUrl != null || order.labelUrl != null) ...[
              const SizedBox(height: AppSizes.md),
              Row(
                children: [
                  if (order.invoiceUrl != null && order.invoiceUrl!.isNotEmpty)
                    Expanded(
                      child: OutlinedButton.icon(
                        onPressed: () async {
                          final uri = Uri.tryParse(order.invoiceUrl!);
                          if (uri != null) {
                            await launchUrl(uri, mode: LaunchMode.externalApplication);
                          }
                        },
                        icon: const Icon(Icons.receipt_long_outlined, size: 18),
                        label: const Text('Print Invoice'),
                      ),
                    ),
                  if (order.invoiceUrl != null && order.labelUrl != null)
                    const SizedBox(width: 8),
                  if (order.labelUrl != null && order.labelUrl!.isNotEmpty)
                    Expanded(
                      child: OutlinedButton.icon(
                        onPressed: () async {
                          final uri = Uri.tryParse(order.labelUrl!);
                          if (uri != null) {
                            await launchUrl(uri, mode: LaunchMode.externalApplication);
                          }
                        },
                        icon: const Icon(Icons.qr_code_2_outlined, size: 18),
                        label: const Text('Barcode Label'),
                      ),
                    ),
                ],
              ),
            ],
            const SizedBox(height: AppSizes.lg),
            if (!order.canProcess)
              Container(
                padding: const EdgeInsets.all(14),
                decoration: BoxDecoration(
                  color: AppColors.warningLight,
                  borderRadius: BorderRadius.circular(12),
                  border: Border.all(color: AppColors.warning.withOpacity(0.35)),
                ),
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    const Icon(Icons.admin_panel_settings_outlined, color: AppColors.warning),
                    const SizedBox(width: 10),
                    Expanded(
                      child: Text(
                        !order.delegationEnabled
                            ? 'Orders are currently processed by TRUNK Admin. Once Admin enables Seller Delegation, you can confirm & dispatch orders directly here.'
                            : 'Payment verification pending by TRUNK Admin. Once Admin verifies payment, Confirm & Dispatch actions will unlock here.',
                        style: const TextStyle(fontSize: 12.5, height: 1.4, color: AppColors.textPrimary),
                      ),
                    ),
                  ],
                ),
              )
            else ...[
              if (order.orderStatus == 'pending')
                AppButton(
                  label: 'Confirm Order',
                  onPressed: () => _updateStatus('confirmed'),
                ),
              if (order.orderStatus == 'confirmed')
                AppButton(
                  label: 'Mark Packed',
                  onPressed: () => _updateStatus('packed'),
                ),
              if (order.orderStatus == 'packed')
                AppButton(
                  label: 'Mark Dispatched',
                  onPressed: _showDispatchDialog,
                ),
              if (order.orderStatus == 'dispatched')
                AppButton(
                  label: 'Mark Delivered',
                  onPressed: () => _updateStatus('delivered'),
                ),
              if (order.orderStatus == 'packed' || order.orderStatus == 'dispatched') ...[
                const SizedBox(height: AppSizes.sm),
                OutlinedButton.icon(
                  onPressed: _showAddTrackingEventDialog,
                  icon: const Icon(Icons.add_location_alt_outlined),
                  label: const Text('Add Tracking Event'),
                ),
              ],
            ],
            if (['confirmed', 'packed', 'dispatched', 'delivered'].contains(order.orderStatus)) ...[
              const SizedBox(height: AppSizes.sm),
              OutlinedButton.icon(
                onPressed: () => context.push('/seller/orders/${order.orderId}/invoice'),
                icon: const Icon(Icons.receipt_long_outlined),
                label: const Text('View / Download Seller Invoice'),
              ),
            ],
          ],
        ),
      ),
    );
  }
}
