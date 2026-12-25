import 'dart:async';
import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import '../../../../core/constants/app_colors.dart';
import '../../../../core/constants/app_sizes.dart';
import '../../data/home_models.dart';

class CampaignBannerCarousel extends StatefulWidget {
  final List<Campaign> campaigns;

  const CampaignBannerCarousel({super.key, required this.campaigns});

  @override
  State<CampaignBannerCarousel> createState() => _CampaignBannerCarouselState();
}

class _CampaignBannerCarouselState extends State<CampaignBannerCarousel> {
  final PageController _controller = PageController();
  int _current = 0;
  Timer? _timer;

  @override
  void initState() {
    super.initState();
    _startAutoPlay();
  }

  void _startAutoPlay() {
    _timer?.cancel();
    if (widget.campaigns.length <= 1) return;
    _timer = Timer.periodic(const Duration(seconds: 5), (_) {
      if (!mounted || !_controller.hasClients) return;
      final next = (_current + 1) % widget.campaigns.length;
      _controller.animateToPage(
        next,
        duration: const Duration(milliseconds: 400),
        curve: Curves.easeInOut,
      );
    });
  }

  @override
  void didUpdateWidget(covariant CampaignBannerCarousel oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.campaigns.length != widget.campaigns.length) {
      _startAutoPlay();
    }
  }

  @override
  void dispose() {
    _timer?.cancel();
    _controller.dispose();
    super.dispose();
  }

  Color _parseHex(String hex) {
    final cleaned = hex.replaceFirst('#', '');
    if (cleaned.length == 6) {
      return Color(int.parse('FF$cleaned', radix: 16));
    }
    return AppColors.primary;
  }

  @override
  Widget build(BuildContext context) {
    if (widget.campaigns.isEmpty) {
      return const SizedBox.shrink();
    }

    return RepaintBoundary(
      child: Column(
        children: [
          SizedBox(
            height: 178,
            child: PageView.builder(
              controller: _controller,
              itemCount: widget.campaigns.length,
              onPageChanged: (i) => setState(() => _current = i),
              itemBuilder: (context, i) {
                final c = widget.campaigns[i];
                final accent = _parseHex(c.themeColor);
                return GestureDetector(
                  onTap: () => context.push('/campaign/${c.slug}'),
                  child: Container(
                    margin: const EdgeInsets.symmetric(
                      horizontal: AppSizes.lg,
                      vertical: AppSizes.xs,
                    ),
                    decoration: BoxDecoration(
                      borderRadius: BorderRadius.circular(20),
                      color: accent,
                    ),
                    clipBehavior: Clip.antiAlias,
                    child: Stack(
                      fit: StackFit.expand,
                      children: [
                        if (c.bannerUrl != null)
                          CachedNetworkImage(
                            imageUrl: c.bannerUrl!,
                            memCacheWidth: 960,
                            fit: BoxFit.cover,
                            errorWidget: (_, __, ___) => Image.asset(
                              'assets/images/grand_opening_banner.jpg',
                              fit: BoxFit.cover,
                            ),
                          )
                        else
                          Image.asset(
                            'assets/images/grand_opening_banner.jpg',
                            fit: BoxFit.cover,
                          ),
                      Container(
                        decoration: BoxDecoration(
                          gradient: LinearGradient(
                            begin: Alignment.topCenter,
                            end: Alignment.bottomCenter,
                            colors: [
                              Colors.black.withOpacity(0.15),
                              Colors.black.withOpacity(0.75),
                            ],
                          ),
                        ),
                      ),
                      Padding(
                        padding: const EdgeInsets.all(AppSizes.lg),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          mainAxisAlignment: MainAxisAlignment.end,
                          children: [
                            if (c.endsInText.isNotEmpty)
                              Container(
                                padding: const EdgeInsets.symmetric(
                                  horizontal: 8,
                                  vertical: 3,
                                ),
                                decoration: BoxDecoration(
                                  color: accent,
                                  borderRadius: BorderRadius.circular(AppSizes.radiusSm),
                                ),
                                child: Text(
                                  c.endsInText,
                                  style: const TextStyle(
                                    color: Colors.white,
                                    fontSize: 11,
                                    fontWeight: FontWeight.w600,
                                  ),
                                ),
                              ),
                            const SizedBox(height: AppSizes.xs),
                            Text(
                              c.name,
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: const TextStyle(
                                color: Colors.white,
                                fontSize: AppSizes.fontXl,
                                fontWeight: FontWeight.w700,
                              ),
                            ),
                            if (c.description != null && c.description!.isNotEmpty)
                              Text(
                                c.description!,
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                style: TextStyle(
                                  color: Colors.white.withOpacity(0.85),
                                  fontSize: AppSizes.fontXs,
                                ),
                              ),
                            const SizedBox(height: AppSizes.xs),
                            const Text(
                              'Shop Deals →',
                              style: TextStyle(
                                color: Colors.white,
                                fontWeight: FontWeight.w600,
                                fontSize: AppSizes.fontSm,
                              ),
                            ),
                          ],
                        ),
                      ),
                    ],
                  ),
                ),
              );
            },
          ),
        ),
        if (widget.campaigns.length > 1)
          Row(
            mainAxisAlignment: MainAxisAlignment.center,
            children: List.generate(widget.campaigns.length, (i) {
              final active = i == _current;
              return Container(
                width: active ? 18 : 6,
                height: 6,
                margin: const EdgeInsets.symmetric(horizontal: 3),
                decoration: BoxDecoration(
                  color: active ? AppColors.primary : AppColors.border,
                  borderRadius: BorderRadius.circular(AppSizes.radiusFull),
                ),
              );
            }),
          ),
        ],
      ),
    );
  }
}
