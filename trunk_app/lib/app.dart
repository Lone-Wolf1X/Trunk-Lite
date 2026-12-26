import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:provider/provider.dart';
import 'core/constants/app_strings.dart';
import 'core/notifications/push_service.dart';
import 'core/router/app_router.dart';
import 'core/theme/app_theme.dart';
import 'core/theme/theme_provider.dart';
import 'features/auth/presentation/providers/auth_provider.dart';
import 'shared/widgets/snowfall_overlay.dart';

class TrunkApp extends StatefulWidget {
  const TrunkApp({super.key});

  @override
  State<TrunkApp> createState() => _TrunkAppState();
}

class _TrunkAppState extends State<TrunkApp> {
  GoRouter? _router;

  @override
  Widget build(BuildContext context) {
    final authProvider = context.read<AuthProvider>();
    final themeProvider = context.watch<ThemeProvider?>();
    _router ??= AppRouter.createRouter(authProvider);
    PushService.instance.onNavigate = (link) => _router?.push(link);

    return MaterialApp.router(
      title: AppStrings.appName,
      theme: AppTheme.light(themeProvider?.mode ?? SeasonalThemeMode.classic),
      routerConfig: _router,
      debugShowCheckedModeBanner: false,
      builder: (context, child) {
        final showSnow = themeProvider?.snowfallEnabled ?? true;
        return Stack(
          children: [
            if (child != null) child,
            if (showSnow) const Positioned.fill(child: SnowfallOverlay()),
          ],
        );
      },
    );
  }
}
