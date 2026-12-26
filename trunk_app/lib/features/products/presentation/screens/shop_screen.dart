import 'dart:async';
import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../../../core/constants/app_sizes.dart';
import '../../../../shared/widgets/empty_state.dart';
import '../../../../shared/widgets/error_state.dart';
import '../../../../shared/widgets/loading_indicator.dart';
import '../../../home/data/home_models.dart';
import '../../../home/presentation/providers/home_provider.dart';
import '../../../home/presentation/widgets/product_card.dart';
import '../providers/products_provider.dart';
import '../widgets/product_filter_sheet.dart';

class ShopScreen extends StatefulWidget {
  final String? initialCategory;
  final String? initialQuery;

  const ShopScreen({super.key, this.initialCategory, this.initialQuery});

  @override
  State<ShopScreen> createState() => _ShopScreenState();
}

class _ShopScreenState extends State<ShopScreen> {
  final _scrollCtrl = ScrollController();
  final _searchCtrl = TextEditingController();
  Timer? _debounce;

  @override
  void initState() {
    super.initState();
    if (widget.initialQuery != null && widget.initialQuery!.isNotEmpty) {
      _searchCtrl.text = widget.initialQuery!;
    }
    _scrollCtrl.addListener(_onScroll);
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      context.read<ProductsProvider>().loadProducts(
            filter: ProductsFilter(
              category: widget.initialCategory,
              q: widget.initialQuery,
            ),
          );
    });
  }

  void _onScroll() {
    if (!_scrollCtrl.hasClients) return;
    final pos = _scrollCtrl.position;
    if (pos.pixels >= pos.maxScrollExtent - 250) {
      context.read<ProductsProvider>().loadMore();
    }
  }

  void _onSearchChanged(String val) {
    _debounce?.cancel();
    _debounce = Timer(const Duration(milliseconds: 300), () {
      if (!mounted) return;
      final provider = context.read<ProductsProvider>();
      final trimmed = val.trim();
      provider.applyFilters(
        provider.state.filter.copyWith(
          q: trimmed,
          clearQ: trimmed.isEmpty,
        ),
      );
    });
  }

  void _openFilterSheet() {
    final provider = context.read<ProductsProvider>();
    showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      builder: (_) => ProductFilterSheet(
        initialFilter: provider.state.filter,
        onApply: (f) => provider.applyFilters(f),
      ),
    );
  }

  @override
  void dispose() {
    _debounce?.cancel();
    _scrollCtrl.dispose();
    _searchCtrl.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: TextField(
          controller: _searchCtrl,
          onChanged: _onSearchChanged,
          decoration: const InputDecoration(
            hintText: 'Search gifts, beauty...',
            border: InputBorder.none,
            enabledBorder: InputBorder.none,
            focusedBorder: InputBorder.none,
            filled: false,
            isDense: true,
          ),
        ),
        actions: [
          PopupMenuButton<String>(
            icon: const Icon(Icons.sort),
            onSelected: (sort) {
              final provider = context.read<ProductsProvider>();
              provider.applyFilters(provider.state.filter.copyWith(sort: sort));
            },
            itemBuilder: (_) => const [
              PopupMenuItem(value: 'newest', child: Text('Newest')),
              PopupMenuItem(value: 'price_asc', child: Text('Price: Low to High')),
              PopupMenuItem(value: 'price_desc', child: Text('Price: High to Low')),
              PopupMenuItem(value: 'name_asc', child: Text('Name: A to Z')),
              PopupMenuItem(value: 'popular', child: Text('Most Reviewed')),
            ],
          ),
          IconButton(
            icon: const Icon(Icons.tune),
            onPressed: _openFilterSheet,
          ),
        ],
      ),
      body: Consumer2<ProductsProvider, HomeProvider>(
        builder: (context, provider, homeProv, _) {
          final st = provider.state;
          final f = st.filter;

          Category? parentCat;
          if (f.category != null && f.category!.isNotEmpty) {
            for (final c in homeProv.state.categories) {
              if (c.slug == f.category && c.children.isNotEmpty) {
                parentCat = c;
                break;
              }
              if (c.children.any((sub) => sub.slug == f.category)) {
                parentCat = c;
                break;
              }
            }
          }

          return Column(
            children: [
              if (parentCat != null && parentCat.children.isNotEmpty)
                SizedBox(
                  height: 46,
                  child: ListView(
                    scrollDirection: Axis.horizontal,
                    padding: const EdgeInsets.symmetric(horizontal: AppSizes.lg, vertical: 4),
                    children: [
                      Padding(
                        padding: const EdgeInsets.only(right: AppSizes.xs),
                        child: ChoiceChip(
                          label: Text('All ${parentCat.name}'),
                          selected: f.category == parentCat.slug,
                          onSelected: (_) => provider.applyFilters(f.copyWith(category: parentCat!.slug)),
                        ),
                      ),
                      for (final sub in parentCat.children)
                        Padding(
                          padding: const EdgeInsets.only(right: AppSizes.xs),
                          child: ChoiceChip(
                            label: Text(sub.name),
                            selected: f.category == sub.slug,
                            onSelected: (_) => provider.applyFilters(f.copyWith(category: sub.slug)),
                          ),
                        ),
                    ],
                  ),
                ),
              if (f.hasActiveFilters)
                SizedBox(
                  height: 44,
                  child: ListView(
                    scrollDirection: Axis.horizontal,
                    padding: const EdgeInsets.symmetric(horizontal: AppSizes.lg),
                    children: [
                      if (f.category != null)
                        Padding(
                          padding: const EdgeInsets.only(right: AppSizes.sm),
                          child: InputChip(
                            label: Text('Category: ${f.category}'),
                            onDeleted: () => provider.applyFilters(f.copyWith(clearCategory: true)),
                          ),
                        ),
                      if (f.q != null)
                        Padding(
                          padding: const EdgeInsets.only(right: AppSizes.sm),
                          child: InputChip(
                            label: Text('Search: ${f.q}'),
                            onDeleted: () {
                              _searchCtrl.clear();
                              provider.applyFilters(f.copyWith(clearQ: true));
                            },
                          ),
                        ),
                      if (f.gender != null)
                        Padding(
                          padding: const EdgeInsets.only(right: AppSizes.sm),
                          child: InputChip(
                            label: Text(f.gender!),
                            onDeleted: () => provider.applyFilters(f.copyWith(clearGender: true)),
                          ),
                        ),
                      if (f.onSale)
                        Padding(
                          padding: const EdgeInsets.only(right: AppSizes.sm),
                          child: InputChip(
                            label: const Text('On Sale'),
                            onDeleted: () => provider.applyFilters(f.copyWith(onSale: false)),
                          ),
                        ),
                      ActionChip(
                        label: const Text('Clear all'),
                        onPressed: () {
                          _searchCtrl.clear();
                          provider.resetFilters();
                        },
                      ),
                    ],
                  ),
                ),
              Expanded(
                child: Builder(
                  builder: (_) {
                    if (st.isLoading && st.products.isEmpty) {
                      return const LoadingIndicator();
                    }
                    if (st.error != null && st.products.isEmpty) {
                      return ErrorState(message: st.error!, onRetry: provider.refresh);
                    }
                    if (st.products.isEmpty) {
                      return EmptyState(
                        title: 'No products found',
                        subtitle: 'Try clearing or adjusting your filters.',
                        actionLabel: 'Reset Filters',
                        onAction: () {
                          _searchCtrl.clear();
                          provider.resetFilters();
                        },
                      );
                    }

                    return RefreshIndicator(
                      onRefresh: provider.refresh,
                      child: CustomScrollView(
                        controller: _scrollCtrl,
                        slivers: [
                          SliverPadding(
                            padding: const EdgeInsets.all(AppSizes.lg),
                            sliver: SliverGrid(
                              gridDelegate: const SliverGridDelegateWithMaxCrossAxisExtent(
                                maxCrossAxisExtent: 220,
                                mainAxisExtent: 298,
                                crossAxisSpacing: 12,
                                mainAxisSpacing: 12,
                              ),
                              delegate: SliverChildBuilderDelegate(
                                (context, i) => ProductCard(product: st.products[i]),
                                childCount: st.products.length,
                              ),
                            ),
                          ),
                          if (st.isLoadingMore)
                            const SliverToBoxAdapter(
                              child: Padding(
                                padding: EdgeInsets.all(AppSizes.lg),
                                child: LoadingIndicator(),
                              ),
                            ),
                          const SliverToBoxAdapter(child: SizedBox(height: AppSizes.xl)),
                        ],
                      ),
                    );
                  },
                ),
              ),
            ],
          );
        },
      ),
    );
  }
}
