import 'dart:io';
import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:go_router/go_router.dart';
import 'package:provider/provider.dart';
import '../../../../core/constants/app_colors.dart';
import '../../../../core/constants/app_sizes.dart';
import '../../../../core/utils/helpers.dart';
import '../../../../shared/widgets/app_button.dart';
import '../../data/seller_models.dart';
import '../providers/seller_provider.dart';

class SellerCsvUploadScreen extends StatefulWidget {
  const SellerCsvUploadScreen({super.key});

  @override
  State<SellerCsvUploadScreen> createState() => _SellerCsvUploadScreenState();
}

class _SellerCsvUploadScreenState extends State<SellerCsvUploadScreen> {
  File? _selectedFile;
  CsvPreviewResult? _preview;
  bool _busy = false;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) context.read<SellerProvider>().loadCategories(force: true);
    });
  }

  Future<void> _copyTemplate() async {
    setState(() => _busy = true);
    try {
      final data = await context.read<SellerProvider>().getCsvTemplate();
      final csvText = (data['csv_content'] ?? '') as String;
      await Clipboard.setData(ClipboardData(text: csvText));
      if (!mounted) return;
      AppHelpers.showSnackBar(context, 'CSV template copied! Paste into Excel/Google Sheets on PC or Phone.');
    } catch (e) {
      if (mounted) AppHelpers.showSnackBar(context, e.toString(), isError: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _pickAndPreviewCsv() async {
    final provider = context.read<SellerProvider>();
    final result = await FilePicker.platform.pickFiles(
      type: FileType.custom,
      allowedExtensions: const ['csv'],
    );
    if (!mounted || result == null || result.files.single.path == null) return;

    final file = File(result.files.single.path!);
    setState(() {
      _selectedFile = file;
      _preview = null;
      _busy = true;
    });
    try {
      final prev = await provider.previewCsv(file);
      if (!mounted) return;
      setState(() => _preview = prev);
    } catch (e) {
      if (mounted) AppHelpers.showSnackBar(context, e.toString(), isError: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _import(String submitMode) async {
    if (_selectedFile == null) return;
    setState(() => _busy = true);
    try {
      final res = await context.read<SellerProvider>().importCsv(_selectedFile!, submitMode: submitMode);
      if (!mounted) return;
      AppHelpers.showSnackBar(
        context,
        '${res.imported} imported as ${res.targetStatus.toUpperCase()} (${res.skipped} skipped).',
      );
      context.pop();
    } catch (e) {
      if (mounted) AppHelpers.showSnackBar(context, e.toString(), isError: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final provider = context.watch<SellerProvider>();
    final cats = provider.categories;
    final tax = provider.taxInfo;

    return Scaffold(
      appBar: AppBar(title: const Text('Bulk CSV Upload')),
      body: ListView(
        padding: const EdgeInsets.all(AppSizes.lg),
        children: [
          Card(
            child: Padding(
              padding: const EdgeInsets.all(AppSizes.md),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const Text('1. Prepare CSV on PC or Phone', style: TextStyle(fontWeight: FontWeight.w700, fontSize: 15)),
                  const SizedBox(height: 6),
                  const Text(
                    'Create your .csv file on PC using Excel/Sheets, send it to your phone (WhatsApp/Drive), and pick it below.',
                    style: TextStyle(fontSize: 12, color: AppColors.textSecondary),
                  ),
                  const SizedBox(height: 10),
                  if (cats.isNotEmpty) ...[
                    const Text('Your Assigned category_slug values:', style: TextStyle(fontSize: 12, fontWeight: FontWeight.w600)),
                    const SizedBox(height: 6),
                    Wrap(
                      spacing: 6,
                      runSpacing: 6,
                      children: cats
                          .map((c) => Chip(
                                label: Text('${c.slug} (${c.name})', style: const TextStyle(fontSize: 11)),
                                visualDensity: VisualDensity.compact,
                              ))
                          .toList(),
                    ),
                  ],
                  const SizedBox(height: 6),
                  Text(
                    'Default tax_type: ${tax?.defaultTaxType ?? 'non_vat'} (${tax?.isVatRegistered == true ? 'VAT 13%' : 'PAN 0% VAT'})',
                    style: const TextStyle(fontSize: 12, color: AppColors.primary, fontWeight: FontWeight.w600),
                  ),
                  const SizedBox(height: 10),
                  OutlinedButton.icon(
                    onPressed: _busy ? null : _copyTemplate,
                    icon: const Icon(Icons.copy_all_outlined, size: 18),
                    label: const Text('Copy Sample CSV Template'),
                  ),
                ],
              ),
            ),
          ),
          const SizedBox(height: AppSizes.md),
          Card(
            child: Padding(
              padding: const EdgeInsets.all(AppSizes.md),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  const Text('2. Pick & Validate CSV File', style: TextStyle(fontWeight: FontWeight.w700, fontSize: 15)),
                  const SizedBox(height: 10),
                  AppButton(
                    label: _selectedFile == null ? 'Choose .csv File' : 'Pick Another .csv File',
                    icon: Icons.upload_file,
                    isLoading: _busy && _preview == null,
                    onPressed: _busy ? null : _pickAndPreviewCsv,
                  ),
                  if (_selectedFile != null) ...[
                    const SizedBox(height: 8),
                    Text('File: ${_selectedFile!.path.split('/').last}', style: const TextStyle(fontSize: 12)),
                  ],
                ],
              ),
            ),
          ),
          if (_preview != null) ...[
            const SizedBox(height: AppSizes.md),
            Row(
              children: [
                Expanded(child: _StatTile(label: 'Total', value: '${_preview!.total}', color: AppColors.textPrimary)),
                const SizedBox(width: 8),
                Expanded(child: _StatTile(label: 'Valid', value: '${_preview!.valid}', color: AppColors.success)),
                const SizedBox(width: 8),
                Expanded(child: _StatTile(label: 'Invalid', value: '${_preview!.invalid}', color: AppColors.danger)),
              ],
            ),
            const SizedBox(height: AppSizes.sm),
            ..._preview!.rows.map((r) => Card(
                  color: r.valid ? null : AppColors.danger.withOpacity(0.06),
                  child: ListTile(
                    dense: true,
                    leading: Icon(r.valid ? Icons.check_circle : Icons.error, color: r.valid ? AppColors.success : AppColors.danger),
                    title: Text('${r.name.isEmpty ? '(No name)' : r.name} • ${r.sku}', style: const TextStyle(fontWeight: FontWeight.w600)),
                    subtitle: r.valid
                        ? Text('Row ${r.row} • ${r.categorySlug} • NPR ${r.priceNpr} • Stock ${r.stockQty}')
                        : Text('Row ${r.row}: ${r.errors.join(', ')}', style: const TextStyle(color: AppColors.danger)),
                  ),
                )),
            if (_preview!.valid > 0) ...[
              const SizedBox(height: AppSizes.md),
              Row(
                children: [
                  Expanded(
                    child: OutlinedButton(
                      onPressed: _busy ? null : () => _import('draft'),
                      child: Text('Save Drafts (${_preview!.valid})'),
                    ),
                  ),
                  const SizedBox(width: AppSizes.md),
                  Expanded(
                    flex: 2,
                    child: AppButton(
                      label: 'Submit for Review (${_preview!.valid})',
                      isLoading: _busy,
                      onPressed: _busy ? null : () => _import('pending'),
                    ),
                  ),
                ],
              ),
            ],
          ],
        ],
      ),
    );
  }
}

class _StatTile extends StatelessWidget {
  final String label;
  final String value;
  final Color color;

  const _StatTile({required this.label, required this.value, required this.color});

  @override
  Widget build(BuildContext context) {
    return Card(
      child: Padding(
        padding: const EdgeInsets.symmetric(vertical: 10, horizontal: 8),
        child: Column(
          children: [
            Text(value, style: TextStyle(fontSize: 18, fontWeight: FontWeight.w800, color: color)),
            Text(label, style: const TextStyle(fontSize: 11, color: AppColors.textSecondary)),
          ],
        ),
      ),
    );
  }
}
