import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:go_router/go_router.dart';
import 'package:provider/provider.dart';
import '../../../../core/constants/app_colors.dart';
import '../../../../core/constants/app_sizes.dart';
import '../../../../core/services/app_update_service.dart';
import '../../../../core/theme/theme_provider.dart';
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
  AppVersionInfo _installedVersion = const AppVersionInfo(versionCode: 1, versionName: '1.0.0');

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) async {
      if (!mounted) return;
      context.read<ProfileProvider>().loadProfile();
      final ver = await AppUpdateService.instance.getInstalledVersion();
      if (mounted) {
        setState(() => _installedVersion = ver);
      }
    });
  }

  void _showThemePicker(BuildContext context) {
    final themeProv = context.read<ThemeProvider>();
    showModalBottomSheet<void>(
      context: context,
      showDragHandle: true,
      builder: (ctx) => SafeArea(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(AppSizes.lg, 0, AppSizes.lg, AppSizes.lg),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              const Text('App Theme', style: TextStyle(fontSize: AppSizes.fontLg, fontWeight: FontWeight.w700)),
              const SizedBox(height: 4),
              const Text('Pick a light seasonal accent for Trunk.', style: TextStyle(fontSize: AppSizes.fontXs, color: AppColors.textSecondary)),
              const SizedBox(height: AppSizes.md),
              ...SeasonalThemeMode.values.map((m) {
                final selected = themeProv.mode == m;
                final label = m == SeasonalThemeMode.valentine
                    ? 'Valentine Rose'
                    : (m == SeasonalThemeMode.newYear ? 'New Year Gold & Teal' : 'TRUNK Classic');
                final icon = m == SeasonalThemeMode.valentine
                    ? Icons.favorite_rounded
                    : (m == SeasonalThemeMode.newYear ? Icons.auto_awesome_rounded : Icons.palette_outlined);
                return ListTile(
                  leading: Icon(icon, color: Theme.of(ctx).colorScheme.primary),
                  title: Text(label, style: TextStyle(fontWeight: selected ? FontWeight.w700 : FontWeight.w500)),
                  trailing: selected ? Icon(Icons.check_circle_rounded, color: Theme.of(ctx).colorScheme.primary) : null,
                  onTap: () {
                    HapticFeedback.selectionClick();
                    themeProv.setMode(m);
                    Navigator.of(ctx).pop();
                  },
                );
              }),
            ],
          ),
        ),
      ),
    );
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
              ListTile(
                leading: const Icon(Icons.palette_outlined),
                title: const Text('Seasonal Theme'),
                subtitle: Text(context.watch<ThemeProvider>().modeLabel),
                trailing: const Icon(Icons.chevron_right),
                onTap: () => _showThemePicker(context),
              ),
              ListTile(
                leading: const Icon(Icons.system_update_outlined),
                title: const Text('Check for App Updates'),
                subtitle: Text('Installed: v${_installedVersion.versionName} (Build ${_installedVersion.versionCode})'),
                trailing: const Icon(Icons.chevron_right),
                onTap: () {
                  HapticFeedback.selectionClick();
                  AppUpdateService.instance.checkAndPromptIfNeeded(context, manual: true);
                },
              ),
              ListTile(
                leading: const Icon(Icons.info_outline),
                title: const Text('About Trunk'),
                trailing: const Icon(Icons.chevron_right),
                onTap: () => context.push('/about'),
              ),
              const Divider(),
              ListTile(
                leading: const Icon(Icons.logout, color: AppColors.danger),
                title: const Text('Logout', style: TextStyle(color: AppColors.danger, fontWeight: FontWeight.w600)),
                onTap: _logout,
              ),
              const SizedBox(height: AppSizes.xl),
              Center(
                child: Column(
                  children: [
                    Image.asset(
                      'assets/images/trunk_logo.png',
                      height: 22,
                      fit: BoxFit.contain,
                      errorBuilder: (_, __, ___) => const SizedBox.shrink(),
                    ),
                    const SizedBox(height: 6),
                    Text(
                      'Trunk App v${_installedVersion.versionName} (Build ${_installedVersion.versionCode})',
                      style: const TextStyle(color: AppColors.textMuted, fontSize: 12),
                    ),
                    const SizedBox(height: 4),
                    const Text(
                      'Made in Nepal 🇳🇵 • Developed & Managed by NextGen Innovations',
                      textAlign: TextAlign.center,
                      style: TextStyle(color: AppColors.textMuted, fontSize: 12),
                    ),
                  ],
                ),
              ),
            ],
          );
        },
      ),
    );
  }
}
