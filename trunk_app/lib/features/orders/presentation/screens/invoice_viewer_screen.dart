import 'dart:typed_data';
import 'package:barcode/barcode.dart';
import 'package:flutter/material.dart';
import 'package:flutter_svg/flutter_svg.dart';
import 'package:pdf/pdf.dart';
import 'package:pdf/widgets.dart' as pw;
import 'package:printing/printing.dart';
import '../../../../core/constants/app_colors.dart';
import '../../../../core/constants/app_sizes.dart';
import '../../../../core/utils/formatters.dart';
import '../../../../shared/widgets/error_state.dart';
import '../../../../shared/widgets/loading_indicator.dart';
import '../../data/order_repository.dart';

class InvoiceViewerScreen extends StatefulWidget {
  final int orderId;

  const InvoiceViewerScreen({super.key, required this.orderId});

  @override
  State<InvoiceViewerScreen> createState() => _InvoiceViewerScreenState();
}

class _InvoiceViewerScreenState extends State<InvoiceViewerScreen> {
  final _repo = OrderRepository();
  bool _loading = true;
  bool _exporting = false;
  String? _error;
  Map<String, dynamic>? _data;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final res = await _repo.getOrderInvoice(widget.orderId);
      if (!mounted) return;
      setState(() {
        _data = res;
        _loading = false;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _error = e.toString().replaceAll('Exception: ', '');
        _loading = false;
      });
    }
  }

  double _num(dynamic v) {
    if (v is num) return v.toDouble();
    return double.tryParse(v?.toString() ?? '') ?? 0.0;
  }

  int _int(dynamic v) {
    if (v is int) return v;
    if (v is num) return v.toInt();
    return int.tryParse(v?.toString() ?? '') ?? 0;
  }

  Future<Uint8List> _buildPdfBytes() async {
    final data = _data ?? {};
    final platform = (data['platform'] as Map<String, dynamic>?) ?? {};
    final order = (data['order'] as Map<String, dynamic>?) ?? {};
    final invoices = (data['invoices'] as List<dynamic>? ?? [])
        .whereType<Map<String, dynamic>>()
        .toList();

    final pdf = pw.Document();
    final orderNo = (order['order_number'] ?? '#${widget.orderId}').toString();

    pdf.addPage(
      pw.MultiPage(
        pageFormat: PdfPageFormat.a4,
        margin: const pw.EdgeInsets.all(28),
        build: (ctx) => [
          pw.Row(
            mainAxisAlignment: pw.MainAxisAlignment.spaceBetween,
            crossAxisAlignment: pw.CrossAxisAlignment.start,
            children: [
              pw.Column(
                crossAxisAlignment: pw.CrossAxisAlignment.start,
                children: [
                  pw.Text(
                    (platform['name'] ?? 'TRUNK Platform').toString(),
                    style: pw.TextStyle(
                      fontSize: 20,
                      fontWeight: pw.FontWeight.bold,
                      color: PdfColor.fromHex('#0F5D4E'),
                    ),
                  ),
                  pw.SizedBox(height: 2),
                  pw.Text(
                    (platform['tagline'] ?? 'Made in Nepal • Curated Marketplace').toString(),
                    style: const pw.TextStyle(fontSize: 9, color: PdfColors.grey700),
                  ),
                  pw.Text(
                    (platform['support_email'] ?? 'support@trunk.com.np').toString(),
                    style: const pw.TextStyle(fontSize: 9, color: PdfColors.grey700),
                  ),
                ],
              ),
              pw.Column(
                crossAxisAlignment: pw.CrossAxisAlignment.end,
                children: [
                  pw.Text(
                    'TAX INVOICE / ORDER BILL',
                    style: pw.TextStyle(fontSize: 13, fontWeight: pw.FontWeight.bold),
                  ),
                  pw.SizedBox(height: 4),
                  pw.Text('Order #: $orderNo', style: const pw.TextStyle(fontSize: 10)),
                  pw.Text(
                    'Date: ${(order['created_at'] ?? '').toString()}',
                    style: const pw.TextStyle(fontSize: 9, color: PdfColors.grey700),
                  ),
                  pw.Text(
                    'Payment: ${(order['payment_type'] == 'cod' ? 'Cash on Delivery' : 'Prepayment')} (${(order['payment_status'] ?? 'pending').toString().toUpperCase()})',
                    style: const pw.TextStyle(fontSize: 9),
                  ),
                ],
              ),
            ],
          ),
          pw.Divider(height: 20, color: PdfColors.grey300),
          pw.Container(
            padding: const pw.EdgeInsets.all(10),
            decoration: pw.BoxDecoration(
              color: PdfColor.fromHex('#F8FAFC'),
              borderRadius: pw.BorderRadius.circular(6),
              border: pw.Border.all(color: PdfColors.grey300),
            ),
            child: pw.Column(
              crossAxisAlignment: pw.CrossAxisAlignment.start,
              children: [
                pw.Text('BILLED & SHIPPED TO', style: pw.TextStyle(fontSize: 9, fontWeight: pw.FontWeight.bold, color: PdfColors.grey700)),
                pw.SizedBox(height: 4),
                pw.Text((order['ship_name'] ?? '').toString(), style: pw.TextStyle(fontSize: 11, fontWeight: pw.FontWeight.bold)),
                if ((order['ship_phone'] ?? '').toString().isNotEmpty)
                  pw.Text('Phone: ${order['ship_phone']}', style: const pw.TextStyle(fontSize: 9)),
                pw.Text(
                  [order['ship_address'], order['ship_city'], order['ship_district']]
                      .where((e) => e != null && e.toString().trim().isNotEmpty)
                      .join(', '),
                  style: const pw.TextStyle(fontSize: 9),
                ),
              ],
            ),
          ),
          pw.SizedBox(height: 16),
          ...invoices.map((inv) {
            final isVat = inv['is_vat'] == true;
            final panNo = (inv['pan_no'] ?? '').toString();
            final vatNo = (inv['vat_no'] ?? '').toString();
            final items = (inv['items'] as List<dynamic>? ?? [])
                .whereType<Map<String, dynamic>>()
                .toList();

            return pw.Container(
              margin: const pw.EdgeInsets.only(bottom: 14),
              decoration: pw.BoxDecoration(
                border: pw.Border.all(color: PdfColors.grey300),
                borderRadius: pw.BorderRadius.circular(6),
              ),
              child: pw.Column(
                crossAxisAlignment: pw.CrossAxisAlignment.start,
                children: [
                  pw.Container(
                    width: double.infinity,
                    padding: const pw.EdgeInsets.symmetric(horizontal: 10, vertical: 8),
                    color: PdfColor.fromHex('#F1F5F9'),
                    child: pw.Row(
                      mainAxisAlignment: pw.MainAxisAlignment.spaceBetween,
                      children: [
                        pw.Column(
                          crossAxisAlignment: pw.CrossAxisAlignment.start,
                          children: [
                            pw.Text(
                              'Seller: ${(inv['seller_name'] ?? 'TRUNK Seller').toString()}',
                              style: pw.TextStyle(fontSize: 10, fontWeight: pw.FontWeight.bold),
                            ),
                            pw.Text(
                              isVat
                                  ? 'VAT Reg: ${vatNo.isNotEmpty ? vatNo : panNo}'
                                  : (panNo.isNotEmpty ? 'PAN: $panNo' : 'Non-VAT Seller'),
                              style: const pw.TextStyle(fontSize: 8, color: PdfColors.grey700),
                            ),
                          ],
                        ),
                        pw.Text(
                          'Invoice: ${(inv['invoice_no'] ?? '').toString()}',
                          style: pw.TextStyle(fontSize: 9, fontWeight: pw.FontWeight.bold),
                        ),
                      ],
                    ),
                  ),
                  pw.TableHelper.fromTextArray(
                    headerStyle: pw.TextStyle(fontSize: 8.5, fontWeight: pw.FontWeight.bold),
                    cellStyle: const pw.TextStyle(fontSize: 8.5),
                    headerDecoration: const pw.BoxDecoration(color: PdfColors.white),
                    cellAlignment: pw.Alignment.centerLeft,
                    headers: ['Item', 'Qty', 'Unit (NPR)', 'Total (NPR)'],
                    data: items.map((it) {
                      final name = (it['product_name'] ?? '').toString();
                      final variant = (it['variant_label'] ?? '').toString();
                      return [
                        variant.isNotEmpty ? '$name ($variant)' : name,
                        '${_int(it['quantity'])}',
                        _num(it['unit_price']).toStringAsFixed(2),
                        _num(it['line_total']).toStringAsFixed(2),
                      ];
                    }).toList(),
                  ),
                  pw.Container(
                    padding: const pw.EdgeInsets.all(8),
                    alignment: pw.Alignment.centerRight,
                    child: pw.Column(
                      crossAxisAlignment: pw.CrossAxisAlignment.end,
                      children: [
                        if (isVat) ...[
                          pw.Text(
                            'Taxable Amount: NPR ${_num(inv['taxable_total']).toStringAsFixed(2)}',
                            style: const pw.TextStyle(fontSize: 8.5),
                          ),
                          pw.Text(
                            'VAT (13%): NPR ${_num(inv['vat_total']).toStringAsFixed(2)}',
                            style: const pw.TextStyle(fontSize: 8.5),
                          ),
                        ],
                        pw.Text(
                          'Seller Subtotal: NPR ${_num(inv['grand_total']).toStringAsFixed(2)}',
                          style: pw.TextStyle(fontSize: 9.5, fontWeight: pw.FontWeight.bold),
                        ),
                      ],
                    ),
                  ),
                ],
              ),
            );
          }),
          pw.Container(
            padding: const pw.EdgeInsets.all(12),
            decoration: pw.BoxDecoration(
              color: PdfColor.fromHex('#ECFDF5'),
              borderRadius: pw.BorderRadius.circular(6),
              border: pw.Border.all(color: PdfColor.fromHex('#A7F3D0')),
            ),
            child: pw.Column(
              children: [
                _pdfSummaryRow('Order Subtotal', 'NPR ${_num(order['subtotal_npr']).toStringAsFixed(2)}'),
                _pdfSummaryRow('Delivery Charge', 'NPR ${_num(order['delivery_charge_npr']).toStringAsFixed(2)}'),
                if (_num(order['discount_npr']) > 0)
                  _pdfSummaryRow('Discount', '- NPR ${_num(order['discount_npr']).toStringAsFixed(2)}'),
                pw.Divider(color: PdfColor.fromHex('#6EE7B7')),
                _pdfSummaryRow(
                  'Grand Total',
                  'NPR ${_num(order['total_npr']).toStringAsFixed(2)}',
                  bold: true,
                ),
              ],
            ),
          ),
          pw.SizedBox(height: 12),
          pw.Container(
            padding: const pw.EdgeInsets.symmetric(horizontal: 12, vertical: 8),
            decoration: pw.BoxDecoration(
              border: pw.Border.all(color: PdfColors.grey300),
              borderRadius: pw.BorderRadius.circular(6),
            ),
            child: pw.Row(
              mainAxisAlignment: pw.MainAxisAlignment.spaceBetween,
              children: [
                pw.Column(
                  crossAxisAlignment: pw.CrossAxisAlignment.start,
                  children: [
                    pw.Text('VERIFICATION BARCODE', style: pw.TextStyle(fontSize: 8, fontWeight: pw.FontWeight.bold, color: PdfColors.grey700)),
                    pw.SizedBox(height: 2),
                    pw.Text(orderNo, style: pw.TextStyle(fontSize: 10, fontWeight: pw.FontWeight.bold)),
                  ],
                ),
                pw.BarcodeWidget(
                  barcode: pw.Barcode.code128(),
                  data: orderNo,
                  width: 170,
                  height: 38,
                  drawText: false,
                ),
              ],
            ),
          ),
          pw.SizedBox(height: 14),
          pw.Center(
            child: pw.Text(
              'Computer-generated TRUNK Platform invoice. Thank you for supporting Made in Nepal!',
              style: const pw.TextStyle(fontSize: 8, color: PdfColors.grey600),
            ),
          ),
        ],
      ),
    );

    return pdf.save();
  }

  pw.Widget _pdfSummaryRow(String label, String value, {bool bold = false}) {
    final style = bold
        ? pw.TextStyle(fontSize: 11, fontWeight: pw.FontWeight.bold)
        : const pw.TextStyle(fontSize: 9.5);
    return pw.Padding(
      padding: const pw.EdgeInsets.symmetric(vertical: 2),
      child: pw.Row(
        mainAxisAlignment: pw.MainAxisAlignment.spaceBetween,
        children: [
          pw.Text(label, style: style),
          pw.Text(value, style: style),
        ],
      ),
    );
  }

  Future<void> _downloadOrSharePdf() async {
    if (_data == null || _exporting) return;
    setState(() => _exporting = true);
    try {
      final bytes = await _buildPdfBytes();
      final order = (_data!['order'] as Map<String, dynamic>?) ?? {};
      final orderNo = (order['order_number'] ?? 'order_${widget.orderId}').toString().replaceAll(RegExp(r'[^A-Za-z0-9_-]'), '_');
      await Printing.sharePdf(bytes: bytes, filename: 'TRUNK_Invoice_$orderNo.pdf');
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text('Could not export PDF: $e'), backgroundColor: AppColors.danger),
        );
      }
    } finally {
      if (mounted) setState(() => _exporting = false);
    }
  }

  Future<void> _printPdf() async {
    if (_data == null || _exporting) return;
    setState(() => _exporting = true);
    try {
      final bytes = await _buildPdfBytes();
      await Printing.layoutPdf(onLayout: (_) async => bytes);
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text('Print unavailable: $e'), backgroundColor: AppColors.danger),
        );
      }
    } finally {
      if (mounted) setState(() => _exporting = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final platform = (_data?['platform'] as Map<String, dynamic>?) ?? {};
    final order = (_data?['order'] as Map<String, dynamic>?) ?? {};
    final invoices = (_data?['invoices'] as List<dynamic>? ?? [])
        .whereType<Map<String, dynamic>>()
        .toList();

    return Scaffold(
      appBar: AppBar(
        title: const Text('TRUNK Invoice'),
        actions: [
          if (_data != null) ...[
            IconButton(
              tooltip: 'Print Invoice',
              onPressed: _exporting ? null : _printPdf,
              icon: const Icon(Icons.print_outlined),
            ),
            IconButton(
              tooltip: 'Download / Share PDF',
              onPressed: _exporting ? null : _downloadOrSharePdf,
              icon: const Icon(Icons.download_outlined),
            ),
          ],
        ],
      ),
      body: _loading
          ? const LoadingIndicator(message: 'Loading TRUNK invoice...')
          : _error != null
              ? ErrorState(message: _error!, onRetry: _load)
              : ListView(
                  padding: const EdgeInsets.all(AppSizes.md),
                  children: [
                    Container(
                      padding: const EdgeInsets.all(AppSizes.md),
                      decoration: BoxDecoration(
                        gradient: const LinearGradient(
                          colors: [AppColors.primary, Color(0xFF0A473B)],
                          begin: Alignment.topLeft,
                          end: Alignment.bottomRight,
                        ),
                        borderRadius: BorderRadius.circular(AppSizes.radiusMd),
                      ),
                      child: Row(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Container(
                            padding: const EdgeInsets.all(10),
                            decoration: BoxDecoration(
                              color: Colors.white.withOpacity(0.16),
                              borderRadius: BorderRadius.circular(12),
                            ),
                            child: const Icon(Icons.receipt_long, color: Colors.white, size: 28),
                          ),
                          const SizedBox(width: 12),
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(
                                  (platform['name'] ?? 'TRUNK Platform').toString(),
                                  style: const TextStyle(
                                    color: Colors.white,
                                    fontSize: 18,
                                    fontWeight: FontWeight.w800,
                                  ),
                                ),
                                const SizedBox(height: 2),
                                Text(
                                  (platform['tagline'] ?? 'Made in Nepal • Official Tax Invoice').toString(),
                                  style: TextStyle(
                                    color: Colors.white.withOpacity(0.88),
                                    fontSize: 12,
                                  ),
                                ),
                                const SizedBox(height: 8),
                                Text(
                                  'Order #${order['order_number'] ?? widget.orderId}',
                                  style: const TextStyle(
                                    color: Colors.white,
                                    fontWeight: FontWeight.w700,
                                    fontSize: 14,
                                  ),
                                ),
                              ],
                            ),
                          ),
                        ],
                      ),
                    ),
                    const SizedBox(height: AppSizes.md),
                    Builder(
                      builder: (_) {
                        final orderNo = (order['order_number'] ?? 'TRK-${widget.orderId}').toString();
                        final svg = Barcode.code128().toSvg(orderNo, width: 240, height: 52, drawText: false);
                        return Container(
                          padding: const EdgeInsets.all(AppSizes.md),
                          decoration: BoxDecoration(
                            color: AppColors.surface,
                            borderRadius: BorderRadius.circular(AppSizes.radiusMd),
                            border: Border.all(color: AppColors.border),
                          ),
                          child: Column(
                            children: [
                              Row(
                                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                                children: [
                                  const Text('INVOICE VERIFICATION BARCODE', style: TextStyle(fontSize: 10, fontWeight: FontWeight.w700, color: AppColors.textMuted)),
                                  Text(orderNo, style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w700)),
                                ],
                              ),
                              const SizedBox(height: 8),
                              SvgPicture.string(svg, height: 48),
                            ],
                          ),
                        );
                      },
                    ),
                    const SizedBox(height: AppSizes.md),
                    Container(
                      padding: const EdgeInsets.all(AppSizes.md),
                      decoration: BoxDecoration(
                        color: AppColors.surface,
                        borderRadius: BorderRadius.circular(AppSizes.radiusMd),
                        border: Border.all(color: AppColors.border),
                      ),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          const Text(
                            'Billed & Shipped To',
                            style: TextStyle(fontSize: 12, fontWeight: FontWeight.w700, color: AppColors.textMuted),
                          ),
                          const SizedBox(height: 6),
                          Text(
                            (order['ship_name'] ?? '').toString(),
                            style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w700),
                          ),
                          if ((order['ship_phone'] ?? '').toString().isNotEmpty) ...[
                            const SizedBox(height: 2),
                            Text('Phone: ${order['ship_phone']}', style: const TextStyle(color: AppColors.textSecondary, fontSize: 13)),
                          ],
                          const SizedBox(height: 2),
                          Text(
                            [order['ship_address'], order['ship_city'], order['ship_district']]
                                .where((e) => e != null && e.toString().trim().isNotEmpty)
                                .join(', '),
                            style: const TextStyle(color: AppColors.textSecondary, fontSize: 13),
                          ),
                        ],
                      ),
                    ),
                    const SizedBox(height: AppSizes.md),
                    ...invoices.map((inv) {
                      final isVat = inv['is_vat'] == true;
                      final panNo = (inv['pan_no'] ?? '').toString();
                      final vatNo = (inv['vat_no'] ?? '').toString();
                      final items = (inv['items'] as List<dynamic>? ?? [])
                          .whereType<Map<String, dynamic>>()
                          .toList();

                      return Container(
                        margin: const EdgeInsets.only(bottom: AppSizes.md),
                        decoration: BoxDecoration(
                          color: AppColors.surface,
                          borderRadius: BorderRadius.circular(AppSizes.radiusMd),
                          border: Border.all(color: AppColors.border),
                        ),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Container(
                              width: double.infinity,
                              padding: const EdgeInsets.all(AppSizes.md),
                              decoration: const BoxDecoration(
                                color: AppColors.background,
                                borderRadius: BorderRadius.vertical(top: Radius.circular(AppSizes.radiusMd)),
                              ),
                              child: Row(
                                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                                children: [
                                  Expanded(
                                    child: Column(
                                      crossAxisAlignment: CrossAxisAlignment.start,
                                      children: [
                                        Text(
                                          (inv['seller_name'] ?? 'TRUNK Seller').toString(),
                                          style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 14),
                                        ),
                                        const SizedBox(height: 2),
                                        Text(
                                          isVat
                                              ? 'VAT Reg: ${vatNo.isNotEmpty ? vatNo : panNo}'
                                              : (panNo.isNotEmpty ? 'PAN: $panNo' : 'Seller Invoice'),
                                          style: const TextStyle(fontSize: 12, color: AppColors.textMuted),
                                        ),
                                      ],
                                    ),
                                  ),
                                  Container(
                                    padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                                    decoration: BoxDecoration(
                                      color: AppColors.primary.withOpacity(0.1),
                                      borderRadius: BorderRadius.circular(8),
                                    ),
                                    child: Text(
                                      (inv['invoice_no'] ?? '').toString(),
                                      style: const TextStyle(
                                        fontSize: 11,
                                        fontWeight: FontWeight.w700,
                                        color: AppColors.primary,
                                      ),
                                    ),
                                  ),
                                ],
                              ),
                            ),
                            Padding(
                              padding: const EdgeInsets.all(AppSizes.md),
                              child: Column(
                                children: [
                                  ...items.map((it) {
                                    final variant = (it['variant_label'] ?? '').toString();
                                    return Padding(
                                      padding: const EdgeInsets.only(bottom: 10),
                                      child: Row(
                                        crossAxisAlignment: CrossAxisAlignment.start,
                                        children: [
                                          Expanded(
                                            child: Column(
                                              crossAxisAlignment: CrossAxisAlignment.start,
                                              children: [
                                                Text(
                                                  (it['product_name'] ?? '').toString(),
                                                  style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 13),
                                                ),
                                                if (variant.isNotEmpty)
                                                  Text(variant, style: const TextStyle(fontSize: 11, color: AppColors.textMuted)),
                                                Text(
                                                  'Qty: ${_int(it['quantity'])} × ${Formatters.formatPrice(_num(it['unit_price']))}',
                                                  style: const TextStyle(fontSize: 12, color: AppColors.textMuted),
                                                ),
                                              ],
                                            ),
                                          ),
                                          Text(
                                            Formatters.formatPrice(_num(it['line_total'])),
                                            style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13),
                                          ),
                                        ],
                                      ),
                                    );
                                  }),
                                  const Divider(height: 16),
                                  if (isVat) ...[
                                    _row('Taxable Amount', Formatters.formatPrice(_num(inv['taxable_total']))),
                                    _row('VAT (13%)', Formatters.formatPrice(_num(inv['vat_total']))),
                                  ],
                                  _row('Seller Total', Formatters.formatPrice(_num(inv['grand_total'])), bold: true),
                                ],
                              ),
                            ),
                          ],
                        ),
                      );
                    }),
                    Container(
                      padding: const EdgeInsets.all(AppSizes.md),
                      decoration: BoxDecoration(
                        color: AppColors.surface,
                        borderRadius: BorderRadius.circular(AppSizes.radiusMd),
                        border: Border.all(color: AppColors.border),
                      ),
                      child: Column(
                        children: [
                          _row('Subtotal', Formatters.formatPrice(_num(order['subtotal_npr']))),
                          _row('Delivery Charge', Formatters.formatPrice(_num(order['delivery_charge_npr']))),
                          if (_num(order['discount_npr']) > 0)
                            _row('Discount', '- ${Formatters.formatPrice(_num(order['discount_npr']))}'),
                          const Divider(height: 18),
                          _row('Grand Total', Formatters.formatPrice(_num(order['total_npr'])), bold: true),
                        ],
                      ),
                    ),
                    const SizedBox(height: AppSizes.lg),
                    FilledButton.icon(
                      onPressed: _exporting ? null : _downloadOrSharePdf,
                      icon: _exporting
                          ? const SizedBox(
                              width: 18,
                              height: 18,
                              child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white),
                            )
                          : const Icon(Icons.picture_as_pdf_outlined),
                      label: Text(_exporting ? 'Generating PDF...' : 'Download / Share PDF Invoice'),
                    ),
                    const SizedBox(height: AppSizes.xl),
                  ],
                ),
    );
  }

  Widget _row(String label, String value, {bool bold = false}) {
    final style = TextStyle(
      fontSize: bold ? 15 : 13,
      fontWeight: bold ? FontWeight.w800 : FontWeight.w500,
      color: bold ? AppColors.textPrimary : AppColors.textSecondary,
    );
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 3),
      child: Row(
        mainAxisAlignment: MainAxisAlignment.spaceBetween,
        children: [
          Text(label, style: style),
          Text(value, style: style),
        ],
      ),
    );
  }
}
