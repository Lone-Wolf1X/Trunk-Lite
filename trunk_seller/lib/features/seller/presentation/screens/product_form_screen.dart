import 'dart:io';
import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:image_picker/image_picker.dart';
import 'package:provider/provider.dart';
import '../../../../core/constants/app_colors.dart';
import '../../../../core/constants/app_sizes.dart';
import '../../../../core/utils/formatters.dart';
import '../../../../core/utils/helpers.dart';
import '../../../../core/utils/validators.dart';
import '../../../../shared/widgets/app_button.dart';
import '../../../../shared/widgets/app_text_field.dart';
import '../../data/seller_models.dart';
import '../providers/seller_provider.dart';

class ProductFormScreen extends StatefulWidget {
  final int? productId;

  const ProductFormScreen({super.key, this.productId});

  @override
  State<ProductFormScreen> createState() => _ProductFormScreenState();
}

class _ProductFormScreenState extends State<ProductFormScreen> {
  final _formKey = GlobalKey<FormState>();
  final _nameCtrl = TextEditingController();
  final _skuCtrl = TextEditingController();
  final _catIdCtrl = TextEditingController(text: '1');
  final _descCtrl = TextEditingController();
  final _priceCtrl = TextEditingController();
  final _mrpCtrl = TextEditingController();
  final _offerCtrl = TextEditingController();
  final _stockCtrl = TextEditingController(text: '10');
  final _wsPriceCtrl = TextEditingController();
  final _wsMinCtrl = TextEditingController(text: '10');
  final List<File> _images = [];
  final List<SellerPricingTier> _tiers = [];

  int? _selectedCategoryId;
  bool _isWholesale = false;
  String _gender = 'unisex';
  String _paymentMode = 'both';
  String _taxType = 'non_vat';
  String? _reviewNote;
  String? _existingStatus;
  bool _tiersModified = false;

  @override
  void initState() {
    super.initState();
    final provider = context.read<SellerProvider>();
    if (widget.productId != null) {
      final list = provider.products;
      final found = list.where((e) => e.productId == widget.productId).firstOrNull;
      if (found != null) {
        _nameCtrl.text = found.name;
        _skuCtrl.text = found.sku ?? '';
        _catIdCtrl.text = '${found.categoryId}';
        _selectedCategoryId = found.categoryId;
        _descCtrl.text = found.description ?? '';
        _priceCtrl.text = '${found.priceNpr}';
        if (found.mrpNpr != null) _mrpCtrl.text = '${found.mrpNpr}';
        if (found.offerPriceNpr != null) _offerCtrl.text = '${found.offerPriceNpr}';
        _stockCtrl.text = '${found.stockQty}';
        _isWholesale = found.isWholesale;
        if (found.wholesalePriceNpr != null) _wsPriceCtrl.text = '${found.wholesalePriceNpr}';
        if (found.wholesaleMinQty != null) _wsMinCtrl.text = '${found.wholesaleMinQty}';
        _gender = found.gender;
        _paymentMode = found.paymentMode;
        _taxType = found.taxType;
        _reviewNote = found.rejectionReason;
        _existingStatus = found.approvalStatus;
        _tiers.addAll(found.pricingTiers);
      }
    }
    WidgetsBinding.instance.addPostFrameCallback((_) async {
      if (!mounted) return;
      await provider.loadCategories(force: true);
      if (mounted && widget.productId == null && provider.taxInfo != null) {
        setState(() => _taxType = provider.taxInfo!.defaultTaxType);
      }
      if (widget.productId != null) {
        final detail = await provider.getProductDetail(widget.productId!);
        if (mounted && detail != null && detail.pricingTiers.isNotEmpty) {
          setState(() {
            _tiers
              ..clear()
              ..addAll(detail.pricingTiers);
          });
        }
      }
    });
  }

  @override
  void dispose() {
    _nameCtrl.dispose();
    _skuCtrl.dispose();
    _catIdCtrl.dispose();
    _descCtrl.dispose();
    _priceCtrl.dispose();
    _mrpCtrl.dispose();
    _offerCtrl.dispose();
    _stockCtrl.dispose();
    _wsPriceCtrl.dispose();
    _wsMinCtrl.dispose();
    super.dispose();
  }

  Future<void> _pickImages() async {
    final picked = await ImagePicker().pickMultiImage(limit: 5);
    if (picked.isNotEmpty) {
      setState(() {
        _images.addAll(picked.map((x) => File(x.path)));
        if (_images.length > 5) _images.removeRange(5, _images.length);
      });
    }
  }

