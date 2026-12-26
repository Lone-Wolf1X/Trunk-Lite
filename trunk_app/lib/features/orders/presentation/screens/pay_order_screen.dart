import 'dart:io';
import 'package:cached_network_image/cached_network_image.dart';
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:go_router/go_router.dart';
import 'package:image_picker/image_picker.dart';
import 'package:provider/provider.dart';
import 'package:url_launcher/url_launcher.dart';
import '../../../../core/constants/app_colors.dart';
import '../../../../core/constants/app_sizes.dart';
import '../../../../core/utils/formatters.dart';
import '../../../../core/utils/helpers.dart';
import '../../../../shared/widgets/app_button.dart';
import '../../../../shared/widgets/app_text_field.dart';
import '../../../../shared/widgets/error_state.dart';
import '../../../../shared/widgets/loading_indicator.dart';
import '../../data/order_models.dart';
import '../providers/orders_provider.dart';

class PayOrderScreen extends StatefulWidget {
  final int orderId;
  final String? orderNo;
  final double? totalNpr;

  const PayOrderScreen({
    super.key,
    required this.orderId,
    this.orderNo,
    this.totalNpr,
  });

  @override
  State<PayOrderScreen> createState() => _PayOrderScreenState();
}

class _PayOrderScreenState extends State<PayOrderScreen> {
  static const MethodChannel _mediaChannel = MethodChannel('com.trunk.trunk_app/media');

  final _formKey = GlobalKey<FormState>();
  final _txnRefCtrl = TextEditingController();
  final ImagePicker _picker = ImagePicker();

