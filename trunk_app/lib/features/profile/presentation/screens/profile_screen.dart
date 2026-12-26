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
    if (!mounted) return;
    context.go('/login');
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
          final authProv = context.read<AuthProvider>();
          final cid = p?.id ?? authProv.userId ?? authProv.customer?.id ?? 0;
          final name = p?.fullName ?? authProv.customer?.fullName ?? 'Customer';
          final email = p?.email ?? authProv.customer?.email ?? '';
          final phone = p?.phone ?? authProv.customer?.phone ?? '';
          final initial = name.isNotEmpty ? name[0].toUpperCase() : 'T';

          return ListView(
            padding: const EdgeInsets.all(AppSizes.lg),
            children: [
              Container(
                padding: const EdgeInsets.all(AppSizes.lg),
                decoration: BoxDecoration(
                  gradient: const LinearGradient(
                    begin: Alignment.topLeft,
                    end: Alignment.bottomRight,
                    colors: [Color(0xFF0F3D5E), Color(0xFF0F766E)],
                  ),
                  borderRadius: BorderRadius.circular(20),
                  boxShadow: [
                    BoxShadow(
                      color: const Color(0xFF0F766E).withOpacity(0.22),
                      blurRadius: 16,
                      offset: const Offset(0, 8),
                    ),
                  ],
                ),
                child: Row(
                  children: [
                    CircleAvatar(
                      radius: 26,
                      backgroundColor: Colors.white.withOpacity(0.2),
                      child: Text(
                        initial,
                        style: const TextStyle(
                          fontSize: 20,
                          fontWeight: FontWeight.w800,
                          color: Colors.white,
                        ),
                      ),
                    ),
                    const SizedBox(width: AppSizes.md),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            name,
                            maxLines: 2,
                            overflow: TextOverflow.ellipsis,
                            style: const TextStyle(
                              fontSize: 16,
                              fontWeight: FontWeight.w700,
                              color: Colors.white,
                              height: 1.2,
                            ),
                          ),
                          const SizedBox(height: 5),
                          Container(
                            padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 2),
                            decoration: BoxDecoration(
                              color: Colors.white.withOpacity(0.2),
                              borderRadius: BorderRadius.circular(99),
                            ),
                            child: Text(
                              'Customer ID: #${cid > 0 ? cid : '—'}',
                              style: const TextStyle(
                                color: Colors.white,
                                fontSize: 11,
                                fontWeight: FontWeight.w700,
                              ),
                            ),
                          ),
                        ],
                      ),
                    ),
                    IconButton(
                      icon: const Icon(Icons.edit_outlined, color: Colors.white),
                      tooltip: 'Customer Info',
                      onPressed: () => context.push('/profile/edit'),
                    ),
                  ],
                ),
              ),
              const SizedBox(height: AppSizes.lg),
              Card(
                child: Column(
                  children: [
                    ListTile(
                      visualDensity: VisualDensity.compact,
                      leading: const Icon(Icons.card_giftcard_rounded, size: 20, color: Color(0xFF0F766E)),
                      title: const Text('Daily Rewards & Vouchers', style: TextStyle(fontSize: 13.5, fontWeight: FontWeight.w600)),
                      subtitle: const Text('Check-in streak, Spin & Win & vouchers', style: TextStyle(fontSize: 11.5)),
                      trailing: const Icon(Icons.chevron_right, size: 18),
                      onTap: () => context.push('/rewards'),
                    ),
                    const Divider(height: 1),
                    ListTile(
                      visualDensity: VisualDensity.compact,
                      leading: const Icon(Icons.badge_outlined, size: 20, color: AppColors.primary),
                      title: const Text('Customer Info & Privacy', style: TextStyle(fontSize: 13.5, fontWeight: FontWeight.w600)),
                      subtitle: const Text('View or edit your private email & phone', style: TextStyle(fontSize: 11.5)),
                      trailing: const Icon(Icons.chevron_right, size: 18),
                      onTap: () {
                        showModalBottomSheet<void>(
                          context: context,
                          builder: (ctx) => SafeArea(
                            child: Padding(
                              padding: const EdgeInsets.all(AppSizes.lg),
                              child: Column(
                                mainAxisSize: MainAxisSize.min,
                                crossAxisAlignment: CrossAxisAlignment.stretch,
                                children: [
                                  const Text('Private Customer Info', style: TextStyle(fontSize: 17, fontWeight: FontWeight.w800)),
                                  const SizedBox(height: 12),
                                  ListTile(
                                    leading: const Icon(Icons.perm_identity),
                                    title: const Text('Customer ID'),
                                    subtitle: Text('#${cid > 0 ? cid : '—'}'),
                                  ),
                                  ListTile(
                                    leading: const Icon(Icons.email_outlined),
                                    title: const Text('Email'),
                                    subtitle: Text(email.isNotEmpty ? email : 'Not set'),
                                  ),
                                  ListTile(
                                    leading: const Icon(Icons.phone_outlined),
                                    title: const Text('Phone'),
                                    subtitle: Text(phone.isNotEmpty ? phone : 'Not set'),
                                  ),
                                  const SizedBox(height: 8),
                                  ElevatedButton(
                                    onPressed: () {
                                      Navigator.of(ctx).pop();
                                      context.push('/profile/edit');
                                    },
                                    child: const Text('Edit Info'),
                                  ),
                                ],
                              ),
                            ),
                          ),
                        );
                      },
                    ),
                    const Divider(height: 1),
                    ListTile(
                      leading: const Icon(Icons.receipt_long_outlined, color: Color(0xFF0F766E)),
                      title: const Text('My Orders', style: TextStyle(fontWeight: FontWeight.w600)),
                      trailing: const Icon(Icons.chevron_right),
                      onTap: () => context.push('/orders'),
                    ),
                    const Divider(height: 1),
                    ListTile(
                      leading: const Icon(Icons.favorite_outline, color: AppColors.danger),
                      title: const Text('Wishlist', style: TextStyle(fontWeight: FontWeight.w600)),
                      trailing: const Icon(Icons.chevron_right),
                      onTap: () => context.push('/wishlist'),
                    ),
                    const Divider(height: 1),
                    ListTile(
                      leading: const Icon(Icons.location_on_outlined, color: AppColors.primary),
                      title: const Text('Address Book', style: TextStyle(fontWeight: FontWeight.w600)),
                      trailing: const Icon(Icons.chevron_right),
                      onTap: () => context.push('/addresses'),
                    ),
                    const Divider(height: 1),
                    ListTile(
                      leading: const Icon(Icons.notifications_outlined, color: AppColors.warning),
                      title: const Text('Notifications', style: TextStyle(fontWeight: FontWeight.w600)),
                      trailing: const Icon(Icons.chevron_right),
                      onTap: () => context.push('/notifications'),
                    ),
                  ],
                ),
              ),
              const SizedBox(height: AppSizes.md),
              Card(
                child: Column(
                  children: [
                    ListTile(
                      leading: const Icon(Icons.lock_outline),
                      title: const Text('Change Password', style: TextStyle(fontWeight: FontWeight.w600)),
                      trailing: const Icon(Icons.chevron_right),
                      onTap: () => context.push('/profile/change-password'),
                    ),
                    const Divider(height: 1),
                    ListTile(
                      leading: const Icon(Icons.palette_outlined),
                      title: const Text('Seasonal Theme', style: TextStyle(fontWeight: FontWeight.w600)),
                      subtitle: Text(context.watch<ThemeProvider>().modeLabel),
                      trailing: const Icon(Icons.chevron_right),
                      onTap: () => _showThemePicker(context),
                    ),
                    const Divider(height: 1),
                    ListTile(
                      leading: const Icon(Icons.slideshow_outlined),
                      title: const Text('Welcome Tour', style: TextStyle(fontWeight: FontWeight.w600)),
                      subtitle: const Text('Preview intro screens & take screenshots'),
                      trailing: const Icon(Icons.chevron_right),
                      onTap: () => context.push('/onboarding?preview=1'),
                    ),
                    const Divider(height: 1),
                    ListTile(
                      leading: const Icon(Icons.system_update_outlined),
                      title: const Text('Check for App Updates', style: TextStyle(fontWeight: FontWeight.w600)),
                      subtitle: Text('Installed: v${_installedVersion.versionName} (Build ${_installedVersion.versionCode})'),
                      trailing: const Icon(Icons.chevron_right),
                      onTap: () {
                        HapticFeedback.selectionClick();
                        AppUpdateService.instance.checkAndPromptIfNeeded(context, manual: true);
                      },
                    ),
                    const Divider(height: 1),
                    ListTile(
                      leading: const Icon(Icons.info_outline),
                      title: const Text('About Trunk', style: TextStyle(fontWeight: FontWeight.w600)),
                      trailing: const Icon(Icons.chevron_right),
                      onTap: () => context.push('/about'),
                    ),
                  ],
                ),
              ),
              const SizedBox(height: AppSizes.md),
              Card(
                child: ListTile(
                  leading: const Icon(Icons.logout, color: AppColors.danger),
                  title: const Text('Logout', style: TextStyle(color: AppColors.danger, fontWeight: FontWeight.w700)),
                  onTap: _logout,
                ),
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
