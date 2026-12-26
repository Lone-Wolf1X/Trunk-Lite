import 'dart:async';
import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import '../../../../core/constants/app_colors.dart';
import '../../../../core/constants/app_sizes.dart';
import '../../../../core/utils/formatters.dart';
import '../../../../core/utils/helpers.dart';
import '../../../../shared/widgets/loading_indicator.dart';
import '../../data/product_models.dart';
import '../../data/product_repository.dart';

class SearchScreen extends StatefulWidget {
  const SearchScreen({super.key});

  @override
  State<SearchScreen> createState() => _SearchScreenState();
}

class _SearchScreenState extends State<SearchScreen> {
  final TextEditingController _ctrl = TextEditingController();
  final ProductRepository _repo = ProductRepository();
  Timer? _debounce;

  bool _loading = false;
  String _query = '';
  List<Product> _results = const [];

  static const _quickTags = [
    'Gift Hamper',
    'Perfume',
    'Watch',
    'Skincare',
    'Chocolate',
    'Saree',
    'Earbuds',
  ];

  @override
  void dispose() {
    _debounce?.cancel();
    _ctrl.dispose();
    super.dispose();
  }

  void _onChanged(String val) {
    final trimmed = val.trim();
    setState(() => _query = trimmed);
    _debounce?.cancel();
    if (trimmed.isEmpty) {
      setState(() {
        _results = const [];
        _loading = false;
      });
      return;
    }
    setState(() => _loading = true);
    _debounce = Timer(const Duration(milliseconds: 280), () => _search(trimmed));
  }

  Future<void> _search(String q) async {
    try {
      final res = await _repo.getProducts(q: q, perPage: 12);
      if (!mounted || _query != q) return;
      setState(() {
        _results = res.products;
        _loading = false;
      });
    } catch (_) {
      if (!mounted) return;
      setState(() => _loading = false);
    }
  }

  void _openShopResults() {
    if (_query.isEmpty) return;
    context.push('/shop?q=${Uri.encodeComponent(_query)}');
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        titleSpacing: 0,
        title: TextField(
          controller: _ctrl,
          autofocus: true,
          textInputAction: TextInputAction.search,
          onChanged: _onChanged,
          onSubmitted: (_) => _openShopResults(),
          decoration: InputDecoration(
            hintText: 'Search products, gifts, beauty...',
            border: InputBorder.none,
            enabledBorder: InputBorder.none,
            focusedBorder: InputBorder.none,
            filled: false,
            contentPadding: const EdgeInsets.symmetric(vertical: 12),
            suffixIcon: _query.isNotEmpty
                ? IconButton(
                    icon: const Icon(Icons.close, size: 18),
                    onPressed: () {
                      _ctrl.clear();
                      _onChanged('');
                    },
                  )
                : null,
          ),
        ),
      ),
      body: _query.isEmpty
          ? ListView(
              padding: const EdgeInsets.all(AppSizes.lg),
              children: [
                const Text(
                  'Popular Searches',
                  style: TextStyle(fontSize: 13.5, fontWeight: FontWeight.w700, color: AppColors.textSecondary),
                ),
                const SizedBox(height: 10),
                Wrap(
                  spacing: 8,
                  runSpacing: 8,
                  children: _quickTags.map((tag) {
                    return ActionChip(
                      label: Text(tag, style: const TextStyle(fontSize: 12.5)),
                      avatar: const Icon(Icons.trending_up, size: 15, color: AppColors.primary),
                      onPressed: () {
                        _ctrl.text = tag;
                        _ctrl.selection = TextSelection.fromPosition(TextPosition(offset: tag.length));
                        _onChanged(tag);
                      },
                    );
                  }).toList(),
                ),
              ],
            )
          : _loading
              ? const LoadingIndicator()
              : _results.isEmpty
                  ? Center(
                      child: Padding(
                        padding: const EdgeInsets.all(24),
                        child: Column(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            const Icon(Icons.search_off_rounded, size: 44, color: AppColors.textMuted),
                            const SizedBox(height: 10),
                            Text('No products matched "$_query"', style: const TextStyle(fontWeight: FontWeight.w600)),
                          ],
                        ),
                      ),
                    )
                  : ListView.separated(
                      padding: const EdgeInsets.symmetric(vertical: 8),
                      itemCount: _results.length + 1,
                      separatorBuilder: (_, __) => const Divider(height: 1, indent: 76),
                      itemBuilder: (context, i) {
                        if (i == _results.length) {
                          return ListTile(
                            leading: const CircleAvatar(
                              backgroundColor: AppColors.mintSoft,
                              child: Icon(Icons.grid_view_rounded, color: AppColors.primary, size: 18),
                            ),
                            title: Text(
                              'See all results for "$_query"',
                              style: const TextStyle(fontWeight: FontWeight.w700, color: AppColors.primary, fontSize: 13.5),
                            ),
                            trailing: const Icon(Icons.arrow_forward_ios, size: 14, color: AppColors.primary),
                            onTap: _openShopResults,
                          );
                        }

                        final p = _results[i];
                        final img = p.thumbUrl ?? p.imageUrl;
                        return ListTile(
                          leading: ClipRRect(
                            borderRadius: BorderRadius.circular(10),
                            child: SizedBox(
                              width: 48,
                              height: 48,
                              child: img != null
                                  ? CachedNetworkImage(
                                      imageUrl: img,
                                      fit: BoxFit.cover,
                                      errorWidget: (_, __, ___) => AppHelpers.networkImagePlaceholder(size: 24),
                                    )
                                  : AppHelpers.networkImagePlaceholder(size: 24),
                            ),
                          ),
                          title: Text(
                            p.name,
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 13.5),
                          ),
                          subtitle: Row(
                            children: [
                              Text(
                                Formatters.formatPrice(p.effectivePrice),
                                style: const TextStyle(
                                  fontWeight: FontWeight.w700,
                                  color: AppColors.primary,
                                  fontSize: 12.5,
                                ),
                              ),
                              if (p.categoryName != null) ...[
                                const Text(' · ', style: TextStyle(color: AppColors.textMuted)),
                                Expanded(
                                  child: Text(
                                    p.categoryName!,
                                    maxLines: 1,
                                    overflow: TextOverflow.ellipsis,
                                    style: const TextStyle(fontSize: 11.5, color: AppColors.textMuted),
                                  ),
                                ),
                              ],
                            ],
                          ),
                          trailing: const Icon(Icons.north_west_rounded, size: 16, color: AppColors.textMuted),
                          onTap: () => context.push('/product/${p.slug}'),
                        );
                      },
                    ),
    );
  }
}
