import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:go_router/go_router.dart';
import 'package:provider/provider.dart';
import '../../../../core/constants/app_colors.dart';
import '../../../../core/constants/app_sizes.dart';
import '../../../../shared/widgets/app_button.dart';
import '../providers/auth_provider.dart';

class OnboardingScreen extends StatefulWidget {
  const OnboardingScreen({super.key});

  @override
  State<OnboardingScreen> createState() => _OnboardingScreenState();
}

class _OnboardingScreenState extends State<OnboardingScreen> {
  final PageController _pageCtrl = PageController();
  int _currentIndex = 0;

  static const _slides = [
    _OnboardingSlide(
      icon: Icons.card_giftcard_rounded,
      title: 'Made in Nepal Treasures',
      subtitle: 'Discover curated gift hampers, beauty care, handicrafts, and everyday essentials from local Nepali sellers.',
    ),
    _OnboardingSlide(
      icon: Icons.verified_user_rounded,
      title: 'Direct QR, Bank & COD',
      subtitle: 'Pay cleanly with verified eSewa, Khalti, or Bank QR accounts — or choose Cash on Delivery where available.',
    ),
    _OnboardingSlide(
      icon: Icons.local_shipping_rounded,
      title: 'Live Tracking Across Nepal',
      subtitle: 'Follow every order step from confirmation and dispatch right up to doorstep delivery.',
    ),
  ];

  @override
  void dispose() {
    _pageCtrl.dispose();
    super.dispose();
  }

  Future<void> _finish() async {
    HapticFeedback.lightImpact();
    await context.read<AuthProvider>().markOnboardingSeen();
    if (!mounted) return;
    context.go('/');
  }

  void _next() {
    HapticFeedback.selectionClick();
    if (_currentIndex < _slides.length - 1) {
      _pageCtrl.nextPage(
        duration: const Duration(milliseconds: 280),
        curve: Curves.easeOutCubic,
      );
    } else {
      _finish();
    }
  }

  @override
  Widget build(BuildContext context) {
    final primary = Theme.of(context).colorScheme.primary;
    final isLast = _currentIndex == _slides.length - 1;

    return Scaffold(
      body: SafeArea(
        child: Padding(
          padding: const EdgeInsets.all(AppSizes.lg),
          child: Column(
            children: [
              Row(
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  Text(
                    'TRUNK.',
                    style: TextStyle(
                      fontSize: AppSizes.fontXl,
                      fontWeight: FontWeight.w800,
                      color: primary,
                    ),
                  ),
                  TextButton(
                    onPressed: _finish,
                    child: const Text('Skip'),
                  ),
                ],
              ),
              Expanded(
                child: PageView.builder(
                  controller: _pageCtrl,
                  itemCount: _slides.length,
                  onPageChanged: (idx) {
                    HapticFeedback.selectionClick();
                    setState(() => _currentIndex = idx);
                  },
                  itemBuilder: (_, i) {
                    final slide = _slides[i];
                    return Padding(
                      padding: const EdgeInsets.symmetric(horizontal: AppSizes.md),
                      child: Column(
                        mainAxisAlignment: MainAxisAlignment.center,
                        children: [
                          Container(
                            width: 128,
                            height: 128,
                            decoration: BoxDecoration(
                              color: primary.withOpacity(0.10),
                              shape: BoxShape.circle,
                            ),
                            child: Icon(slide.icon, size: 64, color: primary),
                          ),
                          const SizedBox(height: AppSizes.xl),
                          Text(
                            slide.title,
                            textAlign: TextAlign.center,
                            style: const TextStyle(
                              fontSize: AppSizes.fontXxl,
                              fontWeight: FontWeight.w700,
                              color: AppColors.textPrimary,
                            ),
                          ),
                          const SizedBox(height: AppSizes.md),
                          Text(
                            slide.subtitle,
                            textAlign: TextAlign.center,
                            style: const TextStyle(
                              fontSize: AppSizes.fontMd,
                              color: AppColors.textSecondary,
                              height: 1.5,
                            ),
                          ),
                        ],
                      ),
                    );
                  },
                ),
              ),
              Row(
                mainAxisAlignment: MainAxisAlignment.center,
                children: List.generate(_slides.length, (i) {
                  final active = i == _currentIndex;
                  return AnimatedContainer(
                    duration: const Duration(milliseconds: 220),
                    margin: const EdgeInsets.symmetric(horizontal: 4),
                    height: 8,
                    width: active ? 24 : 8,
                    decoration: BoxDecoration(
                      color: active ? primary : AppColors.border,
                      borderRadius: BorderRadius.circular(99),
                    ),
                  );
                }),
              ),
              const SizedBox(height: AppSizes.xl),
              AppButton(
                label: isLast ? 'Start Shopping' : 'Next',
                onPressed: _next,
              ),
              const SizedBox(height: AppSizes.sm),
              const Text(
                'Made in Nepal 🇳🇵 • NextGen Innovations',
                style: TextStyle(fontSize: AppSizes.fontXs, color: AppColors.textMuted),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _OnboardingSlide {
  final IconData icon;
  final String title;
  final String subtitle;

  const _OnboardingSlide({
    required this.icon,
    required this.title,
    required this.subtitle,
  });
}
