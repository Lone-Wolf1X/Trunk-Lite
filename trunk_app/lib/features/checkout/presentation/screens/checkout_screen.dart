import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:provider/provider.dart';
import '../../../../core/constants/api_endpoints.dart';
import '../../../../core/constants/app_colors.dart';
import '../../../../core/constants/app_sizes.dart';
import '../../../../core/network/api_client.dart';
import '../../../../core/utils/formatters.dart';
import '../../../../core/utils/helpers.dart';
import '../../../../core/utils/validators.dart';
import '../../../../shared/widgets/app_button.dart';
import '../../../../shared/widgets/app_text_field.dart';
import '../../../../shared/widgets/empty_state.dart';
import '../../../auth/presentation/providers/auth_provider.dart';
import '../../../cart/presentation/providers/cart_provider.dart';
import '../../../orders/presentation/providers/orders_provider.dart';
import '../../../profile/data/profile_models.dart';
import '../../../profile/presentation/providers/profile_provider.dart';

class CheckoutScreen extends StatefulWidget {
  const CheckoutScreen({super.key});

  @override
  State<CheckoutScreen> createState() => _CheckoutScreenState();
}

class _CheckoutScreenState extends State<CheckoutScreen> {
  final _formKey = GlobalKey<FormState>();
  final _nameCtrl = TextEditingController();
  final _emailCtrl = TextEditingController();
  final _phoneCtrl = TextEditingController();
  final _addressCtrl = TextEditingController();
  final _landmarkCtrl = TextEditingController();
  final _cityCtrl = TextEditingController();
  final _notesCtrl = TextEditingController();

  String _province = 'Bagmati';
  String _paymentMode = 'cod';
  bool _saveAddress = false;
  final _voucherCtrl = TextEditingController();
  bool _redeemPoints = false;
  int _availablePoints = 0;