  void _showAddTierDialog() {
    final minCtrl = TextEditingController(text: '5');
    final maxCtrl = TextEditingController();
    final priceCtrl = TextEditingController();
    final labelCtrl = TextEditingController();

    showDialog<void>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Add Pricing Tier'),
        content: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Row(
                children: [
                  Expanded(
                    child: TextField(
                      controller: minCtrl,
                      keyboardType: TextInputType.number,
                      decoration: const InputDecoration(labelText: 'Min Qty *'),
                    ),
                  ),
                  const SizedBox(width: AppSizes.sm),
                  Expanded(
                    child: TextField(
                      controller: maxCtrl,
                      keyboardType: TextInputType.number,
                      decoration: const InputDecoration(labelText: 'Max Qty (opt)'),
                    ),
                  ),
                ],
              ),
              const SizedBox(height: AppSizes.sm),
              TextField(
                controller: priceCtrl,
                keyboardType: const TextInputType.numberWithOptions(decimal: true),
                decoration: const InputDecoration(labelText: 'Unit Price (NPR) *'),
              ),
              const SizedBox(height: AppSizes.sm),
              TextField(
                controller: labelCtrl,
                decoration: const InputDecoration(labelText: 'Label (e.g. Bulk Pack)'),
              ),
            ],
          ),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.of(ctx).pop(), child: const Text('Cancel')),
          ElevatedButton(
            onPressed: () {
              final minQ = int.tryParse(minCtrl.text.trim()) ?? 0;
              final maxQ = int.tryParse(maxCtrl.text.trim());
              final price = double.tryParse(priceCtrl.text.trim()) ?? 0;
              if (minQ < 1 || price <= 0 || (maxQ != null && maxQ < minQ)) return;
              setState(() {
                _tiers.add(SellerPricingTier(
                  minQty: minQ,
                  maxQty: maxQ,
                  priceNpr: price,
                  label: labelCtrl.text.trim().isNotEmpty ? labelCtrl.text.trim() : null,
                ));
                _tiers.sort((a, b) => a.minQty.compareTo(b.minQty));
                _tiersModified = true;
              });
              Navigator.of(ctx).pop();
            },
            child: const Text('Add'),
          ),
        ],
      ),
    );
  }

  Future<void> _save({String approvalStatus = 'pending'}) async {
    final provider = context.read<SellerProvider>();
    final isDraft = approvalStatus == 'draft';

    if (isDraft) {
      if (_nameCtrl.text.trim().isEmpty) {
        AppHelpers.showSnackBar(context, 'Enter at least a Product Name to save a draft.', isError: true);
        return;
      }
    } else {
      if (!_formKey.currentState!.validate()) return;
      if (_descCtrl.text.trim().isEmpty) {
        AppHelpers.showSnackBar(context, 'Description is required before submitting for review.', isError: true);
        return;
      }
      if (widget.productId == null && _images.isEmpty) {
        AppHelpers.showSnackBar(context, 'Please add at least 1 product image before submitting.', isError: true);
        return;
      }
    }

    final fallbackCatId = provider.categories.isNotEmpty ? provider.categories.first.id : 1;
    final catId = _selectedCategoryId ?? int.tryParse(_catIdCtrl.text.trim()) ?? fallbackCatId;
    final req = ProductCreateRequest(
      name: _nameCtrl.text.trim(),
      sku: _skuCtrl.text.trim(),
      categoryId: catId,
      description: _descCtrl.text.trim(),
      priceNpr: double.tryParse(_priceCtrl.text.trim()) ?? 0,
      mrpNpr: double.tryParse(_mrpCtrl.text.trim()),
      offerPriceNpr: double.tryParse(_offerCtrl.text.trim()),
      stockQty: int.tryParse(_stockCtrl.text.trim()) ?? 0,
      isWholesale: _isWholesale,
      wholesalePriceNpr: double.tryParse(_wsPriceCtrl.text.trim()),
      wholesaleMinQty: int.tryParse(_wsMinCtrl.text.trim()),
      gender: _gender,
      paymentMode: _paymentMode,
      taxType: _taxType,
      approvalStatus: approvalStatus,
    );

    final err = widget.productId == null
        ? await provider.createProduct(req, images: _images)
        : await provider.updateProduct(widget.productId!, req);

    if (!mounted) return;
    if (err != null) {
      AppHelpers.showSnackBar(context, err, isError: true);
      return;
    }

    if (widget.productId != null && _tiersModified) {
      final tierErr = await provider.updateProductTiers(widget.productId!, _tiers);
      if (!mounted) return;
      if (tierErr != null) {
        AppHelpers.showSnackBar(context, 'Product saved, but tiers failed: $tierErr', isError: true);
        return;
      }
    }

    AppHelpers.showSnackBar(
      context,
      approvalStatus == 'draft'
          ? 'Saved as Draft.'
          : (widget.productId == null ? 'Submitted for Admin review.' : 'Product updated.'),
    );
    context.pop();
  }

  List<DropdownMenuItem<int>> _buildCategoryItems(List<SellerCategory> categories) {
    return categories
        .map((c) => DropdownMenuItem<int>(
              value: c.id,
              child: Text(
                '${c.name} (${c.usedProducts}/${c.maxProducts} · ${c.commissionPct.toStringAsFixed(0)}% fee)',
                overflow: TextOverflow.ellipsis,
                style: const TextStyle(fontWeight: FontWeight.w600),
              ),
            ))
        .toList();
  }

  Widget _buildPayoutCard(SellerProvider provider) {
    final raw = double.tryParse(_offerCtrl.text.trim()) ?? double.tryParse(_priceCtrl.text.trim()) ?? 0;
    final cat = provider.categories.where((c) => c.id == _selectedCategoryId).firstOrNull;
    final commPct = cat?.commissionPct ?? 10;
    double custPays = raw;
    double vatAmt = 0;
    if (_taxType == 'vat_exclusive' && raw > 0) {
      vatAmt = raw * 0.13;
      custPays = raw + vatAmt;
    } else if (_taxType == 'vat_inclusive' && raw > 0) {
      vatAmt = raw - (raw / 1.13);
    }
    final fee = custPays * (commPct / 100);
    final net = (custPays - fee).clamp(0.0, double.infinity);

    return Container(
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: AppColors.primary.withOpacity(0.06),
        borderRadius: BorderRadius.circular(AppSizes.radiusMd),
        border: Border.all(color: AppColors.primary.withOpacity(0.25)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            provider.taxInfo?.isVatRegistered == true
                ? 'VAT Registered (${provider.taxInfo!.vatNo})'
                : 'PAN Seller (0% VAT • ${provider.taxInfo?.panNo ?? 'PAN'})',
            style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 12, color: AppColors.primary),
          ),
          const SizedBox(height: 6),
          Row(mainAxisAlignment: MainAxisAlignment.spaceBetween, children: [
            const Text('Customer Pays:', style: TextStyle(fontSize: 12)),
            Text(Formatters.formatPrice(custPays), style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 12)),
          ]),
          Row(mainAxisAlignment: MainAxisAlignment.spaceBetween, children: [
            const Text('VAT Portion:', style: TextStyle(fontSize: 12, color: AppColors.textSecondary)),
            Text(Formatters.formatPrice(vatAmt), style: const TextStyle(fontSize: 12, color: AppColors.textSecondary)),
          ]),
          Row(mainAxisAlignment: MainAxisAlignment.spaceBetween, children: [
            Text('TRUNK Fee (${commPct.toStringAsFixed(0)}%):', style: const TextStyle(fontSize: 12, color: AppColors.textSecondary)),
            Text('- ${Formatters.formatPrice(fee)}', style: const TextStyle(fontSize: 12, color: AppColors.textSecondary)),
          ]),
          const Divider(height: 10),
          Row(mainAxisAlignment: MainAxisAlignment.spaceBetween, children: [
            const Text('Est. Net Payout:', style: TextStyle(fontWeight: FontWeight.w700, fontSize: 13, color: AppColors.success)),
            Text(Formatters.formatPrice(net), style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13, color: AppColors.success)),
          ]),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final provider = context.watch<SellerProvider>();
    final loading = provider.isLoading;
    final catItems = _buildCategoryItems(provider.categories);
    final hasSelectedInTree = _selectedCategoryId != null &&
        catItems.any((item) => item.value == _selectedCategoryId);

    return Scaffold(
      appBar: AppBar(title: Text(widget.productId == null ? 'Add Product' : 'Edit Product')),
      body: SingleChildScrollView(
        padding: const EdgeInsets.all(AppSizes.lg),
        child: Form(
          key: _formKey,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Container(
                padding: const EdgeInsets.all(12),
                margin: const EdgeInsets.only(bottom: AppSizes.md),
                decoration: BoxDecoration(
                  color: const Color(0xFFE6F4ED),
                  borderRadius: BorderRadius.circular(12),
                  border: Border.all(color: const Color(0xFF0F766E).withOpacity(0.2)),
                ),
                child: const Row(
                  children: [
                    Icon(Icons.tips_and_updates_outlined, size: 18, color: Color(0xFF0F766E)),
                    SizedBox(width: 8),
                    Expanded(
                      child: Text(
                        'Quick Tip: Save Draft with just Product Name. Complete Price, Description & Image before Submitting for Review.',
                        style: TextStyle(fontSize: 12, color: Color(0xFF0F3D5E), height: 1.3),
                      ),
                    ),
                  ],
                ),
              ),
              if ((_existingStatus == 'returned' || _existingStatus == 'rejected') && (_reviewNote ?? '').isNotEmpty) ...[
                Container(
                  padding: const EdgeInsets.all(12),
                  margin: const EdgeInsets.only(bottom: AppSizes.md),
                  decoration: BoxDecoration(
                    color: (_existingStatus == 'returned' ? AppColors.warning : AppColors.danger).withOpacity(0.12),
                    borderRadius: BorderRadius.circular(AppSizes.radiusMd),
                  ),
                  child: Text(
                    '${_existingStatus == 'returned' ? 'Returned by Admin' : 'Rejected'}: $_reviewNote',
                    style: TextStyle(
                      fontSize: 12,
                      fontWeight: FontWeight.w600,
                      color: _existingStatus == 'returned' ? AppColors.textPrimary : AppColors.danger,
                    ),
                  ),
                ),
              ],
              AppTextField(controller: _nameCtrl, label: 'Product Name', validator: (v) => Validators.required(v, 'Name')),
              const SizedBox(height: AppSizes.md),
              AppTextField(controller: _skuCtrl, label: 'SKU (optional)'),
              const SizedBox(height: AppSizes.md),
              if (catItems.isNotEmpty)
                DropdownButtonFormField<int>(
                  value: hasSelectedInTree ? _selectedCategoryId : null,
                  decoration: const InputDecoration(labelText: 'Category'),
                  isExpanded: true,
                  items: catItems,
                  onChanged: (v) {
                    setState(() {
                      _selectedCategoryId = v;
                      if (v != null) _catIdCtrl.text = '$v';
                    });
                  },
                  validator: (v) => v == null ? 'Select a category' : null,
                )
              else
                AppTextField(
                  controller: _catIdCtrl,
                  label: 'Category ID',
                  keyboardType: TextInputType.number,
                  validator: (v) => Validators.number(v, 'Category ID'),
                ),
              const SizedBox(height: AppSizes.md),
              AppTextField(controller: _descCtrl, label: 'Description'),
              const SizedBox(height: AppSizes.md),
              Row(
                children: [
                  Expanded(child: TextFormField(controller: _priceCtrl, decoration: const InputDecoration(labelText: 'Price (NPR) *'), keyboardType: TextInputType.number, onChanged: (_) => setState(() {}), validator: (v) => Validators.number(v, 'Price'))),
                  const SizedBox(width: AppSizes.md),
                  Expanded(child: AppTextField(controller: _mrpCtrl, label: 'MRP (optional)', keyboardType: TextInputType.number)),
                ],
              ),
              const SizedBox(height: AppSizes.md),
              Row(
                children: [
                  Expanded(child: TextFormField(controller: _offerCtrl, decoration: const InputDecoration(labelText: 'Offer Price (optional)'), keyboardType: TextInputType.number, onChanged: (_) => setState(() {}))),
                  const SizedBox(width: AppSizes.md),
                  Expanded(child: AppTextField(controller: _stockCtrl, label: 'Stock Qty', keyboardType: TextInputType.number, validator: (v) => Validators.number(v, 'Stock'))),
                ],
              ),
              const SizedBox(height: AppSizes.md),
              DropdownButtonFormField<String>(
                value: (provider.taxInfo?.isVatRegistered == true)
                    ? (['vat_inclusive', 'vat_exclusive', 'vat_exempt'].contains(_taxType) ? _taxType : 'vat_inclusive')
                    : 'non_vat',
                decoration: const InputDecoration(labelText: 'Nepal PAN / VAT Tax Mode'),
                items: (provider.taxInfo?.isVatRegistered == true)
                    ? const [
                        DropdownMenuItem(value: 'vat_inclusive', child: Text('13% VAT Included in Price')),
                        DropdownMenuItem(value: 'vat_exclusive', child: Text('Base Price + 13% VAT Added')),
                        DropdownMenuItem(value: 'vat_exempt', child: Text('VAT Exempt (0% VAT)')),
                      ]
                    : const [
                        DropdownMenuItem(value: 'non_vat', child: Text('PAN Seller — No VAT (0% Tax)')),
                      ],
                onChanged: (v) => setState(() => _taxType = v ?? 'non_vat'),
              ),
              const SizedBox(height: AppSizes.sm),
              _buildPayoutCard(provider),
              const SizedBox(height: AppSizes.md),
              Row(
                children: [
                  Expanded(
                    child: DropdownButtonFormField<String>(
                      value: _gender,
                      decoration: const InputDecoration(labelText: 'Gender'),
                      items: const [
                        DropdownMenuItem(value: 'unisex', child: Text('Unisex')),
                        DropdownMenuItem(value: 'men', child: Text('Men')),
                        DropdownMenuItem(value: 'women', child: Text('Women')),
                      ],
                      onChanged: (v) => setState(() => _gender = v ?? 'unisex'),
                    ),
                  ),
                  const SizedBox(width: AppSizes.md),
                  Expanded(
                    child: DropdownButtonFormField<String>(
                      value: _paymentMode,
                      decoration: const InputDecoration(labelText: 'Payment Mode'),
                      items: const [
                        DropdownMenuItem(value: 'both', child: Text('Both')),
                        DropdownMenuItem(value: 'cod', child: Text('COD')),
                        DropdownMenuItem(value: 'pay_first', child: Text('Pay First')),
                      ],
                      onChanged: (v) => setState(() => _paymentMode = v ?? 'both'),
                    ),
                  ),
                ],
              ),
              SwitchListTile(
                contentPadding: EdgeInsets.zero,
                title: const Text('Wholesale Pricing'),
                value: _isWholesale,
                onChanged: (v) => setState(() => _isWholesale = v),
              ),
              if (_isWholesale)
                Row(
                  children: [
                    Expanded(child: AppTextField(controller: _wsPriceCtrl, label: 'Wholesale Price', keyboardType: TextInputType.number)),
                    const SizedBox(width: AppSizes.md),
                    Expanded(child: AppTextField(controller: _wsMinCtrl, label: 'MOQ', keyboardType: TextInputType.number)),
                  ],
                ),
              if (widget.productId != null) ...[
                const SizedBox(height: AppSizes.md),
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    const Text('Quantity Pricing Tiers', style: TextStyle(fontWeight: FontWeight.w700)),
                    TextButton.icon(
                      onPressed: _showAddTierDialog,
                      icon: const Icon(Icons.add, size: 18),
                      label: const Text('Add Tier'),
                    ),
                  ],
                ),
                if (_tiers.isEmpty)
                  const Text(
                    'No quantity tiers configured.',
                    style: TextStyle(color: AppColors.textSecondary, fontSize: 12),
                  )
                else
                  Column(
                    children: List.generate(_tiers.length, (i) {
                      final t = _tiers[i];
                      final range = t.maxQty != null ? '${t.minQty}-${t.maxQty}' : '${t.minQty}+';
                      return Card(
                        child: ListTile(
                          dense: true,
                          title: Text(
                            '${t.label ?? 'Tier'} ($range units)',
                            style: const TextStyle(fontWeight: FontWeight.w600),
                          ),
                          subtitle: Text('${Formatters.formatPrice(t.priceNpr)} / unit'),
                          trailing: IconButton(
                            icon: const Icon(Icons.delete_outline, color: AppColors.danger),
                            onPressed: () {
                              setState(() {
                                _tiers.removeAt(i);
                                _tiersModified = true;
                              });
                            },
                          ),
                        ),
                      );
                    }),
                  ),
              ],
              if (widget.productId == null) ...[
                const SizedBox(height: AppSizes.md),
                OutlinedButton.icon(
                  onPressed: _pickImages,
                  icon: const Icon(Icons.photo_library_outlined),
                  label: Text('Select Images (${_images.length}/5)'),
                ),
              ],
              const SizedBox(height: AppSizes.xl),
              Row(
                children: [
                  Expanded(
                    child: OutlinedButton.icon(
                      onPressed: loading ? null : () => _save(approvalStatus: 'draft'),
                      icon: const Icon(Icons.save_outlined),
                      label: const Text('Save Draft'),
                    ),
                  ),
                  const SizedBox(width: AppSizes.md),
                  Expanded(
                    flex: 2,
                    child: AppButton(
                      label: 'Submit for Review',
                      isLoading: loading,
                      onPressed: () => _save(approvalStatus: 'pending'),
                    ),
                  ),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }
}
