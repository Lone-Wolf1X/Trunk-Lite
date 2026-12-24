import 'package:flutter_test/flutter_test.dart';
import 'package:provider/provider.dart';
import 'package:trunk_seller/app.dart';
import 'package:trunk_seller/features/seller/data/seller_models.dart';
import 'package:trunk_seller/features/seller/presentation/providers/seller_provider.dart';

void main() {
  testWidgets('TrunkSellerApp boots cleanly with SellerProvider', (WidgetTester tester) async {
    await tester.pumpWidget(
      ChangeNotifierProvider<SellerProvider>(
        create: (_) => SellerProvider(),
        child: const TrunkSellerApp(),
      ),
    );
    expect(find.text('Trunk Seller'), findsOneWidget);
  });

  test('Seller models parse API JSON cleanly', () {
    final prod = SellerProduct.fromJson({
      'product_id': 91,
      'name': 'Seller Gift Box',
      'slug': 'seller-gift-box',
      'category_id': 1,
      'price_npr': 1200,
      'stock_qty': 15,
      'approval_status': 'pending',
    });
    expect(prod.productId, 91);
    expect(prod.approvalStatus, 'pending');

    final ord = SellerOrder.fromJson({
      'order_id': 12,
      'order_no': 'TRK-2026-000012',
      'total_npr': 2400,
      'order_status': 'confirmed',
      'items': [
        {
          'order_item_id': 1,
          'product_id': 91,
          'product_name': 'Seller Gift Box',
          'quantity': 2,
          'unit_price_npr': 1200,
          'line_total_npr': 2400,
          'seller_earning_npr': 2160,
        },
      ],
    });
    expect(ord.orderNo, 'TRK-2026-000012');
    expect(ord.items.length, 1);

    final stl = SellerSettlement.fromJson({
      'settlement_id': 3,
      'settlement_no': 'STL-2026-0003',
      'amount_npr': 2000,
      'medium': 'esewa',
      'status': 'processing',
    });
    expect(stl.settlementNo, 'STL-2026-0003');

    final dash = SellerDashboard.fromJson({
      'data': {
        'kpis': {'pending_balance_npr': 5000, 'total_earnings_npr': 12000, 'total_orders': 8, 'active_products': 5, 'pending_products': 1, 'avg_rating': 4.8},
        'charts': {'sales_last_30_days': [], 'product_status': []},
        'recent_settlements': [],
      },
    });
    expect(dash.kpis.pendingBalanceNpr, 5000);
  });
}
