import 'dart:io';
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:image_picker/image_picker.dart';
import '../../../../core/constants/api_endpoints.dart';
import '../../../../core/constants/app_colors.dart';
import '../../../../core/constants/app_sizes.dart';
import '../../../../core/network/api_client.dart';
import '../../../../core/utils/helpers.dart';
import '../../../../core/utils/validators.dart';
import '../../../../shared/widgets/app_button.dart';
import '../../../../shared/widgets/app_text_field.dart';
import '../../../../shared/widgets/star_rating.dart';

class WriteReviewScreen extends StatefulWidget {
  final int productId;
  final String? productName;
  final int? orderId;

  const WriteReviewScreen({
    super.key,
    required this.productId,
    this.productName,
    this.orderId,
  });

  @override
  State<WriteReviewScreen> createState() => _WriteReviewScreenState();
}

class _WriteReviewScreenState extends State<WriteReviewScreen> {
  final _formKey = GlobalKey<FormState>();
  final _titleCtrl = TextEditingController();
  final _reviewCtrl = TextEditingController();
  final ImagePicker _picker = ImagePicker();

  int _rating = 5;
  bool _submitting = false;
  final List<XFile> _photos = [];

  @override
  void dispose() {
    _titleCtrl.dispose();
    _reviewCtrl.dispose();
    super.dispose();
  }

  Future<void> _pickPhotos() async {
    try {
      final picked = await _picker.pickMultiImage(imageQuality: 85);
      if (picked.isEmpty || !mounted) return;
      setState(() {
        for (final f in picked) {
          if (_photos.length < 4) _photos.add(f);
        }
      });
    } catch (_) {
      if (mounted) {
        AppHelpers.showSnackBar(context, 'Could not pick photos.', isError: true);
      }
    }
  }

  Future<void> _submit() async {
    if (!_formKey.currentState!.validate() || _submitting) return;
    setState(() => _submitting = true);

    try {
      final formMap = <String, dynamic>{
        'rating': _rating,
        'title': _titleCtrl.text.trim(),
        'review': _reviewCtrl.text.trim(),
        if (widget.orderId != null && widget.orderId! > 0) 'order_id': widget.orderId,
      };
      if (_photos.isNotEmpty) {
        formMap['images[]'] = [
          for (final p in _photos) await MultipartFile.fromFile(p.path),
        ];
      }

      final res = await ApiClient.instance.post(
        ApiEndpoints.productSubmitReview(widget.productId),
        data: FormData.fromMap(formMap),
      );
      final msg = (res.data is Map && res.data['message'] != null)
          ? res.data['message'].toString()
          : 'Review submitted!';
      if (!mounted) return;
      AppHelpers.showSnackBar(context, msg);
      if (context.canPop()) {
        context.pop(true);
      } else {
        context.go('/orders');
      }
    } catch (e) {
      if (!mounted) return;
      setState(() => _submitting = false);
      AppHelpers.showSnackBar(context, e.toString(), isError: true);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Review Product')),
      body: SingleChildScrollView(
        padding: const EdgeInsets.all(AppSizes.lg),
        child: Form(
          key: _formKey,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Card(
                child: Padding(
                  padding: const EdgeInsets.all(AppSizes.md),
                  child: Row(
                    children: [
                      Container(
                        width: 44,
                        height: 44,
                        decoration: BoxDecoration(
                          color: AppColors.primary.withOpacity(0.1),
                          borderRadius: BorderRadius.circular(10),
                        ),
                        child: const Icon(Icons.rate_review_outlined, color: AppColors.primary),
                      ),
                      const SizedBox(width: 12),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              widget.productName?.isNotEmpty == true
                                  ? widget.productName!
                                  : 'Product #${widget.productId}',
                              maxLines: 2,
                              overflow: TextOverflow.ellipsis,
                              style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 15),
                            ),
                            const SizedBox(height: 2),
                            const Text(
                              'Verified Delivered Purchase',
                              style: TextStyle(
                                color: AppColors.success,
                                fontSize: 12,
                                fontWeight: FontWeight.w600,
                              ),
                            ),
                          ],
                        ),
                      ),
                    ],
                  ),
                ),
              ),
              const SizedBox(height: AppSizes.lg),
              Card(
                child: Padding(
                  padding: const EdgeInsets.all(AppSizes.md),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      const Text('Your Rating', style: TextStyle(fontWeight: FontWeight.w700)),
                      const SizedBox(height: 8),
                      StarRating(
                        rating: _rating.toDouble(),
                        size: 34,
                        onChanged: (r) => setState(() => _rating = r),
                      ),
                      const SizedBox(height: AppSizes.lg),
                      AppTextField(
                        controller: _titleCtrl,
                        label: 'Review Title (optional)',
                        hint: 'e.g., Great quality & fast delivery!',
                      ),
                      const SizedBox(height: AppSizes.md),
                      TextFormField(
                        controller: _reviewCtrl,
                        maxLines: 4,
                        decoration: const InputDecoration(
                          labelText: 'Your Review *',
                          hintText: 'Share your experience (at least 10 characters)',
                          alignLabelWithHint: true,
                        ),
                        validator: (v) {
                          final req = Validators.required(v, 'Review');
                          if (req != null) return req;
                          if (v!.trim().length < 10) {
                            return 'Review must be at least 10 characters';
                          }
                          return null;
                        },
                      ),
                      const SizedBox(height: AppSizes.md),
                      const Text('Add Photos (optional, up to 4)', style: TextStyle(fontWeight: FontWeight.w600, fontSize: 13)),
                      const SizedBox(height: 8),
                      Wrap(
                        spacing: 8,
                        runSpacing: 8,
                        children: [
                          ..._photos.asMap().entries.map((entry) {
                            return Stack(
                              children: [
                                ClipRRect(
                                  borderRadius: BorderRadius.circular(10),
                                  child: Image.file(
                                    File(entry.value.path),
                                    width: 72,
                                    height: 72,
                                    fit: BoxFit.cover,
                                  ),
                                ),
                                Positioned(
                                  top: 2,
                                  right: 2,
                                  child: GestureDetector(
                                    onTap: () => setState(() => _photos.removeAt(entry.key)),
                                    child: Container(
                                      padding: const EdgeInsets.all(2),
                                      decoration: const BoxDecoration(color: Colors.black54, shape: BoxShape.circle),
                                      child: const Icon(Icons.close, size: 14, color: Colors.white),
                                    ),
                                  ),
                                ),
                              ],
                            );
                          }),
                          if (_photos.length < 4)
                            InkWell(
                              onTap: _pickPhotos,
                              borderRadius: BorderRadius.circular(10),
                              child: Container(
                                width: 72,
                                height: 72,
                                decoration: BoxDecoration(
                                  borderRadius: BorderRadius.circular(10),
                                  border: Border.all(color: AppColors.border),
                                  color: AppColors.background,
                                ),
                                child: const Column(
                                  mainAxisAlignment: MainAxisAlignment.center,
                                  children: [
                                    Icon(Icons.add_a_photo_outlined, size: 22, color: AppColors.textSecondary),
                                    SizedBox(height: 2),
                                    Text('Photo', style: TextStyle(fontSize: 11, color: AppColors.textSecondary)),
                                  ],
                                ),
                              ),
                            ),
                        ],
                      ),
                    ],
                  ),
                ),
              ),
              const SizedBox(height: AppSizes.xl),
              AppButton(
                label: 'Submit Review',
                isLoading: _submitting,
                onPressed: _submit,
              ),
            ],
          ),
        ),
      ),
    );
  }
}