  bool _loading = true;
  String? _loadError;
  Order? _order;
  PaymentConfigResponse? _config;
  String _selectedTab = 'wallet';
  PaymentMethodItem? _selectedMethod;
  XFile? _pickedImage;
  String? _savingQrId;
  String? _submitError;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _loadData());
  }

  @override
  void dispose() {
    _txnRefCtrl.dispose();
    super.dispose();
  }

  Future<void> _loadData() async {
    setState(() {
      _loading = true;
      _loadError = null;
    });
    final provider = context.read<OrdersProvider>();
    try {
      final results = await Future.wait([
        provider.getDetail(widget.orderId),
        provider.loadPaymentMethods(force: true),
      ]);
      if (!mounted) return;
      final order = results[0] as Order?;
      final cfg = results[1] as PaymentConfigResponse?;
      final methods = cfg?.methods ?? const <PaymentMethodItem>[];
      final hasWallets = methods.any((m) => !m.isBank);
      final hasBanks = methods.any((m) => m.isBank);

      setState(() {
        _order = order;
        _config = cfg;
        _selectedTab = hasWallets ? 'wallet' : (hasBanks ? 'bank' : 'wallet');
        _selectedMethod = methods.isNotEmpty ? methods.first : null;
        _loading = false;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _loadError = e.toString();
        _loading = false;
      });
    }
  }

  Future<void> _saveQr(PaymentMethodItem pm) async {
    final url = pm.qrImageUrl;
    if (url == null || url.isEmpty) return;

    setState(() => _savingQrId = pm.methodId.toString());
    try {
      final response = await Dio().get<List<int>>(
        url,
        options: Options(responseType: ResponseType.bytes),
      );
      final bytes = Uint8List.fromList(response.data ?? const <int>[]);
      if (bytes.isEmpty) {
        throw Exception('Empty QR image downloaded.');
      }

      final cleanCode = pm.code.replaceAll(RegExp(r'[^a-zA-Z0-9_-]'), '_');
      final ext = url.toLowerCase().contains('.webp')
          ? 'webp'
          : (url.toLowerCase().contains('.jpg') || url.toLowerCase().contains('.jpeg') ? 'jpg' : 'png');
      final mime = ext == 'jpg' ? 'image/jpeg' : (ext == 'webp' ? 'image/webp' : 'image/png');
      final fileName = 'trunk-$cleanCode-qr.$ext';

      final savedPath = await _mediaChannel.invokeMethod<String>('saveImageToGallery', {
        'bytes': bytes,
        'fileName': fileName,
        'mimeType': mime,
      });

      if (!mounted) return;
      AppHelpers.showSnackBar(
        context,
        savedPath != null && savedPath.isNotEmpty
            ? 'QR saved to Gallery ($savedPath)'
            : 'QR image saved to Gallery.',
      );
    } catch (_) {
      final uri = Uri.tryParse(url);
      if (uri != null && await canLaunchUrl(uri)) {
        await launchUrl(uri, mode: LaunchMode.externalApplication);
      } else if (mounted) {
        AppHelpers.showSnackBar(context, 'Could not save QR image.', isError: true);
      }
    } finally {
      if (mounted) setState(() => _savingQrId = null);
    }
  }

  void _showQrZoom(PaymentMethodItem pm) {
    final url = pm.qrImageUrl;
    if (url == null || url.isEmpty) return;
    showDialog<void>(
      context: context,
      builder: (ctx) => Dialog(
        insetPadding: const EdgeInsets.all(AppSizes.lg),
        child: Padding(
          padding: const EdgeInsets.all(AppSizes.lg),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Text(pm.title, style: const TextStyle(fontSize: AppSizes.fontLg, fontWeight: FontWeight.w700)),
              const SizedBox(height: AppSizes.xs),
              Text('${pm.accountName} • ${pm.accountNumber}', style: const TextStyle(color: AppColors.textSecondary)),
              const SizedBox(height: AppSizes.md),
              ConstrainedBox(
                constraints: const BoxConstraints(maxHeight: 320),
                child: CachedNetworkImage(imageUrl: url, fit: BoxFit.contain),
              ),
              const SizedBox(height: AppSizes.md),
              Row(
                mainAxisAlignment: MainAxisAlignment.end,
                children: [
                  TextButton.icon(
                    onPressed: () {
                      Navigator.of(ctx).pop();
                      _saveQr(pm);
                    },
                    icon: const Icon(Icons.download_rounded),
                    label: const Text('Save QR'),
                  ),
                  TextButton(
                    onPressed: () => Navigator.of(ctx).pop(),
                    child: const Text('Close'),
                  ),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }

  Future<void> _pickProofImage() async {
    final file = await _picker.pickImage(
      source: ImageSource.gallery,
      imageQuality: 85,
      maxWidth: 1600,
    );
    if (file != null && mounted) {
      setState(() {
        _pickedImage = file;
        _submitError = null;
      });
    }
  }

  Future<void> _submitProof() async {
    setState(() => _submitError = null);
    if (!_formKey.currentState!.validate()) return;
    if (_pickedImage == null) {
      setState(() => _submitError = 'Please select your payment screenshot image first.');
      return;
    }

    final pm = _selectedMethod;
    final ordersProvider = context.read<OrdersProvider>();
    final (data, err) = await ordersProvider.uploadOrderProof(
      orderId: widget.orderId,
      methodId: pm?.methodId ?? 0,
      methodCode: pm?.code ?? 'bank_qr',
      methodLabel: pm?.title ?? 'Wallet / Bank Transfer',
      txnRef: _txnRefCtrl.text.trim(),
      imagePath: _pickedImage!.path,
    );

    if (!mounted) return;
    if (err != null || data == null) {
      setState(() => _submitError = err ?? 'Upload failed. Please verify your details.');
      AppHelpers.showSnackBar(context, err ?? 'Could not upload payment proof.', isError: true);
      return;
    }

    AppHelpers.showSnackBar(
      context,
      'Payment proof submitted! Status: Payment Pending Verification.',
    );
    _txnRefCtrl.clear();
    setState(() => _pickedImage = null);
    await _loadData();
    if (!mounted) return;
    await ordersProvider.loadOrders();
  }

  @override
  Widget build(BuildContext context) {
    final isUploading = context.watch<OrdersProvider>().isUploadingProof;
    final wallets = _config?.wallets ?? const <PaymentMethodItem>[];
    final banks = _config?.banks ?? const <PaymentMethodItem>[];
    final visibleMethods = _selectedTab == 'bank' && banks.isNotEmpty
        ? banks
        : (wallets.isNotEmpty ? wallets : banks);

    final orderNo = _order?.orderNo ?? widget.orderNo ?? '#${widget.orderId}';
    final totalNpr = _order?.totalNpr ?? widget.totalNpr ?? 0.0;
    final payStatus = _order?.paymentStatus ?? 'awaiting_proof';

    return PopScope(
      canPop: false,
      onPopInvoked: (didPop) {
        if (didPop) return;
        if (context.canPop()) {
          context.pop();
        } else {
          context.go('/order/${widget.orderId}');
        }
      },
      child: Scaffold(
        appBar: AppBar(
          title: const Text('Pay & Upload Proof'),
          leading: IconButton(
            icon: const Icon(Icons.arrow_back),
            onPressed: () {
              if (context.canPop()) {
                context.pop();
              } else {
                context.go('/order/${widget.orderId}');
              }
            },
          ),
        ),
      body: _loading
          ? const LoadingIndicator()
          : _loadError != null
              ? ErrorState(message: _loadError!, onRetry: _loadData)
              : SingleChildScrollView(
                  padding: const EdgeInsets.all(AppSizes.lg),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      Card(
                        child: Padding(
                          padding: const EdgeInsets.all(AppSizes.md),
                          child: Row(
                            children: [
                              Expanded(
                                child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    Text(
                                      orderNo,
                                      style: const TextStyle(fontSize: AppSizes.fontLg, fontWeight: FontWeight.w700),
                                    ),
                                    const SizedBox(height: 4),
                                    Text(
                                      'Amount: ${Formatters.formatPrice(totalNpr)}',
                                      style: const TextStyle(
                                        fontSize: AppSizes.fontMd,
                                        fontWeight: FontWeight.w700,
                                        color: AppColors.primary,
                                      ),
                                    ),
                                  ],
                                ),
                              ),
                              _PaymentStatusPill(status: payStatus),
                            ],
                          ),
                        ),
                      ),
                      const SizedBox(height: AppSizes.md),
                      if (payStatus == 'verified') ...[
                        Container(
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
                                  'Payment verified by Admin! Your order is confirmed for processing.',
                                  style: TextStyle(fontWeight: FontWeight.w600),
                                ),
                              ),
                            ],
                          ),
                        ),
                        const SizedBox(height: AppSizes.lg),
                        AppButton(
                          label: 'Back to Order Details',
                          onPressed: () => context.go('/order/${widget.orderId}'),
                        ),
                      ] else ...[
                        if (payStatus == 'under_verification')
                          Container(
                            padding: const EdgeInsets.all(AppSizes.md),
                            margin: const EdgeInsets.only(bottom: AppSizes.md),
                            decoration: BoxDecoration(
                              color: AppColors.warningLight,
                              borderRadius: BorderRadius.circular(AppSizes.radiusMd),
                            ),
                            child: const Row(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Icon(Icons.hourglass_top_rounded, color: AppColors.warning),
                                SizedBox(width: AppSizes.sm),
                                Expanded(
                                  child: Text(
                                    'Payment Pending Verification: Your screenshot has been received. Admin will verify it against our wallet/bank statement before confirming.',
                                    style: TextStyle(fontSize: AppSizes.fontSm),
                                  ),
                                ),
                              ],
                            ),
                          ),
                        if (payStatus == 'rejected')
                          Container(
                            padding: const EdgeInsets.all(AppSizes.md),
                            margin: const EdgeInsets.only(bottom: AppSizes.md),
                            decoration: BoxDecoration(
                              color: AppColors.dangerLight,
                              borderRadius: BorderRadius.circular(AppSizes.radiusMd),
                            ),
                            child: const Row(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Icon(Icons.error_outline_rounded, color: AppColors.danger),
                                SizedBox(width: AppSizes.sm),
                                Expanded(
                                  child: Text(
                                    'Previous proof was rejected. Please upload a clear screenshot with a unique Transaction ID below.',
                                    style: TextStyle(fontSize: AppSizes.fontSm, color: AppColors.danger),
                                  ),
                                ),
                              ],
                            ),
                          ),
                        const Text(
                          '1. Select Wallet or Bank Account',
                          style: TextStyle(fontSize: AppSizes.fontLg, fontWeight: FontWeight.w700),
                        ),
                        const SizedBox(height: AppSizes.sm),
                        if (wallets.isNotEmpty && banks.isNotEmpty) ...[
                          Row(
                            children: [
                              ChoiceChip(
                                label: Text('Wallets (${wallets.length})'),
                                selected: _selectedTab == 'wallet',
                                onSelected: (_) => setState(() {
                                  _selectedTab = 'wallet';
                                  if (wallets.isNotEmpty) _selectedMethod = wallets.first;
                                }),
                              ),
                              const SizedBox(width: AppSizes.sm),
                              ChoiceChip(
                                label: Text('Bank Transfer (${banks.length})'),
                                selected: _selectedTab == 'bank',
                                onSelected: (_) => setState(() {
                                  _selectedTab = 'bank';
                                  if (banks.isNotEmpty) _selectedMethod = banks.first;
                                }),
                              ),
                            ],
                          ),
                          const SizedBox(height: AppSizes.sm),
                        ],
                        if (visibleMethods.isEmpty)
                          const Card(
                            child: Padding(
                              padding: EdgeInsets.all(AppSizes.md),
                              child: Text('No active wallet or bank accounts are configured right now. Please contact support.'),
                            ),
                          )
                        else
                          ...visibleMethods.map((pm) {
                            final isSelected = _selectedMethod?.methodId == pm.methodId;
                            return Card(
                              margin: const EdgeInsets.only(bottom: AppSizes.md),
                              shape: RoundedRectangleBorder(
                                borderRadius: BorderRadius.circular(AppSizes.radiusMd),
                                side: BorderSide(
                                  color: isSelected ? AppColors.primary : AppColors.border,
                                  width: isSelected ? 1.8 : 1,
                                ),
                              ),
                              child: InkWell(
                                borderRadius: BorderRadius.circular(AppSizes.radiusMd),
                                onTap: () => setState(() => _selectedMethod = pm),
                                child: Padding(
                                  padding: const EdgeInsets.all(AppSizes.md),
                                  child: Column(
                                    crossAxisAlignment: CrossAxisAlignment.start,
                                    children: [
                                      Row(
                                        children: [
                                          Icon(
                                            pm.isBank ? Icons.account_balance_rounded : Icons.account_balance_wallet_rounded,
                                            color: AppColors.primary,
                                          ),
                                          const SizedBox(width: AppSizes.sm),
                                          Expanded(
                                            child: Text(
                                              pm.title,
                                              style: const TextStyle(fontSize: AppSizes.fontMd, fontWeight: FontWeight.w700),
                                            ),
                                          ),
                                          if (isSelected)
                                            const Icon(Icons.check_circle_rounded, color: AppColors.primary, size: 20),
                                        ],
                                      ),
                                      const SizedBox(height: AppSizes.sm),
                                      Text('Account Name: ${pm.accountName}', style: const TextStyle(fontSize: AppSizes.fontSm)),
                                      if (pm.isBank && pm.branchName != null && pm.branchName!.isNotEmpty)
                                        Text('Branch: ${pm.branchName}', style: const TextStyle(fontSize: AppSizes.fontSm, color: AppColors.textSecondary)),
                                      const SizedBox(height: AppSizes.xs),
                                      Container(
                                        padding: const EdgeInsets.symmetric(horizontal: AppSizes.sm, vertical: 6),
                                        decoration: BoxDecoration(
                                          color: AppColors.background,
                                          borderRadius: BorderRadius.circular(AppSizes.radiusSm),
                                          border: Border.all(color: AppColors.border),
                                        ),
                                        child: Row(
                                          children: [
                                            Expanded(
                                              child: Text(
                                                pm.accountNumber,
                                                style: const TextStyle(fontWeight: FontWeight.w700, fontSize: AppSizes.fontMd),
                                              ),
                                            ),
                                            TextButton.icon(
                                              onPressed: () {
                                                Clipboard.setData(ClipboardData(text: pm.accountNumber));
                                                AppHelpers.showSnackBar(context, '${pm.title} number copied.');
                                              },
                                              icon: const Icon(Icons.copy_rounded, size: 16),
                                              label: const Text('Copy'),
                                            ),
                                          ],
                                        ),
                                      ),
                                      if (pm.instructions != null && pm.instructions!.isNotEmpty) ...[
                                        const SizedBox(height: AppSizes.xs),
                                        Text(
                                          pm.instructions!,
                                          style: const TextStyle(fontSize: AppSizes.fontXs, color: AppColors.textSecondary),
                                        ),
                                      ],
                                      if (pm.qrImageUrl != null && pm.qrImageUrl!.isNotEmpty) ...[
                                        const SizedBox(height: AppSizes.md),
                                        Row(
                                          children: [
                                            GestureDetector(
                                              onTap: () => _showQrZoom(pm),
                                              child: ClipRRect(
                                                borderRadius: BorderRadius.circular(AppSizes.radiusSm),
                                                child: CachedNetworkImage(
                                                  imageUrl: pm.qrImageUrl!,
                                                  width: 96,
                                                  height: 96,
                                                  fit: BoxFit.contain,
                                                  placeholder: (_, __) => const SizedBox(
                                                    width: 96,
                                                    height: 96,
                                                    child: Center(child: CircularProgressIndicator(strokeWidth: 2)),
                                                  ),
                                                  errorWidget: (_, __, ___) => const Icon(Icons.qr_code_2_rounded, size: 64),
                                                ),
                                              ),
                                            ),
                                            const SizedBox(width: AppSizes.md),
                                            Expanded(
                                              child: Column(
                                                crossAxisAlignment: CrossAxisAlignment.start,
                                                children: [
                                                  OutlinedButton.icon(
                                                    onPressed: _savingQrId == pm.methodId.toString() ? null : () => _saveQr(pm),
                                                    icon: _savingQrId == pm.methodId.toString()
                                                        ? const SizedBox(
                                                            width: 14,
                                                            height: 14,
                                                            child: CircularProgressIndicator(strokeWidth: 2),
                                                          )
                                                        : const Icon(Icons.download_rounded, size: 18),
                                                    label: const Text('Save QR'),
                                                  ),
                                                  TextButton.icon(
                                                    onPressed: () => _showQrZoom(pm),
                                                    icon: const Icon(Icons.zoom_in_rounded, size: 18),
                                                    label: const Text('Zoom QR'),
                                                  ),
                                                ],
                                              ),
                                            ),
                                          ],
                                        ),
                                      ],
                                    ],
                                  ),
                                ),
                              ),
                            );
                          }),
                        const SizedBox(height: AppSizes.lg),
                        const Text(
                          '2. Submit Transaction ID & Screenshot',
                          style: TextStyle(fontSize: AppSizes.fontLg, fontWeight: FontWeight.w700),
                        ),
                        const SizedBox(height: AppSizes.sm),
                        Form(
                          key: _formKey,
                          child: Card(
                            child: Padding(
                              padding: const EdgeInsets.all(AppSizes.md),
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.stretch,
                                children: [
                                  if (_selectedMethod != null)
                                    Padding(
                                      padding: const EdgeInsets.only(bottom: AppSizes.sm),
                                      child: Text(
                                        'Selected Account: ${_selectedMethod!.title}',
                                        style: const TextStyle(fontWeight: FontWeight.w600, color: AppColors.primary),
                                      ),
                                    ),
                                  AppTextField(
                                    controller: _txnRefCtrl,
                                    label: 'Transaction ID / Reference *',
                                    hint: 'e.g. TXN987654 or Bank Ref',
                                    validator: (v) {
                                      if (v == null || v.trim().isEmpty) {
                                        return 'Transaction ID is required';
                                      }
                                      if (v.trim().length < 4) {
                                        return 'Enter valid transaction reference';
                                      }
                                      return null;
                                    },
                                  ),
                                  const SizedBox(height: AppSizes.md),
                                  OutlinedButton.icon(
                                    onPressed: isUploading ? null : _pickProofImage,
                                    icon: const Icon(Icons.add_photo_alternate_outlined),
                                    label: Text(_pickedImage == null ? 'Select Payment Screenshot *' : 'Change Screenshot'),
                                  ),
                                  if (_pickedImage != null) ...[
                                    const SizedBox(height: AppSizes.sm),
                                    ClipRRect(
                                      borderRadius: BorderRadius.circular(AppSizes.radiusSm),
                                      child: Image.file(
                                        File(_pickedImage!.path),
                                        height: 180,
                                        fit: BoxFit.cover,
                                      ),
                                    ),
                                  ],
                                  if (_submitError != null) ...[
                                    const SizedBox(height: AppSizes.sm),
                                    Container(
                                      padding: const EdgeInsets.all(AppSizes.sm),
                                      decoration: BoxDecoration(
                                        color: AppColors.dangerLight,
                                        borderRadius: BorderRadius.circular(AppSizes.radiusSm),
                                      ),
                                      child: Text(
                                        _submitError!,
                                        style: const TextStyle(color: AppColors.danger, fontSize: AppSizes.fontSm),
                                      ),
                                    ),
                                  ],
                                  const SizedBox(height: AppSizes.md),
                                  AppButton(
                                    label: 'Submit Payment Proof',
                                    isLoading: isUploading,
                                    onPressed: _submitProof,
                                  ),
                                ],
                              ),
                            ),
                          ),
                        ),
                      ],
                    ],
                  ),
                ),
      ),
    );
  }
}

class _PaymentStatusPill extends StatelessWidget {
  final String status;

  const _PaymentStatusPill({required this.status});

  @override
  Widget build(BuildContext context) {
    Color bg = AppColors.warningLight;
    Color fg = AppColors.warning;
    String label = 'Awaiting Proof';
    if (status == 'under_verification') {
      bg = AppColors.warningLight;
      fg = AppColors.warning;
      label = 'Pending Verification';
    } else if (status == 'verified') {
      bg = AppColors.successLight;
      fg = AppColors.success;
      label = 'Verified';
    } else if (status == 'rejected') {
      bg = AppColors.dangerLight;
      fg = AppColors.danger;
      label = 'Rejected';
    }
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
      decoration: BoxDecoration(color: bg, borderRadius: BorderRadius.circular(999)),
      child: Text(label, style: TextStyle(color: fg, fontSize: AppSizes.fontXs, fontWeight: FontWeight.w700)),
    );
  }
}
