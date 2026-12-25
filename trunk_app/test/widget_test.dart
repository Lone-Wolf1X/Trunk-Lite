import 'package:flutter_test/flutter_test.dart';
import 'package:provider/provider.dart';
import 'package:trunk_app/app.dart';
import 'package:trunk_app/core/services/app_update_service.dart';
import 'package:trunk_app/core/theme/theme_provider.dart';
import 'package:trunk_app/features/auth/presentation/providers/auth_provider.dart';
import 'package:trunk_app/features/cart/data/cart_models.dart';
import 'package:trunk_app/features/cart/presentation/providers/cart_provider.dart';
import 'package:trunk_app/features/home/data/home_models.dart';
import 'package:trunk_app/features/home/presentation/providers/home_provider.dart';
import 'package:trunk_app/features/notifications/presentation/providers/notifications_provider.dart';
import 'package:trunk_app/features/orders/data/order_models.dart';
import 'package:trunk_app/features/orders/presentation/providers/orders_provider.dart';
import 'package:trunk_app/features/products/data/product_models.dart';
import 'package:trunk_app/features/products/data/review_models.dart';
import 'package:trunk_app/features/products/presentation/providers/campaign_provider.dart';
import 'package:trunk_app/features/products/presentation/providers/product_detail_provider.dart';
import 'package:trunk_app/features/products/presentation/providers/products_provider.dart';
import 'package:trunk_app/features/profile/presentation/providers/profile_provider.dart';
import 'package:trunk_app/features/wishlist/presentation/providers/wishlist_provider.dart';

void main() {
  testWidgets('TrunkApp boots cleanly with all 4C providers', (WidgetTester tester) async {
    await tester.pumpWidget(
      MultiProvider(
        providers: [
          ChangeNotifierProvider<ThemeProvider>(create: (_) => ThemeProvider()),
          ChangeNotifierProvider<AuthProvider>(create: (_) => AuthProvider()),
          ChangeNotifierProvider<HomeProvider>(create: (_) => HomeProvider()),
          ChangeNotifierProvider<ProductsProvider>(create: (_) => ProductsProvider()),
          ChangeNotifierProvider<ProductDetailProvider>(create: (_) => ProductDetailProvider()),
          ChangeNotifierProvider<CampaignProvider>(create: (_) => CampaignProvider()),
          ChangeNotifierProvider<CartProvider>(create: (_) => CartProvider()),
          ChangeNotifierProvider<OrdersProvider>(create: (_) => OrdersProvider()),
          ChangeNotifierProvider<ProfileProvider>(create: (_) => ProfileProvider()),
          ChangeNotifierProvider<WishlistProvider>(create: (_) => WishlistProvider()),
          ChangeNotifierProvider<NotificationsProvider>(create: (_) => NotificationsProvider()),
        ],
        child: const TrunkApp(),
      ),
    );
    expect(find.text('Your Everything Store'), findsOneWidget);
  });

  test('Product, Cart, Order, and Detail models parse API JSON', () {
    final p = Product.fromJson({
      'id': 10,
      'name': 'Rose Hamper',
      'slug': 'rose-hamper',
      'price_npr': 2000,
      'effective_price': 1600,
      'stock_qty': 12,
    });
    expect(p.productId, 10);

    final cart = Cart.fromJson({
      'cart': {
        'items': [
          {
            'cart_id': 1,
            'product_id': 10,
            'name': 'Rose Hamper',
            'slug': 'rose-hamper',
            'quantity': 2,
            'unit_price': 2000,
            'effective_price': 1600,
            'subtotal': 3200,
            'stock_qty': 12,
          },
        ],
        'summary': {'subtotal': 3200, 'shipping': 0, 'total': 3200, 'item_count': 2},
      },
    });
    expect(cart.items.length, 1);
    expect(cart.summary.total, 3200);

    final order = Order.fromJson({
      'order_id': 5,
      'order_no': 'TRK-2026-000005',
      'total_npr': 3200,
      'order_status': 'pending',
    });
    expect(order.orderNo, 'TRK-2026-000005');

    final detail = ProductDetail.fromJson({
      'data': {
        'product': {'id': 10, 'name': 'Rose Hamper', 'slug': 'rose-hamper', 'price_npr': 2000, 'effective_price': 1600, 'stock_qty': 12},
        'images': [],
        'reviews': [],
        'avg_rating': 0,
        'review_count': 0,
        'related': [],
      },
    });
    expect(detail.product.name, 'Rose Hamper');

    final cat = Category.fromJson({'id': 2, 'name': 'Beauty', 'slug': 'beauty', 'product_count': 10});
    expect(cat.categoryId, 2);

    final rel = AppReleaseInfo.fromJson({
      'data': {
        'latest_version_code': 2,
        'latest_version_name': '1.0.1',
        'update_available': true,
        'force_update': false,
        'apk_url': 'https://nextgeninnovations.com.np/trunk/assets/uploads/apk/trunk-customer-v1.0.1.apk',
        'sha256': 'abc123',
        'file_size_bytes': 24000000,
      },
    });
    expect(rel.latestVersionCode, 2);
    expect(rel.updateAvailable, true);
    expect(rel.sha256, 'abc123');
  });
}
