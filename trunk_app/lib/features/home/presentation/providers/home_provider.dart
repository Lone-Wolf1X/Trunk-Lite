import 'package:flutter/foundation.dart' hide Category;
import '../../../../core/network/api_exception.dart';
import '../../../products/data/product_models.dart';
import '../../data/home_models.dart';
import '../../data/home_repository.dart';

class HomeState {
  final List<Campaign> campaigns;
  final List<Category> categories;
  final List<Product> featuredProducts;
  final bool isLoading;
  final String? error;

  const HomeState({
    this.campaigns = const [],
    this.categories = const [],
    this.featuredProducts = const [],
    this.isLoading = false,
    this.error,
  });

  bool get hasData =>
      campaigns.isNotEmpty || categories.isNotEmpty || featuredProducts.isNotEmpty;

  HomeState copyWith({
    List<Campaign>? campaigns,
    List<Category>? categories,
    List<Product>? featuredProducts,
    bool? isLoading,
    String? error,
    bool clearError = false,
  }) {
    return HomeState(
      campaigns: campaigns ?? this.campaigns,
      categories: categories ?? this.categories,
      featuredProducts: featuredProducts ?? this.featuredProducts,
      isLoading: isLoading ?? this.isLoading,
      error: clearError ? null : (error ?? this.error),
    );
  }
}

class HomeProvider extends ChangeNotifier {
  final HomeRepository _repo;
  HomeState _state = const HomeState();

  HomeState get state => _state;

  HomeProvider({HomeRepository? repository}) : _repo = repository ?? HomeRepository();

  Future<void> loadHome() async {
    _state = _state.copyWith(isLoading: true, clearError: true);
    notifyListeners();

    try {
      final results = await Future.wait([
        _repo.getCampaigns(),
        _repo.getCategories(withChildren: true),
        _repo.getFeaturedProducts(limit: 8),
      ]);

      _state = HomeState(
        campaigns: results[0] as List<Campaign>,
        categories: results[1] as List<Category>,
        featuredProducts: results[2] as List<Product>,
        isLoading: false,
      );
      notifyListeners();
    } on ApiException catch (e) {
      _state = _state.copyWith(isLoading: false, error: e.message);
      notifyListeners();
    } catch (_) {
      _state = _state.copyWith(
        isLoading: false,
        error: 'Failed to load store data. Please try again.',
      );
      notifyListeners();
    }
  }

  Future<void> refresh() => loadHome();
}
