import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:go_router/go_router.dart';
import 'package:provider/provider.dart';
import '../../core/constants/app_colors.dart';
import '../../features/cart/presentation/providers/cart_provider.dart';

/// Curved BottomAppBar with elevated Center Home FloatingActionButton.
/// Index mapping: 0=Shop, 1=Bag, 2=Home(Center), 3=Orders, 4=Profile
class TrunkCurvedBottomBar extends StatelessWidget {
  final int currentIndex;

  const TrunkCurvedBottomBar({super.key, this.currentIndex = 2});

  void _navigate(BuildContext context, int idx) {
    if (idx == currentIndex) return;
    HapticFeedback.selectionClick();
    switch (idx) {
      case 0:
        context.push('/shop');
        break;
      case 1:
        context.push('/cart');
        break;
      case 2:
        context.go('/');
        break;
      case 3:
        context.push('/orders');
        break;
      case 4:
        context.push('/profile');
        break;
    }
  }

  @override
  Widget build(BuildContext context) {
    final primary = Theme.of(context).colorScheme.primary;
    final bagCount = context.watch<CartProvider?>()?.itemCount ?? 0;

    return BottomAppBar(
      shape: const CircularNotchedRectangle(),
      notchMargin: 8,
      color: Colors.white,
      surfaceTintColor: Colors.transparent,
      elevation: 14,
      shadowColor: Colors.black.withOpacity(0.14),
      padding: const EdgeInsets.symmetric(horizontal: 6),
      height: 64,
      child: Row(
        mainAxisAlignment: MainAxisAlignment.spaceAround,
        children: [
          _NavSlot(
            icon: Icons.storefront_outlined,
            activeIcon: Icons.storefront_rounded,
            label: 'Shop',
            active: currentIndex == 0,
            primary: primary,
            onTap: () => _navigate(context, 0),
          ),
          _NavSlot(
            icon: Icons.shopping_bag_outlined,
            activeIcon: Icons.shopping_bag_rounded,
            label: 'Bag',
            badgeCount: bagCount,
            active: currentIndex == 1,
            primary: primary,
            onTap: () => _navigate(context, 1),
          ),
          const SizedBox(width: 54), // space for center Home FAB notch
          _NavSlot(
            icon: Icons.receipt_long_outlined,
            activeIcon: Icons.receipt_long_rounded,
            label: 'Orders',
            active: currentIndex == 3,
            primary: primary,
            onTap: () => _navigate(context, 3),
          ),
          _NavSlot(
            icon: Icons.person_outline_rounded,
            activeIcon: Icons.person_rounded,
            label: 'Profile',
            active: currentIndex == 4,
            primary: primary,
            onTap: () => _navigate(context, 4),
          ),
        ],
      ),
    );
  }
}

class TrunkCenterHomeFab extends StatelessWidget {
  final bool isHomeActive;

  const TrunkCenterHomeFab({super.key, this.isHomeActive = true});

  @override
  Widget build(BuildContext context) {
    final primary = Theme.of(context).colorScheme.primary;
    return FloatingActionButton(
      onPressed: () {
        HapticFeedback.lightImpact();
        if (!isHomeActive) {
          context.go('/');
        }
      },
      elevation: 6,
      backgroundColor: primary,
      foregroundColor: Colors.white,
      shape: const CircleBorder(),
      tooltip: 'Home',
      child: const Icon(Icons.home_rounded, size: 28),
    );
  }
}

class _NavSlot extends StatelessWidget {
  final IconData icon;
  final IconData activeIcon;
  final String label;
  final int badgeCount;
  final bool active;
  final Color primary;
  final VoidCallback onTap;

  const _NavSlot({
    required this.icon,
    required this.activeIcon,
    required this.label,
    this.badgeCount = 0,
    required this.active,
    required this.primary,
    required this.onTap,
  });

  @override
  Widget build(BuildContext context) {
    final color = active ? primary : AppColors.textSecondary;
    final iconWidget = Icon(active ? activeIcon : icon, color: color, size: 23);

    return Expanded(
      child: InkWell(
        borderRadius: BorderRadius.circular(14),
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.symmetric(vertical: 6),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              badgeCount > 0
                  ? Badge(label: Text('$badgeCount'), child: iconWidget)
                  : iconWidget,
              const SizedBox(height: 2),
              Text(
                label,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: TextStyle(
                  fontSize: 11,
                  fontWeight: active ? FontWeight.w700 : FontWeight.w500,
                  color: color,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
