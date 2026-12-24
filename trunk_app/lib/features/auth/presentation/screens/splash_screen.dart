import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../../../core/constants/api_endpoints.dart';
import '../../../../core/constants/app_colors.dart';
import '../../../../core/constants/app_sizes.dart';
import '../../../../core/constants/app_strings.dart';
import '../../../../core/network/api_client.dart';
import '../../../../core/utils/helpers.dart';
import '../providers/auth_provider.dart';

class SplashScreen extends StatefulWidget {
  const SplashScreen({super.key});

  @override
  State<SplashScreen> createState() => _SplashScreenState();
}

class _SplashScreenState extends State<SplashScreen> {
  @override
  void initState() {
    super.initState();
    Future.microtask(() {
      if (mounted) {
        context.read<AuthProvider>().checkAuth();
      }
    });
  }

  Future<void> _testHealth() async {
    try {
      final res = await ApiClient.instance.get(ApiEndpoints.health);
      if (!mounted) return;
      AppHelpers.showSnackBar(
        context,
        'API OK: ${res.data is Map ? res.data['message'] : res.statusCode}',
      );
    } catch (e) {
      if (!mounted) return;
      AppHelpers.showSnackBar(context, e.toString(), isError: true);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: Center(
        child: Padding(
          padding: const EdgeInsets.all(AppSizes.xl),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              const Icon(Icons.card_giftcard_rounded, size: 72, color: AppColors.primary),
              const SizedBox(height: AppSizes.md),
              const Text(
                AppStrings.appName,
                style: TextStyle(fontSize: AppSizes.fontDisplay, fontWeight: FontWeight.w700),
              ),
              const SizedBox(height: AppSizes.xs),
              const Text(
                AppStrings.tagline,
                style: TextStyle(color: AppColors.textSecondary),
              ),
              const SizedBox(height: AppSizes.xl),
              const CircularProgressIndicator(color: AppColors.primary),
              const SizedBox(height: AppSizes.xl),
              TextButton.icon(
                onPressed: _testHealth,
                icon: const Icon(Icons.health_and_safety_outlined),
                label: const Text('Test API /health'),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
