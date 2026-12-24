import 'package:flutter/foundation.dart';
import '../../../../core/network/api_exception.dart';
import '../../data/product_models.dart';
import '../../data/product_repository.dart';

class ProductsFilter {
  final String? category;
  final String? q;
  final String? gender;
  final double? minPrice;
  final double? maxPrice;
  final bool onSale;
  final String sort;

  const ProductsFilter({
    this.category,
    this.q,
    this.gender,
    this.minPrice,
    this.maxPrice,
    this.onSale = false,
    this.sort = 'newest',
  });

  bool get hasActiveFilters =>
      (category != null && category!.isNotEmpty) ||
      (q != null && q!.isNotEmpty) ||
      (gender != null && gender!.isNotEmpty) ||
      minPrice != null ||
      maxPrice != null ||
      onSale;

  ProductsFilter copyWith({
    String? category,
    bool clearCategory = false,
    String? q,
    bool clearQ = false,
    String? gender,
    bool clearGender = false,
    double? minPrice,
    double? maxPrice,
    bool clearPrice = false,
    bool? onSale,
    String? sort,
  }) {
    return ProductsFilter(
      category: clearCategory ? null : (category ?? this.category),
      q: clearQ ? null : (q ?? this.q),
      gender: clearGender ? null : (gender ?? this.gender),
      minPrice: clearPrice ? null : (minPrice ?? this.minPrice),
      maxPrice: clearPrice ? null : (maxPrice ?? this.maxPrice),
      onSale: onSale ?? this.onSale,
      sort: sort ?? this.sort,
    );
  }
}

class ProductsState {
  final List<Product> products;
  final int total;
  final int pages;
  final int page;
  final int perPage;
  final bool isLoading;
  final bool isLoadingMore;
  final String? error;
  final ProductsFilter filter;

  const ProductsState({
    this.products = const [],
    this.total = 0,
    this.pages = 1,
    this.page = 1,
    this.perPage = 24,
    this.isLoading = false,
    this.isLoadingMore = false,
    this.error,
    this.filter = const ProductsFilter(),
  });

  bool get hasMore => page < pages;

  ProductsState copyWith({
    List<Product>? products,
    int? total,
    int? pages,
    int? page,
    int? perPage,
    bool? isLoading,
    bool? isLoadingMore,
    String? error,
    bool clearError = false,
    ProductsFilter? filter,
  }) {
    return ProductsState(
      products: products ?? this.products,
      total: total ?? this.total,
      pages: pages ?? this.pages,
      page: page ?? this.page,
      perPage: perPage ?? this.perPage,
      isLoading: isLoading ?? this.isLoading,
      isLoadingMore: isLoadingMore ?? this.isLoadingMore,
      error: clearError ? null : (error ?? this.error),
      filter: filter ?? this.filter,
    );
  }
}

class ProductsProvider extends ChangeNotifier {
  final ProductRepository _repo;
  ProductsState _state = const ProductsState();

  ProductsState get state => _state;

  ProductsProvider({ProductRepository? repository})
      : _repo = repository ?? ProductRepository();

  Future<void> loadProducts({ProductsFilter? filter}) async {
    final activeFilter = filter ?? _state.filter;
    _state = _state.copyWith(
      isLoading: true,
      clearError: true,
      filter: activeFilter,
      page: 1,
    );
    notifyListeners();

    try {
      final res = await _repo.getProducts(
        category: activeFilter.category,
        q: activeFilter.q,
        gender: activeFilter.gender,
        minPrice: activeFilter.minPrice,
        maxPrice: activeFilter.maxPrice,
        onSale: activeFilter.onSale,
        sort: activeFilter.sort,
        page: 1,
        perPage: _state.perPage,
      );
      _state = _state.copyWith(
        products: res.products,
        total: res.total,
        pages: res.pages,
        page: res.page,
        isLoading: false,
      );
      notifyListeners();
    } on ApiException catch (e) {
      _state = _state.copyWith(isLoading: false, error: e.message);
      notifyListeners();
    } catch (_) {
      _state = _state.copyWith(isLoading: false, error: 'Failed to load products.');
      notifyListeners();
    }
  }

  Future<void> loadMore() async {
    if (_state.isLoading || _state.isLoadingMore || !_state.hasMore) return;
    final nextPage = _state.page + 1;
    _state = _state.copyWith(isLoadingMore: true);
    notifyListeners();

    try {
      final f = _state.filter;
      final res = await _repo.getProducts(
        category: f.category,
        q: f.q,
        gender: f.gender,
        minPrice: f.minPrice,
        maxPrice: f.maxPrice,
        onSale: f.onSale,
        sort: f.sort,
        page: nextPage,
        perPage: _state.perPage,
      );
      _state = _state.copyWith(
        products: [..._state.products, ...res.products],
        total: res.total,
        pages: res.pages,
        page: res.page,
        isLoadingMore: false,
      );
      notifyListeners();
    } catch (_) {
      _state = _state.copyWith(isLoadingMore: false);
      notifyListeners();
    }
  }

  Future<void> applyFilters(ProductsFilter filter) => loadProducts(filter: filter);
  Future<void> resetFilters() => loadProducts(filter: const ProductsFilter());
  Future<void> refresh() => loadProducts(filter: _state.filter);
}
