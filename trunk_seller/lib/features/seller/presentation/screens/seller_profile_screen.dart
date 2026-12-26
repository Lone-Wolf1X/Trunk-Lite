import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../../../core/constants/app_sizes.dart';
import '../../../../core/services/app_update_service.dart';
import '../../../../core/utils/helpers.dart';
import '../../../../shared/widgets/app_button.dart';
import '../../../../shared/widgets/app_text_field.dart';
import '../../../../shared/widgets/loading_indicator.dart';
import '../providers/seller_provider.dart';

class SellerProfileScreen extends StatefulWidget {
  const SellerProfileScreen({super.key});

  @override
  State<SellerProfileScreen> createState() => _SellerProfileScreenState();
}

class _SellerProfileScreenState extends State<SellerProfileScreen> {
  final _shopCtrl = TextEditingController();
  final _bankCtrl = TextEditingController();
  final _accNameCtrl = TextEditingController();
  final _accNoCtrl = TextEditingController();
  final _branchCtrl = TextEditingController();
  final _cipsCtrl = TextEditingController();
  final _esewaCtrl = TextEditingController();
  bool _populated = false;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) context.read<SellerProvider>().loadProfile();
    });
  }

  @override
  void dispose() {
    _shopCtrl.dispose();
    _bankCtrl.dispose();
    _accNameCtrl.dispose();
    _accNoCtrl.dispose();
    _branchCtrl.dispose();
    _cipsCtrl.dispose();
    _esewaCtrl.dispose();
    super.dispose();
  }

  Future<void> _save() async {
    final err = await context.read<SellerProvider>().updateProfile({
      'shop_name': _shopCtrl.text.trim(),
      'bank_name': _bankCtrl.text.trim(),
      'bank_account_name': _accNameCtrl.text.trim(),
      'bank_account_no': _accNoCtrl.text.trim(),
      'bank_branch': _branchCtrl.text.trim(),
      'connectips_id': _cipsCtrl.text.trim(),
      'esewa_id': _esewaCtrl.text.trim(),
    });
    if (!mounted) return;
    AppHelpers.showSnackBar(context, err ?? 'Profile updated.', isError: err != null);
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Seller Profile')),
      body: Consumer<SellerProvider>(
        builder: (context, provider, _) {
          if (provider.isLoading && provider.profile == null) return const LoadingIndicator();
          final p = provider.profile;
          if (p != null && !_populated) {
            _populated = true;
            _shopCtrl.text = p.shopName;
            _bankCtrl.text = p.bankName ?? '';
            _accNameCtrl.text = p.bankAccountName ?? '';
            _accNoCtrl.text = p.bankAccountNo ?? '';
            _branchCtrl.text = p.bankBranch ?? '';
            _cipsCtrl.text = p.connectipsId ?? '';
            _esewaCtrl.text = p.esewaId ?? '';
          }

          return SingleChildScrollView(
            padding: const EdgeInsets.all(AppSizes.lg),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                if (p != null)
                  Container(
                    padding: const EdgeInsets.all(AppSizes.lg),
                    margin: const EdgeInsets.only(bottom: AppSizes.lg),
                    decoration: BoxDecoration(
                      gradient: const LinearGradient(
                        begin: Alignment.topLeft,
                        end: Alignment.bottomRight,
                        colors: [Color(0xFF0F3D5E), Color(0xFF0F766E)],
                      ),
                      borderRadius: BorderRadius.circular(20),
                      boxShadow: [
                        BoxShadow(
                          color: const Color(0xFF0F766E).withOpacity(0.2),
                          blurRadius: 14,
                          offset: const Offset(0, 6),
                        ),
                      ],
                    ),
                    child: Row(
                      children: [
                        CircleAvatar(
                          radius: 28,
                          backgroundColor: Colors.white.withOpacity(0.2),
                          child: Text(
                            p.shopName.isNotEmpty ? p.shopName[0].toUpperCase() : 'S',
                            style: const TextStyle(fontSize: 22, fontWeight: FontWeight.w800, color: Colors.white),
                          ),
                        ),
                        const SizedBox(width: 14),
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(
                                p.shopName,
                                maxLines: 2,
                                overflow: TextOverflow.ellipsis,
                                style: const TextStyle(
                                  fontSize: 17,
                                  fontWeight: FontWeight.w700,
                                  color: Colors.white,
                                  height: 1.2,
                                ),
                              ),
                              const SizedBox(height: 3),
                              Text(
                                p.email,
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                style: const TextStyle(fontSize: 12.5, color: Colors.white70),
                              ),
                              const SizedBox(height: 6),
                              Wrap(
                                spacing: 6,
                                children: [
                                  Container(
                                    padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
                                    decoration: BoxDecoration(
                                      color: Colors.white.withOpacity(0.2),
                                      borderRadius: BorderRadius.circular(99),
                                    ),
                                    child: Text(
                                      'Shop: ${p.status.toUpperCase()}',
                                      style: const TextStyle(fontSize: 10.5, fontWeight: FontWeight.w700, color: Colors.white),
                                    ),
                                  ),
                                  Container(
                                    padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
                                    decoration: BoxDecoration(
                                      color: Colors.white.withOpacity(0.2),
                                      borderRadius: BorderRadius.circular(99),
                                    ),
                                    child: Text(
                                      'KYC: ${p.kycStatus.toUpperCase()}',
                                      style: const TextStyle(fontSize: 10.5, fontWeight: FontWeight.w700, color: Colors.white),
                                    ),
                                  ),
                                ],
                              ),
                            ],
                          ),
                        ),
                      ],
                    ),
                  ),
                Card(
                  child: Padding(
                    padding: const EdgeInsets.all(AppSizes.md),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        const Text(
                          'Store & Payout Details',
                          style: TextStyle(fontSize: 15, fontWeight: FontWeight.w700),
                        ),
                        const SizedBox(height: AppSizes.md),
                        AppTextField(controller: _shopCtrl, label: 'Shop Name'),
                        const SizedBox(height: AppSizes.sm),
                        AppTextField(controller: _bankCtrl, label: 'Bank Name'),
                        const SizedBox(height: AppSizes.sm),
                        AppTextField(controller: _accNameCtrl, label: 'Account Holder Name'),
                        const SizedBox(height: AppSizes.sm),
                        AppTextField(controller: _accNoCtrl, label: 'Account Number'),
                        const SizedBox(height: AppSizes.sm),
                        AppTextField(controller: _branchCtrl, label: 'Bank Branch'),
                        const SizedBox(height: AppSizes.sm),
                        AppTextField(controller: _cipsCtrl, label: 'ConnectIPS ID'),
                        const SizedBox(height: AppSizes.sm),
                        AppTextField(controller: _esewaCtrl, label: 'eSewa ID'),
                        const SizedBox(height: AppSizes.md),
                        AppButton(label: 'Save Changes', isLoading: provider.isLoading, onPressed: _save),
                      ],
                    ),
                  ),
                ),
                const SizedBox(height: AppSizes.md),
                Card(
                  child: ListTile(
                    leading: const Icon(Icons.system_update_outlined),
                    title: const Text('Check for App Updates', style: TextStyle(fontWeight: FontWeight.w600)),
                    subtitle: const Text('Installed: v${AppUpdateService.currentVersionName} (Build ${AppUpdateService.currentVersionCode})'),
                    trailing: const Icon(Icons.chevron_right),
                    onTap: () => AppUpdateService.instance.checkAndPromptIfNeeded(context, manual: true),
                  ),
                ),
                const SizedBox(height: AppSizes.md),
                AppButton(
                  label: 'Logout',
                  variant: AppButtonVariant.danger,
                  onPressed: () async {
                    final ok = await AppHelpers.showConfirmDialog(context, 'Logout', 'Logout from Trunk Seller?');
                    if (ok && context.mounted) await provider.logout();
                  },
                ),
                const SizedBox(height: AppSizes.xl),
                const Center(
                  child: Text(
                    'Made in Nepal 🇳🇵 • NextGen Innovations',
                    textAlign: TextAlign.center,
                    style: TextStyle(fontSize: 12, color: Colors.grey),
                  ),
                ),
              ],
            ),
          );
        },
      ),
    );
  }
}