  static const _provinces = [
    'Koshi',
    'Madhesh',
    'Bagmati',
    'Gandaki',
    'Lumbini',
    'Karnali',
    'Sudurpashchim',
  ];

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) async {
      if (!mounted) return;
      final auth = context.read<AuthProvider>();
      final cart = context.read<CartProvider>();
      final ordersProv = context.read<OrdersProvider>();
      final payCfg = await ordersProv.loadPaymentMethods(force: true);
      if (mounted && payCfg != null && !payCfg.codEnabled && _paymentMode == 'cod') {
        setState(() => _paymentMode = 'pay_first');
      }
      if (auth.isAuthenticated) {
        try {
          final lRes = await ApiClient.instance.get(ApiEndpoints.loyalty);
          final lData = (lRes.data as Map<String, dynamic>?)?['data'] as Map<String, dynamic>? ?? {};
          final pts = int.tryParse(lData['points_balance']?.toString() ?? '') ?? 0;
          if (mounted) setState(() => _availablePoints = pts);
        } catch (_) {}
      }
      if (!mounted) return;
      if (auth.isAuthenticated) {
        if (cart.cart == null) await cart.loadCart();
        if (!mounted) return;
        final prof = context.read<ProfileProvider>();
        await prof.loadProfile();
        await prof.loadAddresses();
        if (!mounted) return;
        final p = prof.profile;
        if (p != null) {
          _nameCtrl.text = p.fullName;
          _emailCtrl.text = p.email;
          _phoneCtrl.text = p.phone;
        }
        if (prof.addresses.isNotEmpty) {
          final def = prof.addresses.firstWhere(
            (a) => a.isDefault,
            orElse: () => prof.addresses.first,
          );
          _applyAddress(def);
        }
      }
    });
  }

  void _applyAddress(Address a) {
    setState(() {
      _nameCtrl.text = a.fullName;
      _phoneCtrl.text = a.phone;
      _addressCtrl.text = a.addressLine1;
      _cityCtrl.text = a.city;
      if (_provinces.contains(a.province)) {
        _province = a.province;
      }
    });
  }

  @override
  void dispose() {
    _nameCtrl.dispose();
    _emailCtrl.dispose();
    _phoneCtrl.dispose();
    _addressCtrl.dispose();
    _landmarkCtrl.dispose();
    _cityCtrl.dispose();
    _notesCtrl.dispose();
    _voucherCtrl.dispose();
    super.dispose();
  }

  Future<void> _placeOrder() async {
    if (!_formKey.currentState!.validate()) return;
    final cartProvider = context.read<CartProvider>();
    final items = (cartProvider.cart?.items ?? [])
        .map((e) => {'product_id': e.productId, 'quantity': e.quantity})
        .toList();
    if (items.isEmpty) {
      AppHelpers.showSnackBar(context, 'Your cart is empty.', isError: true);
      return;
    }

    final ordersProvider = context.read<OrdersProvider>();
    final codAllowed = ordersProvider.paymentConfig?.codEnabled ?? true;
    final chosenMode = (!codAllowed && _paymentMode == 'cod') ? 'pay_first' : _paymentMode;
    final (order, err) = await ordersProvider.placeOrder(
      items: items,
      shipping: {
        'full_name': _nameCtrl.text.trim(),
        'email': _emailCtrl.text.trim(),
        'phone': _phoneCtrl.text.trim(),
        'address_line1': _addressCtrl.text.trim(),
        'address_line2': _landmarkCtrl.text.trim(),
        'city': _cityCtrl.text.trim(),
        'province': _province,
      },
      paymentMode: chosenMode,
      notes: _notesCtrl.text.trim(),
      saveAddress: _saveAddress,
      voucherCode: _voucherCtrl.text.trim(),
      redeemPoints: _redeemPoints ? _availablePoints : 0,
    );

    if (!mounted) return;
    if (err != null || order == null) {
      AppHelpers.showSnackBar(context, err ?? 'Could not place order.', isError: true);
      return;
    }

    cartProvider.resetLocal();
    context.go(
      '/order-success?orderId=${order.orderId}&orderNo=${Uri.encodeComponent(order.orderNo)}&total=${order.totalNpr}&paymentType=${Uri.encodeComponent(order.paymentMode)}',
    );
  }

  @override
  Widget build(BuildContext context) {
    final cart = context.watch<CartProvider>().cart;
    final addresses = context.watch<ProfileProvider>().addresses;
    final ordersProv = context.watch<OrdersProvider>();
    final isPlacing = ordersProv.isPlacingOrder;
    final payCfg = ordersProv.paymentConfig;
    final codAllowed = payCfg?.codEnabled ?? true;
    final effectivePaymentMode = (!codAllowed && _paymentMode == 'cod') ? 'pay_first' : _paymentMode;
    final isAuth = context.watch<AuthProvider>().isAuthenticated;

    if (cart == null || cart.items.isEmpty) {
      return Scaffold(
        appBar: AppBar(title: const Text('Checkout')),
        body: EmptyState(
          icon: Icons.shopping_cart_outlined,
          title: 'Your cart is empty',
          actionLabel: 'Go to Shop',
          onAction: () => context.go('/shop'),
        ),
      );
    }

    return Scaffold(
      appBar: AppBar(title: const Text('Checkout')),
      body: SingleChildScrollView(
        padding: const EdgeInsets.all(AppSizes.lg),
        child: Form(
          key: _formKey,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              if (isAuth && addresses.isNotEmpty) ...[
                DropdownButtonFormField<int>(
                  decoration: const InputDecoration(labelText: 'Use Saved Address'),
                  items: addresses
                      .map((a) => DropdownMenuItem(value: a.addressId, child: Text('${a.label} — ${a.city}')))
                      .toList(),
                  onChanged: (id) {
                    if (id == null) return;
                    _applyAddress(addresses.firstWhere((a) => a.addressId == id));
                  },
                ),
                const SizedBox(height: AppSizes.md),
              ],
              const Text('Shipping Address', style: TextStyle(fontSize: AppSizes.fontLg, fontWeight: FontWeight.w700)),
              const SizedBox(height: AppSizes.sm),
              AppTextField(
                controller: _nameCtrl,
                label: 'Full Name',
                validator: (v) => Validators.required(v, 'Full name'),
              ),
              const SizedBox(height: AppSizes.md),
              AppTextField(
                controller: _emailCtrl,
                label: 'Email',
                keyboardType: TextInputType.emailAddress,
                validator: Validators.email,
              ),
              const SizedBox(height: AppSizes.md),
              AppTextField(
                controller: _phoneCtrl,
                label: 'Mobile (98XXXXXXXX)',
                keyboardType: TextInputType.phone,
                validator: Validators.phone,
              ),
              const SizedBox(height: AppSizes.md),
              AppTextField(
                controller: _addressCtrl,
                label: 'Street / Tole Address',
                validator: (v) => Validators.required(v, 'Address'),
              ),
              const SizedBox(height: AppSizes.md),
              AppTextField(
                controller: _landmarkCtrl,
                label: 'Landmark (optional)',
              ),
              const SizedBox(height: AppSizes.md),
              Row(
                children: [
                  Expanded(
                    child: AppTextField(
                      controller: _cityCtrl,
                      label: 'City / Municipality',
                      validator: (v) => Validators.required(v, 'City'),
                    ),
                  ),
                  const SizedBox(width: AppSizes.md),
                  Expanded(
                    child: DropdownButtonFormField<String>(
                      value: _province,
                      decoration: const InputDecoration(labelText: 'Province'),
                      items: _provinces.map((p) => DropdownMenuItem(value: p, child: Text(p))).toList(),
                      onChanged: (v) => setState(() => _province = v ?? 'Bagmati'),
                    ),
                  ),
                ],
              ),
              if (isAuth)
                CheckboxListTile(
                  value: _saveAddress,
                  contentPadding: EdgeInsets.zero,
                  title: const Text('Save this address for future orders'),
                  onChanged: (v) => setState(() => _saveAddress = v ?? false),
                ),
              const SizedBox(height: AppSizes.lg),
              const Text('Payment Method', style: TextStyle(fontSize: AppSizes.fontLg, fontWeight: FontWeight.w700)),
              if (codAllowed)
                RadioListTile<String>(
                  contentPadding: EdgeInsets.zero,
                  value: 'cod',
                  groupValue: effectivePaymentMode,
                  title: const Text('Cash on Delivery (COD)'),
                  subtitle: const Text('Pay in cash when your order arrives'),
                  onChanged: (v) => setState(() => _paymentMode = v ?? 'cod'),
                ),
              RadioListTile<String>(
                contentPadding: EdgeInsets.zero,
                value: 'pay_first',
                groupValue: effectivePaymentMode,
                title: const Text('Pay First (Wallet / Bank QR)'),
                subtitle: const Text('Pay via eSewa, Khalti, or Bank QR and upload screenshot + Txn ID'),
                onChanged: (v) => setState(() => _paymentMode = v ?? 'pay_first'),
              ),
              if (effectivePaymentMode == 'pay_first')
                Container(
                  padding: const EdgeInsets.all(AppSizes.md),
                  margin: const EdgeInsets.only(bottom: AppSizes.md),
                  decoration: BoxDecoration(
                    color: AppColors.warningLight,
                    borderRadius: BorderRadius.circular(AppSizes.radiusSm),
                  ),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      const Text(
                        'After placing your order, you can view active Wallet/Bank QR codes, copy numbers or save QR, and upload your payment screenshot & transaction ID.',
                        style: TextStyle(fontSize: AppSizes.fontXs),
                      ),
                      if (payCfg != null && payCfg.methods.isNotEmpty) ...[
                        const SizedBox(height: 6),
                        Text(
                          'Accepted accounts: ${payCfg.methods.map((m) => m.title).join(', ')}',
                          style: const TextStyle(fontSize: AppSizes.fontXs, fontWeight: FontWeight.w600),
                        ),
                      ],
                    ],
                  ),
                ),
              AppTextField(
                controller: _notesCtrl,
                label: 'Order / Gift Notes (optional)',
              ),
              if (isAuth) ...[
                const SizedBox(height: AppSizes.md),
                Card(
                  child: Padding(
                    padding: const EdgeInsets.all(AppSizes.md),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Row(
                          mainAxisAlignment: MainAxisAlignment.spaceBetween,
                          children: [
                            const Text('Voucher & Loyalty Points', style: TextStyle(fontWeight: FontWeight.w700)),
                            TextButton(
                              onPressed: () => context.push('/rewards'),
                              child: const Text('Collect Vouchers'),
                            ),
                          ],
                        ),
                        TextField(
                          controller: _voucherCtrl,
                          textCapitalization: TextCapitalization.characters,
                          decoration: const InputDecoration(
                            labelText: 'Collected Voucher Code (optional)',
                            hintText: 'e.g. NEPAL100',
                            prefixIcon: Icon(Icons.confirmation_number_outlined),
                          ),
                        ),
                        if (_availablePoints >= 1000) ...[
                          const SizedBox(height: 8),
                          SwitchListTile.adaptive(
                            contentPadding: EdgeInsets.zero,
                            value: _redeemPoints,
                            onChanged: (v) => setState(() => _redeemPoints = v),
                            title: Text('Redeem $_availablePoints Points (worth NPR ${(_availablePoints / 1000).toStringAsFixed(2)})'),
                            subtitle: const Text('Applies to eligible targeted products only (1000 pts = Rs. 1)', style: TextStyle(fontSize: 11)),
                          ),
                        ],
                      ],
                    ),
                  ),
                ),
              ],
              const SizedBox(height: AppSizes.lg),
              Card(
                child: Padding(
                  padding: const EdgeInsets.all(AppSizes.md),
                  child: Column(
                    children: [
                      Row(
                        mainAxisAlignment: MainAxisAlignment.spaceBetween,
                        children: [
                          Text('Items (${cart.summary.itemCount})'),
                          Text(Formatters.formatPrice(cart.summary.subtotal)),
                        ],
                      ),
                      const SizedBox(height: AppSizes.xs),
                      Row(
                        mainAxisAlignment: MainAxisAlignment.spaceBetween,
                        children: [
                          const Text('Shipping'),
                          Text(cart.summary.shipping == 0 ? 'Free' : Formatters.formatPrice(cart.summary.shipping)),
                        ],
                      ),
                      const Divider(),
                      Row(
                        mainAxisAlignment: MainAxisAlignment.spaceBetween,
                        children: [
                          const Text('Total', style: TextStyle(fontWeight: FontWeight.w700)),
                          Text(
                            Formatters.formatPrice(cart.summary.total),
                            style: const TextStyle(fontWeight: FontWeight.w700, color: AppColors.primary),
                          ),
                        ],
                      ),
                    ],
                  ),
                ),
              ),
              const SizedBox(height: AppSizes.lg),
              AppButton(
                label: 'Place Order',
                isLoading: isPlacing,
                onPressed: _placeOrder,
              ),
            ],
          ),
        ),
      ),
    );
  }
}
