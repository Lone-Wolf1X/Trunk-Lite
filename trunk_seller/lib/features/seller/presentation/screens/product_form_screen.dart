import 'dart:io';
import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:image_picker/image_picker.dart';
import 'package:provider/provider.dart';
import '../../../../core/constants/app_sizes.dart';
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

  bool _isWholesale = false;
  String _gender = 'unisex';
  String _paymentMode = 'both';

  @override
  void initState() {
    super.initState();
    if (widget.productId != null) {
      final list = context.read<SellerProvider>().products;
      final found = list.where((e) => e.productId == widget.productId).firstOrNull;
      if (found != null) {
        _nameCtrl.text = found.name;
        _skuCtrl.text = found.sku ?? '';
        _catIdCtrl.text = '${found.categoryId}';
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
      }
    }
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

  Future<void> _save() async {
    if (!_formKey.currentState!.validate()) return;
    final req = ProductCreateRequest(
      name: _nameCtrl.text.trim(),
      sku: _skuCtrl.text.trim(),
      categoryId: int.tryParse(_catIdCtrl.text.trim()) ?? 1,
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
    );

    final provider = context.read<SellerProvider>();
    final err = widget.productId == null
        ? await provider.createProduct(req, images: _images)
        : await provider.updateProduct(widget.productId!, req);

    if (!mounted) return;
    if (err != null) {
      AppHelpers.showSnackBar(context, err, isError: true);
    } else {
      AppHelpers.showSnackBar(context, widget.productId == null ? 'Submitted for approval.' : 'Product updated.');
      context.pop();
    }
  }

  @override
  Widget build(BuildContext context) {
    final loading = context.watch<SellerProvider>().isLoading;

    return Scaffold(
      appBar: AppBar(title: Text(widget.productId == null ? 'Add Product' : 'Edit Product')),
      body: SingleChildScrollView(
        padding: const EdgeInsets.all(AppSizes.lg),
        child: Form(
          key: _formKey,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              AppTextField(controller: _nameCtrl, label: 'Product Name', validator: (v) => Validators.required(v, 'Name')),
              const SizedBox(height: AppSizes.md),
              Row(
                children: [
                  Expanded(child: AppTextField(controller: _skuCtrl, label: 'SKU (optional)')),
                  const SizedBox(width: AppSizes.md),
                  Expanded(child: AppTextField(controller: _catIdCtrl, label: 'Category ID', keyboardType: TextInputType.number, validator: (v) => Validators.number(v, 'Category ID'))),
                ],
              ),
              const SizedBox(height: AppSizes.md),
              AppTextField(controller: _descCtrl, label: 'Description'),
              const SizedBox(height: AppSizes.md),
              Row(
                children: [
                  Expanded(child: AppTextField(controller: _priceCtrl, label: 'Price (NPR)', keyboardType: TextInputType.number, validator: (v) => Validators.number(v, 'Price'))),
                  const SizedBox(width: AppSizes.md),
                  Expanded(child: AppTextField(controller: _mrpCtrl, label: 'MRP (optional)', keyboardType: TextInputType.number)),
                ],
              ),
              const SizedBox(height: AppSizes.md),
              Row(
                children: [
                  Expanded(child: AppTextField(controller: _offerCtrl, label: 'Offer Price (optional)', keyboardType: TextInputType.number)),
                  const SizedBox(width: AppSizes.md),
                  Expanded(child: AppTextField(controller: _stockCtrl, label: 'Stock Qty', keyboardType: TextInputType.number, validator: (v) => Validators.number(v, 'Stock'))),
                ],
              ),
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
              if (widget.productId == null) ...[
                const SizedBox(height: AppSizes.md),
                OutlinedButton.icon(
                  onPressed: _pickImages,
                  icon: const Icon(Icons.photo_library_outlined),
                  label: Text('Select Images (${_images.length}/5)'),
                ),
              ],
              const SizedBox(height: AppSizes.xl),
              AppButton(label: 'Save Product', isLoading: loading, onPressed: _save),
            ],
          ),
        ),
      ),
    );
  }
}
