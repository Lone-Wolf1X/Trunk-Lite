import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../../../core/constants/app_colors.dart';
import '../../../../core/constants/app_sizes.dart';
import '../../../../core/utils/formatters.dart';
import '../../../../core/utils/helpers.dart';
import '../../../../shared/widgets/app_button.dart';
import '../../../../shared/widgets/error_state.dart';
import '../../../../shared/widgets/loading_indicator.dart';
import '../../data/seller_models.dart';
import '../providers/seller_provider.dart';

class SellerSettlementDetailScreen extends StatefulWidget {
  final int settlementId;

  const SellerSettlementDetailScreen({super.key, required this.settlementId});

  @override
  State<SellerSettlementDetailScreen> createState() => _SellerSettlementDetailScreenState();
}

class _SellerSettlementDetailScreenState extends State<SellerSettlementDetailScreen> {
  SellerSettlement? _settlement;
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
      final s = await context.read<SellerProvider>().getSettlement(widget.settlementId);
      if (!mounted) return;
      setState(() {
        _settlement = s;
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

  Future<void> _confirm() async {
    final ok = await AppHelpers.showConfirmDialog(context, 'Confirm Settlement', 'Confirm you have received this payment?');
    if (!ok || !mounted) return;
    final err = await context.read<SellerProvider>().confirmSettlement(widget.settlementId);
    if (!mounted) return;
    AppHelpers.showSnackBar(context, err ?? 'Settlement confirmed.', isError: err != null);
    if (err == null) await _load();
  }

  void _dispute() {
    final ctrl = TextEditingController();
    showDialog<void>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Raise Dispute'),
        content: TextField(controller: ctrl, maxLines: 3, decoration: const InputDecoration(labelText: 'Dispute reason')),
        actions: [
          TextButton(onPressed: () => Navigator.of(ctx).pop(), child: const Text('Cancel')),
          ElevatedButton(
            onPressed: () async {
              final reason = ctrl.text.trim();
              if (reason.isEmpty) return;
              Navigator.of(ctx).pop();
              final err = await context.read<SellerProvider>().disputeSettlement(widget.settlementId, reason);
              if (!mounted) return;
              AppHelpers.showSnackBar(context, err ?? 'Dispute submitted.', isError: err != null);
              if (err == null) await _load();
            },
            child: const Text('Submit'),
          ),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Settlement Detail')),
      body: _loading
          ? const LoadingIndicator()
          : (_error != null || _settlement == null)
              ? ErrorState(message: _error ?? 'Settlement not found.', onRetry: _load)
              : SingleChildScrollView(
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
                              Text(_settlement!.settlementNo, style: const TextStyle(fontSize: AppSizes.fontXl, fontWeight: FontWeight.w700)),
                              const SizedBox(height: 4),
                              Text(Formatters.formatPrice(_settlement!.amountNpr), style: const TextStyle(fontSize: AppSizes.fontLg, fontWeight: FontWeight.w700, color: AppColors.primary)),
                              const SizedBox(height: 6),
                              Text('Medium: ${_settlement!.medium.toUpperCase()}'),
                              Text('Status: ${Formatters.formatSettlementStatus(_settlement!.status)}'),
                              if (_settlement!.referenceNo != null) Text('Ref: ${_settlement!.referenceNo}'),
                              if (_settlement!.bankName != null) Text('Bank: ${_settlement!.bankName}'),
                              if (_settlement!.notes != null) Text('Notes: ${_settlement!.notes}'),
                            ],
                          ),
                        ),
                      ),
                      if (_settlement!.proofUrl != null) ...[
                        const SizedBox(height: AppSizes.lg),
                        const Text('Payment Proof', style: TextStyle(fontWeight: FontWeight.w700)),
                        const SizedBox(height: AppSizes.sm),
                        ClipRRect(
                          borderRadius: BorderRadius.circular(AppSizes.radiusMd),
                          child: InteractiveViewer(
                            child: CachedNetworkImage(
                              imageUrl: _settlement!.proofUrl!,
                              height: 260,
                              fit: BoxFit.contain,
                              errorWidget: (_, __, ___) => const Padding(
                                padding: EdgeInsets.all(24),
                                child: Text('Proof file attached (PDF or unsupported preview).'),
                              ),
                            ),
                          ),
                        ),
                      ],
                      const SizedBox(height: AppSizes.xl),
                      if (_settlement!.status == 'processing')
                        AppButton(label: 'Confirm Received', onPressed: _confirm),
                      if (_settlement!.status == 'processing' || _settlement!.status == 'completed') ...[
                        const SizedBox(height: AppSizes.md),
                        AppButton(label: 'Raise Dispute', variant: AppButtonVariant.danger, onPressed: _dispute),
                      ],
                    ],
                  ),
                ),
    );
  }
}
