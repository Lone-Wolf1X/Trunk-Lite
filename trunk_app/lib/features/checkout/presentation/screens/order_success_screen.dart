import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:go_router/go_router.dart';
import 'package:provider/provider.dart';
import '../../../../core/constants/app_colors.dart';
import '../../../../core/constants/app_sizes.dart';
import '../../../../core/utils/formatters.dart';
import '../../../../core/utils/helpers.dart';
import '../../../../shared/widgets/app_button.dart';
import '../../../auth/presentation/providers/auth_provider.dart';

class OrderSuccessScreen extends StatelessWidget {
  final int orderId;
  final String orderNo;
  final double total;
  final String paymentType;

  const OrderSuccessScreen({
    super.key,
    required this.orderId,
    required this.orderNo,
    required this.total,
    this.paymentType = 'cod',
  });

  @override
  Widget build(BuildContext context) {
    final isAuth = context.watch<AuthProvider>().isAuthenticated;
    final isPayFirst = paymentType == 'pay_first';

    return Scaffold(
      body: SafeArea(
        child: Center(
          child: Padding(
            padding: const EdgeInsets.all(AppSizes.xl),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                Icon(
                  isPayFirst ? Icons.qr_code_scanner_rounded : Icons.check_circle_rounded,
                  size: 84,
                  color: isPayFirst ? AppColors.primary : AppColors.success,
                ),
                const SizedBox(height: AppSizes.md),
                Text(
                  isPayFirst ? 'Order Placed — Pay to Confirm' : 'Order Placed!',
                  textAlign: TextAlign.center,
                  style: const TextStyle(fontSize: AppSizes.fontXxl, fontWeight: FontWeight.w700),
                ),
                const SizedBox(height: AppSizes.sm),
                Row(
                  mainAxisAlignment: MainAxisAlignment.center,
                  children: [
                    Text(
                      orderNo,
                      style: const TextStyle(fontSize: AppSizes.fontLg, fontWeight: FontWeight.w600),
                    ),
                    IconButton(
                      icon: const Icon(Icons.copy, size: 18),
                      onPressed: () {
                        Clipboard.setData(ClipboardData(text: orderNo));
                        AppHelpers.showSnackBar(context, 'Order number copied.');
                      },
                    ),
                  ],
                ),
                Text(
                  'Total: ${Formatters.formatPrice(total)}',
                  style: const TextStyle(color: AppColors.textSecondary, fontWeight: FontWeight.w600),
                ),
                if (isPayFirst) ...[
                  const SizedBox(height: AppSizes.md),
                  Container(
                    padding: const EdgeInsets.all(AppSizes.md),
                    decoration: BoxDecoration(
                      color: AppColors.warningLight,
                      borderRadius: BorderRadius.circular(AppSizes.radiusMd),
                    ),
                    child: const Text(
                      'Please scan QR or copy Wallet/Bank details and upload your payment screenshot + Transaction ID. Your order stays Payment Pending Verification until Admin checks our statement.',
                      textAlign: TextAlign.center,
                      style: TextStyle(fontSize: AppSizes.fontXs),
                    ),
                  ),
                ],
                const SizedBox(height: AppSizes.xl),
                if (isPayFirst && isAuth && orderId > 0) ...[
                  AppButton(
                    label: 'Pay & Upload Proof Now',
                    onPressed: () => context.push(
                      '/order/$orderId/pay?orderNo=${Uri.encodeComponent(orderNo)}&total=$total',
                    ),
                  ),
                  const SizedBox(height: AppSizes.md),
                ],
                if (isAuth && orderId > 0)
                  AppButton(
                    label: 'View Order',
                    variant: isPayFirst ? AppButtonVariant.outline : AppButtonVariant.primary,
                    onPressed: () => context.go('/order/$orderId'),
                  ),
                const SizedBox(height: AppSizes.md),
                AppButton(
                  label: 'Continue Shopping',
                  variant: AppButtonVariant.outline,
                  onPressed: () => context.go('/'),
                ),
                if (!isAuth) ...[
                  const SizedBox(height: AppSizes.lg),
                  TextButton(
                    onPressed: () => context.push('/register'),
                    child: const Text('Create an account to track your orders easily'),
                  ),
                ],
              ],
            ),
          ),
        ),
      ),
    );
  }
}
