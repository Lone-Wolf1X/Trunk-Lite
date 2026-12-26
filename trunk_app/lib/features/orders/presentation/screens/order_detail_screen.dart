import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:go_router/go_router.dart';
import 'package:provider/provider.dart';
import 'package:url_launcher/url_launcher.dart';
import '../../../../core/constants/app_colors.dart';
import '../../../../core/constants/app_sizes.dart';
import '../../../../core/utils/formatters.dart';
import '../../../../core/utils/helpers.dart';
import '../../../../shared/widgets/app_button.dart';
import '../../../../shared/widgets/error_state.dart';
import '../../../../shared/widgets/loading_indicator.dart';
import '../../data/order_models.dart';
import '../../data/order_repository.dart';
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

  Future<void> _launchTrackingUrl(String rawUrl) async {
    final uri = Uri.tryParse(rawUrl.trim());
    if (uri == null) {
      if (mounted) {
        AppHelpers.showSnackBar(context, 'Invalid tracking URL.', isError: true);
      }
      return;
    }
    final launched = await launchUrl(uri, mode: LaunchMode.externalApplication);
    if (!launched && mounted) {
      AppHelpers.showSnackBar(context, 'Could not open tracking link.', isError: true);
    }
  }

  bool _hasTrackingInfo(Order order) {
    return (order.courierName != null && order.courierName!.isNotEmpty) ||
        (order.trackingCode != null && order.trackingCode!.isNotEmpty) ||
        (order.trackingUrl != null && order.trackingUrl!.isNotEmpty) ||
        (order.deliveryEstimate != null && order.deliveryEstimate!.isNotEmpty) ||
        order.trackingEvents.isNotEmpty;
  }

  Widget _buildTrackingCard(Order order) {
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(AppSizes.md),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            const Row(
              children: [
                Icon(Icons.local_shipping_outlined, size: 20, color: AppColors.primary),
                SizedBox(width: AppSizes.xs),
                Text(
                  'Shipment Tracking',
                  style: TextStyle(fontSize: AppSizes.fontMd, fontWeight: FontWeight.w700),
                ),
              ],
            ),
            const SizedBox(height: AppSizes.sm),
            if (order.courierName != null && order.courierName!.isNotEmpty)
              Padding(
                padding: const EdgeInsets.only(bottom: AppSizes.xs),
                child: Row(
                  children: [
                    const Text('Courier: ', style: TextStyle(color: AppColors.textSecondary)),
                    Expanded(
                      child: Text(
                        order.courierName!,
                        style: const TextStyle(fontWeight: FontWeight.w600),
                      ),
                    ),
                  ],
                ),
              ),
            if (order.trackingCode != null && order.trackingCode!.isNotEmpty)
              Padding(
                padding: const EdgeInsets.only(bottom: AppSizes.xs),
                child: Row(
                  children: [
                    const Text('Tracking Code: ', style: TextStyle(color: AppColors.textSecondary)),
                    Expanded(
                      child: Text(
                        order.trackingCode!,
                        style: const TextStyle(fontWeight: FontWeight.w600),
                      ),
                    ),
                    IconButton(
                      icon: const Icon(Icons.copy, size: 16),
                      padding: EdgeInsets.zero,
                      constraints: const BoxConstraints(),
                      tooltip: 'Copy tracking code',
                      onPressed: () {
                        Clipboard.setData(ClipboardData(text: order.trackingCode!));
                        AppHelpers.showSnackBar(context, 'Tracking code copied.');
                      },
                    ),
                  ],
                ),
              ),
            if (order.deliveryEstimate != null && order.deliveryEstimate!.isNotEmpty)
              Padding(
                padding: const EdgeInsets.only(bottom: AppSizes.xs),
                child: Row(
                  children: [
                    const Text('Est. Delivery: ', style: TextStyle(color: AppColors.textSecondary)),
                    Expanded(
                      child: Text(
                        order.deliveryEstimate!,
                        style: const TextStyle(fontWeight: FontWeight.w600, color: AppColors.success),
                      ),
                    ),
                  ],
                ),
              ),
            if (order.orderStatus != 'delivered' &&
                order.trackingUrl != null &&
                order.trackingUrl!.trim().isNotEmpty) ...[
              const SizedBox(height: AppSizes.sm),
              SizedBox(
                width: double.infinity,
                child: OutlinedButton.icon(
                  onPressed: () => _launchTrackingUrl(order.trackingUrl!),
                  icon: const Icon(Icons.open_in_new, size: 18),
                  label: const Text('Track on Courier Website'),
                ),
              ),
            ],
            if (order.trackingEvents.isNotEmpty ||
                ['confirmed', 'packed', 'dispatched', 'delivered'].contains(order.orderStatus)) ...[
              const Divider(height: AppSizes.lg),
              const Text(
                'Delivery Lifecycle History',
                style: TextStyle(fontWeight: FontWeight.w700, fontSize: AppSizes.fontSm),
              ),
              const SizedBox(height: AppSizes.sm),
              ..._buildLifecycleMilestones(order),
            ],
          ],
        ),
      ),
    );
  }

  Widget _buildPaymentActionBanner(Order o) {
    final ps = o.paymentStatus;
    if (ps == 'verified') {
      return Container(
        padding: const EdgeInsets.all(AppSizes.md),
        decoration: BoxDecoration(
          color: AppColors.successLight,
          borderRadius: BorderRadius.circular(AppSizes.radiusMd),
        ),
        child: const Row(
          children: [
            Icon(Icons.verified_rounded, color: AppColors.success),
            SizedBox(width: AppSizes.sm),
            Expanded(
              child: Text(
                'Payment Verified!',
                style: TextStyle(fontWeight: FontWeight.w700, color: AppColors.success),
              ),
            ),
          ],
        ),
      );
    }

    final isRejected = ps == 'rejected';
    final isUnderVerify = ps == 'under_verification';
    return Container(
      padding: const EdgeInsets.all(AppSizes.md),
      decoration: BoxDecoration(
        color: isRejected ? AppColors.dangerLight : AppColors.warningLight,
        borderRadius: BorderRadius.circular(AppSizes.radiusMd),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            children: [
              Icon(
                isRejected
                    ? Icons.error_outline_rounded
                    : (isUnderVerify ? Icons.hourglass_top_rounded : Icons.qr_code_2_rounded),
                color: isRejected ? AppColors.danger : AppColors.warning,
              ),
              const SizedBox(width: AppSizes.sm),
              Expanded(
                child: Text(
                  isRejected
                      ? 'Payment Rejected — Please re-upload a valid screenshot & unique Txn ID.'
                      : (isUnderVerify
                          ? 'Payment Pending Verification — Your order will be confirmed once payment is verified.'
                          : 'Action Required — Complete Prepayment & upload your screenshot + Transaction ID.'),
                  style: TextStyle(
                    fontSize: AppSizes.fontSm,
                    fontWeight: FontWeight.w600,
                    color: isRejected ? AppColors.danger : AppColors.textPrimary,
                  ),
                ),
              ),
            ],
          ),
          const SizedBox(height: AppSizes.sm),
          AppButton(
            label: isUnderVerify ? 'View Accounts / Upload New Proof' : 'Pay & Upload Proof',
            variant: isUnderVerify ? AppButtonVariant.outline : AppButtonVariant.primary,
            onPressed: () {
              context
                  .push(
                    '/order/${o.orderId}/pay?orderNo=${Uri.encodeComponent(o.orderNo)}&total=${o.totalNpr}',
                  )
                  .then((_) => _load());
            },
          ),
        ],
      ),
    );
  }

  Widget _buildSubmittedProofsCard(List<OrderPaymentProof> payments) {
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(AppSizes.md),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            const Text('Payment Proofs', style: TextStyle(fontWeight: FontWeight.w700)),
            const SizedBox(height: AppSizes.sm),
            ...payments.map((p) {
              return Padding(
                padding: const EdgeInsets.only(bottom: AppSizes.sm),
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    if (p.proofUrl != null && p.proofUrl!.isNotEmpty)
                      GestureDetector(
                        onTap: () => showDialog<void>(
                          context: context,
                          builder: (ctx) => Dialog(
                            child: CachedNetworkImage(imageUrl: p.proofUrl!, fit: BoxFit.contain),
                          ),
                        ),
                        child: ClipRRect(
                          borderRadius: BorderRadius.circular(AppSizes.radiusSm),
                          child: CachedNetworkImage(
                            imageUrl: p.proofUrl!,
                            width: 56,
                            height: 56,
                            fit: BoxFit.cover,
                          ),
                        ),
                      )
                    else
                      const Icon(Icons.receipt_long_rounded, size: 40, color: AppColors.textMuted),
                    const SizedBox(width: AppSizes.sm),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            '${p.methodLabel} • ${Formatters.formatPrice(p.amountNpr)}',
                            style: const TextStyle(fontWeight: FontWeight.w600, fontSize: AppSizes.fontSm),
                          ),
                          if (p.txnRef != null && p.txnRef!.isNotEmpty)
                            Text('Txn Ref: ${p.txnRef}', style: const TextStyle(fontSize: AppSizes.fontXs)),
                          Text(
                            'Status: ${p.status.toUpperCase()}',
                            style: TextStyle(
                              fontSize: AppSizes.fontXs,
                              fontWeight: FontWeight.w700,
                              color: p.status == 'verified'
                                  ? AppColors.success
                                  : (p.status == 'rejected' ? AppColors.danger : AppColors.warning),
                            ),
                          ),
                          if (p.rejectionReason != null && p.rejectionReason!.isNotEmpty)
                            Text(
                              'Reason: ${p.rejectionReason}',
                              style: const TextStyle(fontSize: AppSizes.fontXs, color: AppColors.danger),
                            ),
                        ],
                      ),
                    ),
                  ],
                ),
              );
            }),
          ],
        ),
      ),
    );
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
                      if (_order!.paymentMode == 'pay_first' && _order!.orderStatus != 'cancelled') ...[
                        const SizedBox(height: AppSizes.lg),
                        _buildPaymentActionBanner(_order!),
                      ],
                      if (_hasTrackingInfo(_order!)) ...[
                        const SizedBox(height: AppSizes.lg),
                        _buildTrackingCard(_order!),
                      ],
                      const SizedBox(height: AppSizes.xl),
                      const Text('Items', style: TextStyle(fontSize: AppSizes.fontLg, fontWeight: FontWeight.w700)),
                      const SizedBox(height: AppSizes.sm),
                      ..._order!.items.map((it) => Card(
                            child: Padding(
                              padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Row(
                                    crossAxisAlignment: CrossAxisAlignment.start,
                                    children: [
                                      Expanded(
                                        child: Column(
                                          crossAxisAlignment: CrossAxisAlignment.start,
                                          children: [
                                            Text(
                                              it.productName,
                                              maxLines: 2,
                                              overflow: TextOverflow.ellipsis,
                                              style: const TextStyle(fontWeight: FontWeight.w600, height: 1.25),
                                            ),
                                            const SizedBox(height: 3),
                                            Text(
                                              'Qty: ${it.quantity} × ${Formatters.formatPrice(it.unitPriceNpr)}',
                                              style: const TextStyle(fontSize: AppSizes.fontXs, color: AppColors.textSecondary),
                                            ),
                                          ],
                                        ),
                                      ),
                                      const SizedBox(width: 8),
                                      Text(
                                        Formatters.formatPrice(it.totalPriceNpr),
                                        style: const TextStyle(fontWeight: FontWeight.w700),
                                      ),
                                    ],
                                  ),
                                  if (_order!.orderStatus == 'delivered' && it.productId > 0) ...[
                                    const SizedBox(height: 8),
                                    Align(
                                      alignment: Alignment.centerRight,
                                      child: OutlinedButton.icon(
                                        onPressed: () => context.push(
                                          '/review/${it.productId}?name=${Uri.encodeComponent(it.productName)}&orderId=${_order!.orderId}',
                                        ),
                                        icon: const Icon(Icons.star_outline_rounded, size: 16),
                                        label: const Text('Write Review', style: TextStyle(fontSize: 12)),
                                        style: OutlinedButton.styleFrom(
                                          padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 6),
                                          minimumSize: Size.zero,
                                          tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                                        ),
                                      ),
                                    ),
                                  ],
                                ],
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
                      if (_order!.payments.isNotEmpty) ...[
                        const SizedBox(height: AppSizes.md),
                        _buildSubmittedProofsCard(_order!.payments),
                      ],
                      if (['confirmed', 'packed', 'dispatched', 'delivered'].contains(_order!.orderStatus)) ...[
                        const SizedBox(height: AppSizes.md),
                        OutlinedButton.icon(
                          onPressed: () => context.push('/order/${_order!.orderId}/invoice'),
                          icon: const Icon(Icons.receipt_long_outlined),
                          label: const Text('View / Download Invoice'),
                        ),
                      ],
                      if (_order!.orderStatus == 'delivered') ...[
                        const SizedBox(height: AppSizes.md),
                        _buildReturnSection(_order!),
                      ],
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

  List<Widget> _buildLifecycleMilestones(Order order) {
    final status = order.orderStatus;
    final rank = switch (status) {
      'confirmed' => 2,
      'packed' => 3,
      'dispatched' => 6,
      'delivered' => 10,
      _ => 1,
    };

    final steps = <_LifecycleItem>[];
    if (order.paymentStatus == 'verified') {
      steps.add(const _LifecycleItem('Payment Verified', 'Payment confirmed successfully.', true));
    }
    if (rank >= 2) {
      steps.add(const _LifecycleItem('Order Confirmed', 'Your order has been accepted for fulfillment.', true));
    }
    if (rank >= 3) {
      steps.add(const _LifecycleItem('Packaging', 'Items are being packed with care.', true));
    }
    if (rank >= 6) {
      final courierText = (order.courierName != null && order.courierName!.trim().isNotEmpty)
          ? '${order.courierName}${order.trackingCode != null && order.trackingCode!.isNotEmpty ? ' • ${order.trackingCode}' : ''}'
          : 'Courier partner assigned for delivery.';
      steps.add(_LifecycleItem('Courier Partner Assigned', courierText, true));
      steps.add(const _LifecycleItem('Dispatched by Seller', 'Package handed over for delivery.', true));
    }
    if (rank >= 10) {
      steps.add(const _LifecycleItem('Logistics Hub Processing', 'Processed at origin sorting facility.', true));
      steps.add(const _LifecycleItem('In Transit', 'Shipment moving toward destination city.', true));
      steps.add(const _LifecycleItem('Received at Destination Hub', 'Arrived at local delivery hub.', true));
      steps.add(const _LifecycleItem('Out for Delivery', 'Rider out for delivery to your address.', true));
      steps.add(const _LifecycleItem('Delivered', 'Package delivered successfully.', true));
    }

    for (final ev in order.trackingEvents) {
      final exists = steps.any((s) => s.title.toLowerCase() == ev.eventTitle.toLowerCase());
      if (!exists) {
        final meta = [
          if (ev.eventDescription != null && ev.eventDescription!.isNotEmpty) ev.eventDescription!,
          if (ev.location != null && ev.location!.isNotEmpty) ev.location!,
          if (ev.eventTime != null) Formatters.formatDateTime(ev.eventTime!),
        ].join(' • ');
        steps.add(_LifecycleItem(ev.eventTitle, meta, true));
      }
    }

    return List.generate(steps.length, (i) {
      final item = steps[i];
      final isFirst = i == steps.length - 1;
      final isLast = i == steps.length - 1;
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
                      color: isFirst ? AppColors.success : AppColors.primary,
                    ),
                  ),
                  if (!isLast)
                    Expanded(
                      child: Container(
                        width: 2,
                        color: AppColors.border,
                      ),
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
                      item.title,
                      style: TextStyle(
                        fontWeight: isFirst ? FontWeight.w700 : FontWeight.w600,
                        fontSize: AppSizes.fontSm,
                        color: AppColors.textPrimary,
                      ),
                    ),
                    if (item.subtitle.isNotEmpty)
                      Text(
                        item.subtitle,
                        style: const TextStyle(fontSize: AppSizes.fontXs, color: AppColors.textMuted),
                      ),
                  ],
                ),
              ),
            ),
          ],
        ),
      );
    });
  }

  Widget _buildReturnSection(Order order) {
    final ret = order.returnRequest;
    if (ret != null) {
      return Card(
        child: Padding(
          padding: const EdgeInsets.all(AppSizes.md),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  const Icon(Icons.assignment_return_outlined, color: AppColors.primary),
                  const SizedBox(width: AppSizes.xs),
                  Expanded(
                    child: Text(
                      'Return / Refund #${ret.returnId}',
                      style: const TextStyle(fontWeight: FontWeight.w700, fontSize: AppSizes.fontMd),
                    ),
                  ),
                  Container(
                    padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                    decoration: BoxDecoration(
                      color: AppColors.primary.withOpacity(0.12),
                      borderRadius: BorderRadius.circular(12),
                    ),
                    child: Text(
                      ret.status.replaceAll('_', ' ').toUpperCase(),
                      style: const TextStyle(fontSize: 11, fontWeight: FontWeight.w700, color: AppColors.primary),
                    ),
                  ),
                ],
              ),
              const SizedBox(height: AppSizes.xs),
              Text('Reason: ${ret.reason}', style: const TextStyle(fontSize: AppSizes.fontSm, color: AppColors.textSecondary)),
              const SizedBox(height: 4),
              Text(
                'Refund: ${Formatters.formatPrice(ret.refundAmountNpr)} (${ret.refundStatus.toUpperCase()})',
                style: const TextStyle(fontSize: AppSizes.fontXs, fontWeight: FontWeight.w600, color: AppColors.textMuted),
              ),
            ],
          ),
        ),
      );
    }

    if (!order.returnEligible) {
      return const SizedBox.shrink();
    }

    return Card(
      child: Padding(
        padding: const EdgeInsets.all(AppSizes.md),
        child: Row(
          children: [
            const Icon(Icons.assignment_return_outlined, color: AppColors.warning),
            const SizedBox(width: AppSizes.sm),
            const Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text('Need a Return or Refund?', style: TextStyle(fontWeight: FontWeight.w700)),
                  Text(
                    'Eligible within 7 days of delivery.',
                    style: TextStyle(fontSize: AppSizes.fontXs, color: AppColors.textMuted),
                  ),
                ],
              ),
            ),
            OutlinedButton(
              onPressed: () => _showReturnSheet(order),
              child: const Text('Request'),
            ),
          ],
        ),
      ),
    );
  }

  Future<void> _showReturnSheet(Order order) async {
    const reasons = [
      'Damaged or defective item',
      'Wrong item delivered',
      'Missing items or accessories',
      'Quality not as described',
      'Changed mind / other',
    ];
    String selected = reasons.first;
    final detailsCtrl = TextEditingController();
    bool submitting = false;

    final submitted = await showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setSheetState) => Padding(
          padding: EdgeInsets.fromLTRB(
            AppSizes.md,
            AppSizes.md,
            AppSizes.md,
            MediaQuery.of(ctx).viewInsets.bottom + AppSizes.lg,
          ),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              const Text('Request Return / Refund', style: TextStyle(fontSize: 18, fontWeight: FontWeight.w800)),
              const SizedBox(height: AppSizes.sm),
              DropdownButtonFormField<String>(
                value: selected,
                decoration: const InputDecoration(labelText: 'Select Reason'),
                items: reasons.map((r) => DropdownMenuItem(value: r, child: Text(r))).toList(),
                onChanged: (v) {
                  if (v != null) setSheetState(() => selected = v);
                },
              ),
              const SizedBox(height: AppSizes.sm),
              TextField(
                controller: detailsCtrl,
                maxLines: 3,
                decoration: const InputDecoration(
                  labelText: 'Additional Details (optional)',
                  hintText: 'Describe the issue so our team can review quickly...',
                ),
              ),
              const SizedBox(height: AppSizes.md),
              FilledButton(
                onPressed: submitting
                    ? null
                    : () async {
                        setSheetState(() => submitting = true);
                        try {
                          await OrderRepository().requestReturn(
                            orderId: order.orderId,
                            reason: selected,
                            details: detailsCtrl.text,
                          );
                          if (ctx.mounted) Navigator.pop(ctx, true);
                        } catch (e) {
                          setSheetState(() => submitting = false);
                          if (mounted) {
                            ScaffoldMessenger.of(context).showSnackBar(
                              SnackBar(
                                content: Text(e.toString().replaceAll('Exception: ', '')),
                                backgroundColor: AppColors.danger,
                              ),
                            );
                          }
                        }
                      },
                child: Text(submitting ? 'Submitting...' : 'Submit Return Request'),
              ),
            ],
          ),
        ),
      ),
    );
    detailsCtrl.dispose();
    if (submitted == true) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Return / refund request submitted!'), backgroundColor: AppColors.success),
        );
      }
      await _load();
    }
  }
}

class _LifecycleItem {
  final String title;
  final String subtitle;
  final bool completed;

  const _LifecycleItem(this.title, this.subtitle, this.completed);
}
