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
      imageAsset: 'assets/images/grand_opening_banner.jpg',
      fallbackIcon: Icons.card_giftcard_rounded,
      title: 'Welcome to TRUNK.',
      subtitle: 'Eco-friendly goods, curated gift hampers, beauty care, and daily essentials delivered across Nepal.',
    ),
    _OnboardingSlide(
      imageAsset: 'assets/images/nepal_launch_poster.jpg',
      fallbackIcon: Icons.verified_user_rounded,
      title: 'Verified Sellers & Safe Pay',
      subtitle: 'Pay cleanly with eSewa, Khalti, Bank QR, or Cash on Delivery where available.',
    ),
    _OnboardingSlide(
      imageAsset: 'assets/images/deals_promo.jpg',
      fallbackIcon: Icons.local_shipping_rounded,
      title: 'Daily Deals & Live Tracking',
      subtitle: 'Enjoy seasonal discounts and track every order step from confirmation to your doorstep.',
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
      backgroundColor: Colors.white,
      body: SafeArea(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(AppSizes.lg, AppSizes.sm, AppSizes.lg, AppSizes.lg),
          child: Column(
            children: [
              Row(
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  Image.asset(
                    'assets/images/trunk_logo.png',
                    height: 28,
                    fit: BoxFit.contain,
                    errorBuilder: (_, __, ___) => Text(
                      'TRUNK.',
                      style: TextStyle(fontSize: AppSizes.fontXl, fontWeight: FontWeight.w800, color: primary),
                    ),
                  ),
                  TextButton(
                    onPressed: _finish,
                    child: const Text('Skip'),
                  ),
                ],
              ),
              const SizedBox(height: AppSizes.sm),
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
                    return Column(
                      mainAxisAlignment: MainAxisAlignment.center,
                      children: [
                        Expanded(
                          child: Container(
                            width: double.infinity,
                            margin: const EdgeInsets.symmetric(vertical: AppSizes.md),
                            decoration: BoxDecoration(
                              borderRadius: BorderRadius.circular(24),
                              border: Border.all(color: AppColors.border),
                              boxShadow: [
                                BoxShadow(
                                  color: Colors.black.withOpacity(0.06),
                                  blurRadius: 18,
                                  offset: const Offset(0, 8),
                                ),
                              ],
                            ),
                            clipBehavior: Clip.antiAlias,
                            child: Image.asset(
                              slide.imageAsset,
                              fit: BoxFit.cover,
                              alignment: Alignment.topCenter,
                              errorBuilder: (_, __, ___) => Container(
                                color: primary.withOpacity(0.08),
                                child: Icon(slide.fallbackIcon, size: 72, color: primary),
                              ),
                            ),
                          ),
                        ),
                        const SizedBox(height: AppSizes.sm),
                        Text(
                          slide.title,
                          textAlign: TextAlign.center,
                          style: const TextStyle(
                            fontSize: AppSizes.fontXxl,
                            fontWeight: FontWeight.w800,
                            color: AppColors.textPrimary,
                          ),
                        ),
                        const SizedBox(height: AppSizes.xs),
                        Text(
                          slide.subtitle,
                          textAlign: TextAlign.center,
                          style: const TextStyle(
                            fontSize: AppSizes.fontSm,
                            color: AppColors.textSecondary,
                            height: 1.45,
                          ),
                        ),
                        const SizedBox(height: AppSizes.md),
                      ],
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
                    width: active ? 26 : 8,
                    decoration: BoxDecoration(
                      color: active ? primary : AppColors.border,
                      borderRadius: BorderRadius.circular(99),
                    ),
                  );
                }),
              ),
              const SizedBox(height: AppSizes.lg),
              Row(
                children: [
                  if (_currentIndex > 0) ...[
                    Expanded(
                      child: AppButton(
                        label: 'Back',
                        variant: AppButtonVariant.outline,
                        onPressed: () {
                          HapticFeedback.selectionClick();
                          _pageCtrl.previousPage(
                            duration: const Duration(milliseconds: 260),
                            curve: Curves.easeOutCubic,
                          );
                        },
                      ),
                    ),
                    const SizedBox(width: AppSizes.md),
                  ],
                  Expanded(
                    flex: 2,
                    child: AppButton(
                      label: isLast ? 'Start Shopping' : 'Next',
                      onPressed: _next,
                    ),
                  ),
                ],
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
  final String imageAsset;
  final IconData fallbackIcon;
  final String title;
  final String subtitle;

  const _OnboardingSlide({
    required this.imageAsset,
    required this.fallbackIcon,
    required this.title,
    required this.subtitle,
  });
}
