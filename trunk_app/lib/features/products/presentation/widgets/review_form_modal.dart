import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../../../core/constants/app_sizes.dart';
import '../../../../core/utils/helpers.dart';
import '../../../../core/utils/validators.dart';
import '../../../../shared/widgets/app_button.dart';
import '../../../../shared/widgets/app_text_field.dart';
import '../../../../shared/widgets/star_rating.dart';
import '../providers/product_detail_provider.dart';

class ReviewFormModal extends StatefulWidget {
  final int productId;

  const ReviewFormModal({super.key, required this.productId});

  @override
  State<ReviewFormModal> createState() => _ReviewFormModalState();
}

class _ReviewFormModalState extends State<ReviewFormModal> {
  final _formKey = GlobalKey<FormState>();
  final _titleCtrl = TextEditingController();
  final _reviewCtrl = TextEditingController();
  int _rating = 5;

  @override
  void dispose() {
    _titleCtrl.dispose();
    _reviewCtrl.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (!_formKey.currentState!.validate()) return;
    final provider = context.read<ProductDetailProvider>();
    final err = await provider.submitReview(
      productId: widget.productId,
      rating: _rating,
      title: _titleCtrl.text.trim(),
      review: _reviewCtrl.text.trim(),
    );
    if (!mounted) return;
    if (err != null) {
      AppHelpers.showSnackBar(context, err, isError: true);
    } else {
      Navigator.of(context).pop();
      AppHelpers.showSnackBar(context, 'Review submitted for approval.');
    }
  }

  @override
  Widget build(BuildContext context) {
    final isSubmitting = context.watch<ProductDetailProvider>().isSubmittingReview;

    return Padding(
      padding: EdgeInsets.only(
        left: AppSizes.lg,
        right: AppSizes.lg,
        top: AppSizes.lg,
        bottom: MediaQuery.of(context).viewInsets.bottom + AppSizes.lg,
      ),
      child: Form(
        key: _formKey,
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            const Text(
              'Write a Review',
              style: TextStyle(fontSize: AppSizes.fontLg, fontWeight: FontWeight.w700),
            ),
            const SizedBox(height: AppSizes.md),
            Row(
              children: [
                const Text('Rating: ', style: TextStyle(fontWeight: FontWeight.w600)),
                StarRating(
                  rating: _rating.toDouble(),
                  size: 28,
                  onChanged: (r) => setState(() => _rating = r),
                ),
              ],
            ),
            const SizedBox(height: AppSizes.md),
            AppTextField(
              controller: _titleCtrl,
              label: 'Title (optional)',
              hint: 'Short summary',
            ),
            const SizedBox(height: AppSizes.md),
            AppTextField(
              controller: _reviewCtrl,
              label: 'Your Review',
              hint: 'Share your experience (at least 10 characters)',
              validator: (v) {
                final req = Validators.required(v, 'Review');
                if (req != null) return req;
                if (v!.trim().length < 10) {
                  return 'Review must be at least 10 characters';
                }
                return null;
              },
            ),
            const SizedBox(height: AppSizes.lg),
            AppButton(
              label: 'Submit Review',
              isLoading: isSubmitting,
              onPressed: _submit,
            ),
          ],
        ),
      ),
    );
  }
}
