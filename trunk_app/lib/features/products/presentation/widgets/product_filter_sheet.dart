import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../../../core/constants/app_sizes.dart';
import '../../../../shared/widgets/app_button.dart';
import '../../../home/presentation/providers/home_provider.dart';
import '../providers/products_provider.dart';

class ProductFilterSheet extends StatefulWidget {
  final ProductsFilter initialFilter;
  final ValueChanged<ProductsFilter> onApply;

  const ProductFilterSheet({
    super.key,
    required this.initialFilter,
    required this.onApply,
  });

  @override
  State<ProductFilterSheet> createState() => _ProductFilterSheetState();
}

class _ProductFilterSheetState extends State<ProductFilterSheet> {
  String? _category;
  String? _gender;
  late RangeValues _priceRange;
  late bool _onSale;
  late String _sort;

  @override
  void initState() {
    super.initState();
    _category = widget.initialFilter.category;
    _gender = widget.initialFilter.gender;
    _priceRange = RangeValues(
      widget.initialFilter.minPrice ?? 0,
      widget.initialFilter.maxPrice ?? 10000,
    );
    _onSale = widget.initialFilter.onSale;
    _sort = widget.initialFilter.sort;
  }

  @override
  Widget build(BuildContext context) {
    final categories = context.watch<HomeProvider>().state.categories;

    return DraggableScrollableSheet(
      initialChildSize: 0.72,
      minChildSize: 0.5,
      maxChildSize: 0.9,
      expand: false,
      builder: (context, scrollCtrl) {
        return Padding(
          padding: const EdgeInsets.all(AppSizes.lg),
          child: Column(
            children: [
              Row(
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  const Text(
                    'Filter & Sort',
                    style: TextStyle(fontSize: AppSizes.fontLg, fontWeight: FontWeight.w700),
                  ),
                  IconButton(
                    icon: const Icon(Icons.close),
                    onPressed: () => Navigator.of(context).pop(),
                  ),
                ],
              ),
              const Divider(),
              Expanded(
                child: ListView(
                  controller: scrollCtrl,
                  children: [
                    if (categories.isNotEmpty) ...[
                      const Text('Category', style: TextStyle(fontWeight: FontWeight.w600)),
                      const SizedBox(height: AppSizes.xs),
                      DropdownButtonFormField<String>(
                        value: _category,
                        decoration: const InputDecoration(hintText: 'All Categories'),
                        items: [
                          const DropdownMenuItem<String>(value: null, child: Text('All Categories')),
                          for (final c in categories) ...[
                            DropdownMenuItem<String>(
                              value: c.slug,
                              child: Text(c.name, style: const TextStyle(fontWeight: FontWeight.w600)),
                            ),
                            for (final sub in c.children)
                              DropdownMenuItem<String>(
                                value: sub.slug,
                                child: Text('  └ ${sub.name}'),
                              ),
                          ],
                        ],
                        onChanged: (v) => setState(() => _category = v),
                      ),
                      const SizedBox(height: AppSizes.lg),
                    ],
                    const Text('Gender', style: TextStyle(fontWeight: FontWeight.w600)),
                    const SizedBox(height: AppSizes.xs),
                    Wrap(
                      spacing: AppSizes.sm,
                      children: [
                        for (final g in [null, 'men', 'women', 'unisex'])
                          FilterChip(
                            label: Text(g == null ? 'All' : g[0].toUpperCase() + g.substring(1)),
                            selected: _gender == g,
                            onSelected: (_) => setState(() => _gender = g),
                          ),
                      ],
                    ),
                    const SizedBox(height: AppSizes.lg),
                    Text(
                      'Price Range: Rs. ${_priceRange.start.round()} - Rs. ${_priceRange.end.round()}',
                      style: const TextStyle(fontWeight: FontWeight.w600),
                    ),
                    RangeSlider(
                      values: _priceRange,
                      min: 0,
                      max: 10000,
                      divisions: 20,
                      labels: RangeLabels(
                        'Rs. ${_priceRange.start.round()}',
                        'Rs. ${_priceRange.end.round()}',
                      ),
                      onChanged: (v) => setState(() => _priceRange = v),
                    ),
                    SwitchListTile(
                      contentPadding: EdgeInsets.zero,
                      title: const Text('On Sale Only', style: TextStyle(fontWeight: FontWeight.w600)),
                      value: _onSale,
                      onChanged: (v) => setState(() => _onSale = v),
                    ),
                    const SizedBox(height: AppSizes.md),
                    const Text('Sort By', style: TextStyle(fontWeight: FontWeight.w600)),
                    for (final opt in const [
                      ('newest', 'Newest'),
                      ('price_asc', 'Price: Low to High'),
                      ('price_desc', 'Price: High to Low'),
                      ('name_asc', 'Name: A to Z'),
                      ('popular', 'Most Reviewed'),
                    ])
                      RadioListTile<String>(
                        contentPadding: EdgeInsets.zero,
                        dense: true,
                        title: Text(opt.$2),
                        value: opt.$1,
                        groupValue: _sort,
                        onChanged: (v) => setState(() => _sort = v ?? 'newest'),
                      ),
                  ],
                ),
              ),
              const SizedBox(height: AppSizes.md),
              Row(
                children: [
                  Expanded(
                    child: AppButton(
                      label: 'Reset',
                      variant: AppButtonVariant.outline,
                      onPressed: () {
                        widget.onApply(const ProductsFilter());
                        Navigator.of(context).pop();
                      },
                    ),
                  ),
                  const SizedBox(width: AppSizes.md),
                  Expanded(
                    child: AppButton(
                      label: 'Apply',
                      onPressed: () {
                        widget.onApply(
                          ProductsFilter(
                            category: _category,
                            q: widget.initialFilter.q,
                            gender: _gender,
                            minPrice: _priceRange.start > 0 ? _priceRange.start : null,
                            maxPrice: _priceRange.end < 10000 ? _priceRange.end : null,
                            onSale: _onSale,
                            sort: _sort,
                          ),
                        );
                        Navigator.of(context).pop();
                      },
                    ),
                  ),
                ],
              ),
            ],
          ),
        );
      },
    );
  }
}
