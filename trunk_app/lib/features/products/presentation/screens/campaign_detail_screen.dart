import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../../../core/constants/app_colors.dart';
import '../../../../core/constants/app_sizes.dart';
import '../../../../shared/widgets/empty_state.dart';
import '../../../../shared/widgets/error_state.dart';
import '../../../../shared/widgets/loading_indicator.dart';
import '../../../home/presentation/widgets/product_card.dart';
import '../providers/campaign_provider.dart';

class CampaignDetailScreen extends StatefulWidget {
  final String slug;

  const CampaignDetailScreen({super.key, required this.slug});

  @override
  State<CampaignDetailScreen> createState() => _CampaignDetailScreenState();
}

class _CampaignDetailScreenState extends State<CampaignDetailScreen> {
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) {
        context.read<CampaignProvider>().loadCampaign(widget.slug);
      }
    });
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Campaign Deals')),
      body: Consumer<CampaignProvider>(
        builder: (context, provider, _) {
          if (provider.isLoading) {
            return const LoadingIndicator();
          }
          if (provider.error != null || provider.campaignDetail == null) {
            return ErrorState(
              message: provider.error ?? 'Campaign not found.',
              onRetry: () => provider.loadCampaign(widget.slug),
            );
          }

          final detail = provider.campaignDetail!;
          final c = detail.campaign;

          return CustomScrollView(
            slivers: [
              SliverToBoxAdapter(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    if (c.bannerUrl != null)
                      CachedNetworkImage(
                        imageUrl: c.bannerUrl!,
                        height: 190,
                        width: double.infinity,
                        fit: BoxFit.cover,
                        errorWidget: (_, __, ___) => Container(height: 120, color: AppColors.primary),
                      ),
                    Padding(
                      padding: const EdgeInsets.all(AppSizes.lg),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          if (c.endsInText.isNotEmpty)
                            Container(
                              padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                              decoration: BoxDecoration(
                                color: AppColors.dangerLight,
                                borderRadius: BorderRadius.circular(AppSizes.radiusSm),
                              ),
                              child: Text(
                                '⏰ ${c.endsInText}',
                                style: const TextStyle(color: AppColors.danger, fontWeight: FontWeight.w600),
                              ),
                            ),
                          const SizedBox(height: AppSizes.sm),
                          Text(
                            c.name,
                            style: const TextStyle(fontSize: AppSizes.fontXl, fontWeight: FontWeight.w700),
                          ),
                          if (c.description != null && c.description!.isNotEmpty) ...[
                            const SizedBox(height: AppSizes.xs),
                            Text(c.description!, style: const TextStyle(color: AppColors.textSecondary)),
                          ],
                          const SizedBox(height: AppSizes.lg),
                          Text(
                            'Deals (${detail.products.length})',
                            style: const TextStyle(fontSize: AppSizes.fontLg, fontWeight: FontWeight.w700),
                          ),
                        ],
                      ),
                    ),
                  ],
                ),
              ),
              if (detail.products.isEmpty)
                const SliverToBoxAdapter(
                  child: EmptyState(
                    title: 'No deals in this campaign',
                    subtitle: 'Check back soon for new offers.',
                  ),
                )
              else
                SliverPadding(
                  padding: const EdgeInsets.symmetric(horizontal: AppSizes.lg),
                  sliver: SliverGrid(
                    gridDelegate: const SliverGridDelegateWithMaxCrossAxisExtent(
                      maxCrossAxisExtent: 220,
                      childAspectRatio: 0.65,
                      crossAxisSpacing: 12,
                      mainAxisSpacing: 12,
                    ),
                    delegate: SliverChildBuilderDelegate(
                      (context, i) => ProductCard(product: detail.products[i]),
                      childCount: detail.products.length,
                    ),
                  ),
                ),
              const SliverToBoxAdapter(child: SizedBox(height: AppSizes.xl)),
            ],
          );
        },
      ),
    );
  }
}
