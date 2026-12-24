import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../../../core/constants/app_sizes.dart';
import '../../../../core/utils/helpers.dart';
import '../../../../shared/widgets/empty_state.dart';
import '../../../../shared/widgets/loading_indicator.dart';
import '../providers/seller_provider.dart';
import '../widgets/review_card.dart';

class SellerReviewsScreen extends StatefulWidget {
  const SellerReviewsScreen({super.key});

  @override
  State<SellerReviewsScreen> createState() => _SellerReviewsScreenState();
}

class _SellerReviewsScreenState extends State<SellerReviewsScreen> {
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) context.read<SellerProvider>().loadReviews();
    });
  }

  void _flag(int id) {
    final ctrl = TextEditingController();
    showDialog<void>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Flag Review'),
        content: TextField(controller: ctrl, decoration: const InputDecoration(labelText: 'Reason')),
        actions: [
          TextButton(onPressed: () => Navigator.of(ctx).pop(), child: const Text('Cancel')),
          ElevatedButton(
            onPressed: () async {
              Navigator.of(ctx).pop();
              final err = await context.read<SellerProvider>().flagReview(id, ctrl.text.trim());
              if (!mounted) return;
              AppHelpers.showSnackBar(context, err ?? 'Review flagged.', isError: err != null);
            },
            child: const Text('Flag'),
          ),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Reviews')),
      body: Consumer<SellerProvider>(
        builder: (context, provider, _) {
          if (provider.isLoading && provider.reviews.isEmpty) return const LoadingIndicator();
          if (provider.reviews.isEmpty) return const EmptyState(title: 'No reviews yet');

          return ListView.separated(
            padding: const EdgeInsets.all(AppSizes.lg),
            itemCount: provider.reviews.length,
            separatorBuilder: (_, __) => const SizedBox(height: AppSizes.xs),
            itemBuilder: (_, i) {
              final r = provider.reviews[i];
              return SellerReviewCard(review: r, onFlag: () => _flag(r.reviewId));
            },
          );
        },
      ),
    );
  }
}
