import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:provider/provider.dart';
import 'core/notifications/push_service.dart';
import 'core/router/app_router.dart';
import 'core/theme/app_theme.dart';
import 'features/seller/presentation/providers/seller_provider.dart';

class TrunkSellerApp extends StatefulWidget {
  const TrunkSellerApp({super.key});

  @override
  State<TrunkSellerApp> createState() => _TrunkSellerAppState();
}

class _TrunkSellerAppState extends State<TrunkSellerApp> {
  GoRouter? _router;

  @override
  void initState() {
    super.initState();
    Future.microtask(() {
      if (mounted) {
        context.read<SellerProvider>().checkAuth();
      }
    });
  }

  @override
  Widget build(BuildContext context) {
    final sellerProvider = context.read<SellerProvider>();
    _router ??= AppRouter.createRouter(sellerProvider);
    PushService.instance.onNavigate = (link) => _router?.push(link);

    return MaterialApp.router(
      title: 'Trunk Seller',
      theme: AppTheme.light(),
      routerConfig: _router,
      debugShowCheckedModeBanner: false,
    );
  }
}
