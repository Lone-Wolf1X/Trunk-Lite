import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:provider/provider.dart';
import 'core/constants/app_strings.dart';
import 'core/router/app_router.dart';
import 'core/theme/app_theme.dart';
import 'features/auth/presentation/providers/auth_provider.dart';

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
    _router ??= AppRouter.createRouter(authProvider);

    return MaterialApp.router(
      title: AppStrings.appName,
      theme: AppTheme.light(),
      routerConfig: _router,
      debugShowCheckedModeBanner: false,
    );
  }
}
