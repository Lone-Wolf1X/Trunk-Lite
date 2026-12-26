import 'package:go_router/go_router.dart';
import '../../features/seller/presentation/providers/seller_provider.dart';
import '../../features/seller/presentation/screens/about_screen.dart';
import '../../features/seller/presentation/screens/product_form_screen.dart';
import '../../features/seller/presentation/screens/seller_chats_screen.dart';
import '../../features/seller/presentation/screens/seller_csv_upload_screen.dart';
import '../../features/seller/presentation/screens/seller_dashboard_screen.dart';
import '../../features/seller/presentation/screens/seller_earnings_screen.dart';
import '../../features/seller/presentation/screens/seller_inventory_alerts_screen.dart';
import '../../features/seller/presentation/screens/seller_inventory_screen.dart';
import '../../features/seller/presentation/screens/seller_invoice_screen.dart';
import '../../features/seller/presentation/screens/seller_login_screen.dart';
import '../../features/seller/presentation/screens/seller_notifications_screen.dart';
import '../../features/seller/presentation/screens/seller_order_detail_screen.dart';
import '../../features/seller/presentation/screens/seller_orders_screen.dart';
import '../../features/seller/presentation/screens/seller_products_screen.dart';
import '../../features/seller/presentation/screens/seller_profile_screen.dart';
import '../../features/seller/presentation/screens/seller_reviews_screen.dart';
import '../../features/seller/presentation/screens/seller_settlement_detail_screen.dart';
import '../../features/seller/presentation/screens/seller_settlements_screen.dart';

class AppRouter {
  static GoRouter createRouter(SellerProvider sellerProvider) {
    return GoRouter(
      initialLocation: '/login',
      refreshListenable: sellerProvider,
      redirect: (_, state) {
        final loc = state.matchedLocation;
        final isAuth = sellerProvider.isAuthenticated;

        if (!isAuth && loc != '/login') {
          return '/login';
        }
        if (isAuth && loc == '/login') {
          return '/seller';
        }
        return null;
      },
      routes: [
        GoRoute(path: '/login', builder: (_, __) => const SellerLoginScreen()),
        GoRoute(path: '/seller', builder: (_, __) => const SellerDashboardScreen()),
        GoRoute(path: '/seller/products', builder: (_, __) => const SellerProductsScreen()),
        GoRoute(path: '/seller/products/bulk-csv', builder: (_, __) => const SellerCsvUploadScreen()),
        GoRoute(path: '/seller/products/new', builder: (_, __) => const ProductFormScreen()),
        GoRoute(
          path: '/seller/products/:id/edit',
          builder: (_, state) => ProductFormScreen(
            productId: int.tryParse(state.pathParameters['id'] ?? ''),
          ),
        ),
        GoRoute(path: '/seller/inventory', builder: (_, __) => const SellerInventoryScreen()),
        GoRoute(path: '/seller/inventory/alerts', builder: (_, __) => const SellerInventoryAlertsScreen()),
        GoRoute(path: '/seller/orders', builder: (_, __) => const SellerOrdersScreen()),
        GoRoute(
          path: '/seller/orders/:id',
          builder: (_, state) => SellerOrderDetailScreen(
            orderId: int.tryParse(state.pathParameters['id'] ?? '') ?? 0,
          ),
        ),
        GoRoute(
          path: '/seller/orders/:id/invoice',
          builder: (_, state) => SellerInvoiceScreen(
            orderId: int.tryParse(state.pathParameters['id'] ?? '') ?? 0,
          ),
        ),
        GoRoute(path: '/seller/earnings', builder: (_, __) => const SellerEarningsScreen()),
        GoRoute(path: '/seller/settlements', builder: (_, __) => const SellerSettlementsScreen()),
        GoRoute(
          path: '/seller/settlements/:id',
          builder: (_, state) => SellerSettlementDetailScreen(
            settlementId: int.tryParse(state.pathParameters['id'] ?? '') ?? 0,
          ),
        ),
        GoRoute(path: '/seller/reviews', builder: (_, __) => const SellerReviewsScreen()),
        GoRoute(path: '/seller/chats', builder: (_, __) => const SellerChatsScreen()),
        GoRoute(path: '/seller/profile', builder: (_, __) => const SellerProfileScreen()),
        GoRoute(path: '/seller/notifications', builder: (_, __) => const SellerNotificationsScreen()),
        GoRoute(path: '/about', builder: (_, __) => const SellerAboutScreen()),
      ],
    );
  }
}
