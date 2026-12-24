import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:provider/provider.dart';
import '../../../../core/constants/app_colors.dart';
import '../../../../core/constants/app_sizes.dart';
import '../../../../core/utils/helpers.dart';
import '../../../../shared/widgets/loading_indicator.dart';
import '../../../auth/presentation/providers/auth_provider.dart';
import '../../../cart/presentation/providers/cart_provider.dart';
import '../../../orders/presentation/providers/orders_provider.dart';
import '../../../wishlist/presentation/providers/wishlist_provider.dart';
import '../providers/profile_provider.dart';

class ProfileScreen extends StatefulWidget {
  const ProfileScreen({super.key});

  @override
  State<ProfileScreen> createState() => _ProfileScreenState();
}

class _ProfileScreenState extends State<ProfileScreen> {
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) {
        context.read<ProfileProvider>().loadProfile();
      }
    });
  }

  Future<void> _logout() async {
    final ok = await AppHelpers.showConfirmDialog(
      context,
      'Logout',
      'Are you sure you want to logout?',
    );
    if (!ok || !mounted) return;
    context.read<CartProvider>().resetLocal();
    context.read<OrdersProvider>().resetLocal();
    context.read<WishlistProvider>().resetLocal();
    context.read<ProfileProvider>().resetLocal();
    await context.read<AuthProvider>().logout();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Profile')),
      body: Consumer<ProfileProvider>(
        builder: (context, provider, _) {
          if (provider.isLoading && provider.profile == null) {
            return const LoadingIndicator();
          }
          final p = provider.profile;
          final name = p?.fullName ?? context.read<AuthProvider>().customer?.fullName ?? 'Customer';
          final email = p?.email ?? context.read<AuthProvider>().customer?.email ?? '';
          final phone = p?.phone ?? context.read<AuthProvider>().customer?.phone ?? '';
          final initial = name.isNotEmpty ? name[0].toUpperCase() : 'T';

          return ListView(
            padding: const EdgeInsets.all(AppSizes.lg),
            children: [
              Card(
                child: Padding(
                  padding: const EdgeInsets.all(AppSizes.lg),
                  child: Row(
                    children: [
                      CircleAvatar(
                        radius: 32,
                        backgroundColor: AppColors.primary.withOpacity(0.12),
                        child: Text(
                          initial,
                          style: const TextStyle(
                            fontSize: 24,
                            fontWeight: FontWeight.w700,
                            color: AppColors.primary,
                          ),
                        ),
                      ),
                      const SizedBox(width: AppSizes.md),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(name, style: const TextStyle(fontSize: AppSizes.fontLg, fontWeight: FontWeight.w700)),
                            if (email.isNotEmpty) Text(email, style: const TextStyle(color: AppColors.textSecondary)),
                            if (phone.isNotEmpty) Text(phone, style: const TextStyle(color: AppColors.textSecondary)),
                          ],
                        ),
                      ),
                      IconButton(
                        icon: const Icon(Icons.edit_outlined),
                        onPressed: () => context.push('/profile/edit'),
                      ),
                    ],
                  ),
                ),
              ),
              const SizedBox(height: AppSizes.md),
              ListTile(
                leading: const Icon(Icons.receipt_long_outlined),
                title: const Text('My Orders'),
                trailing: const Icon(Icons.chevron_right),
                onTap: () => context.push('/orders'),
              ),
              ListTile(
                leading: const Icon(Icons.favorite_outline),
                title: const Text('Wishlist'),
                trailing: const Icon(Icons.chevron_right),
                onTap: () => context.push('/wishlist'),
              ),
              ListTile(
                leading: const Icon(Icons.location_on_outlined),
                title: const Text('Address Book'),
                trailing: const Icon(Icons.chevron_right),
                onTap: () => context.push('/addresses'),
              ),
              ListTile(
                leading: const Icon(Icons.notifications_outlined),
                title: const Text('Notifications'),
                trailing: const Icon(Icons.chevron_right),
                onTap: () => context.push('/notifications'),
              ),
              ListTile(
                leading: const Icon(Icons.lock_outline),
                title: const Text('Change Password'),
                trailing: const Icon(Icons.chevron_right),
                onTap: () => context.push('/profile/change-password'),
              ),
              const Divider(),
              ListTile(
                leading: const Icon(Icons.logout, color: AppColors.danger),
                title: const Text('Logout', style: TextStyle(color: AppColors.danger, fontWeight: FontWeight.w600)),
                onTap: _logout,
              ),
              const SizedBox(height: AppSizes.xl),
              const Center(
                child: Text('Trunk App v1.0.0', style: TextStyle(color: AppColors.textMuted, fontSize: 12)),
              ),
            ],
          );
        },
      ),
    );
  }
}
