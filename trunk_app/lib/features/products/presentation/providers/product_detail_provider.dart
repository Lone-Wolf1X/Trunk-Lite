import 'package:flutter/foundation.dart';
import '../../../../core/network/api_exception.dart';
import '../../data/product_repository.dart';
import '../../data/review_models.dart';

class ProductDetailProvider extends ChangeNotifier {
  final ProductRepository _repo;

  ProductDetail? _detail;
  bool _isLoading = false;
  bool _isSubmittingReview = false;
  String? _error;

  ProductDetail? get detail => _detail;
  bool get isLoading => _isLoading;
  bool get isSubmittingReview => _isSubmittingReview;
  String? get error => _error;

  ProductDetailProvider({ProductRepository? repository})
      : _repo = repository ?? ProductRepository();

  Future<void> loadDetail(String slug) async {
    _isLoading = true;
    _error = null;
    notifyListeners();

    try {
      _detail = await _repo.getProductDetail(slug);
      _isLoading = false;
      notifyListeners();
    } on ApiException catch (e) {
      _error = e.message;
      _isLoading = false;
      notifyListeners();
    } catch (_) {
      _error = 'Failed to load product details.';
      _isLoading = false;
      notifyListeners();
    }
  }

  Future<String?> submitReview({
    required int productId,
    required int rating,
    String? title,
    required String review,
  }) async {
    _isSubmittingReview = true;
    notifyListeners();
    try {
      await _repo.submitReview(
        productId,
        rating: rating,
        title: title,
        review: review,
      );
      _isSubmittingReview = false;
      notifyListeners();
      return null;
    } on ApiException catch (e) {
      _isSubmittingReview = false;
      notifyListeners();
      return e.message;
    } catch (_) {
      _isSubmittingReview = false;
      notifyListeners();
      return 'Could not submit review.';
    }
  }
}
