import 'package:go_router/go_router.dart';
import '../../features/auth/presentation/providers/auth_provider.dart';
import '../../features/auth/presentation/screens/forgot_password_screen.dart';
import '../../features/auth/presentation/screens/login_screen.dart';
import '../../features/auth/presentation/screens/onboarding_screen.dart';
import '../../features/auth/presentation/screens/otp_screen.dart';
import '../../features/auth/presentation/screens/register_screen.dart';
import '../../features/auth/presentation/screens/set_password_screen.dart';
import '../../features/auth/presentation/screens/splash_screen.dart';
import '../../features/cart/presentation/screens/cart_screen.dart';
import '../../features/checkout/presentation/screens/checkout_screen.dart';
import '../../features/checkout/presentation/screens/order_success_screen.dart';
import '../../features/home/presentation/screens/home_screen.dart';
import '../../features/notifications/presentation/screens/notifications_screen.dart';
import '../../features/orders/presentation/screens/invoice_viewer_screen.dart';
import '../../features/orders/presentation/screens/order_detail_screen.dart';
import '../../features/orders/presentation/screens/orders_screen.dart';
import '../../features/orders/presentation/screens/pay_order_screen.dart';
import '../../features/orders/presentation/screens/write_review_screen.dart';
import '../../features/products/presentation/screens/campaign_detail_screen.dart';
import '../../features/products/presentation/screens/product_detail_screen.dart';
import '../../features/products/presentation/screens/search_screen.dart';
import '../../features/products/presentation/screens/seller_chat_screen.dart';
import '../../features/products/presentation/screens/seller_store_screen.dart';
import '../../features/products/presentation/screens/shop_screen.dart';
import '../../features/profile/presentation/screens/address_book_screen.dart';
import '../../features/profile/presentation/screens/change_password_screen.dart';
import '../../features/profile/presentation/screens/edit_profile_screen.dart';
import '../../features/profile/presentation/screens/profile_screen.dart';
import '../../features/profile/presentation/screens/rewards_vouchers_screen.dart';
import '../../features/settings/about_screen.dart';
import '../../features/wishlist/presentation/screens/wishlist_screen.dart';
import '../../shared/widgets/placeholder_screen.dart';

class AppRouter {
  static GoRouter createRouter(AuthProvider authProvider) {
    return GoRouter(
      initialLocation: '/splash',
      refreshListenable: authProvider,
      redirect: (context, state) {
        final loc = state.matchedLocation;
        final status = authProvider.status;
        final role = authProvider.role;

        if (status == AuthStatus.initial) {
          return loc == '/splash' ? null : '/splash';
        }

        final isPublicAuth = loc == '/login' ||
            loc == '/register' ||
            loc == '/otp' ||
            loc == '/forgot-password' ||
            loc == '/set-password' ||
            loc == '/seller/login' ||
            loc == '/admin/login';

        if (loc == '/onboarding') {
          final isPreview = state.uri.queryParameters['preview'] == '1';
          if (isPreview) return null;
          return authProvider.onboardingSeen ? '/' : null;
        }

        if (loc == '/splash') {
          if (!authProvider.onboardingSeen) return '/onboarding';
          if (status == AuthStatus.authenticated) {
            if (role == 'seller') return '/seller';
            if (role == 'admin') return '/admin';
          }
          return '/';
        }

        final isProtectedCustomer = loc == '/cart' ||
            loc == '/checkout' ||
            loc == '/orders' ||
            loc.startsWith('/order/') ||
            loc == '/profile' ||
            loc == '/wishlist' ||
            loc == '/addresses' ||
            loc == '/notifications';

        if (status == AuthStatus.unauthenticated) {
          if (loc.startsWith('/seller') && loc != '/seller/login') {
            return '/seller/login';
          }
          if (loc.startsWith('/admin') && loc != '/admin/login') {
            return '/admin/login';
          }
          if (isProtectedCustomer) {
            return '/login';
          }
          return null;
        }

        // Authenticated
        if (loc.startsWith('/seller') && loc != '/seller/login' && role != 'seller') {
          return '/seller/login';
        }
        if (loc.startsWith('/admin') && loc != '/admin/login' && role != 'admin') {
          return '/admin/login';
        }
        if (isPublicAuth) {
          if (role == 'seller') return '/seller';
          if (role == 'admin') return '/admin';
          return '/';
        }
        return null;
      },
      routes: [
        GoRoute(path: '/splash', builder: (_, __) => const SplashScreen()),
        GoRoute(path: '/onboarding', builder: (_, __) => const OnboardingScreen()),
        GoRoute(path: '/login', builder: (_, __) => const LoginScreen()),
        GoRoute(path: '/register', builder: (_, __) => const RegisterScreen()),
        GoRoute(
          path: '/otp',
          builder: (_, state) => OtpScreen(
            email: state.uri.queryParameters['email'] ?? '',
            purpose: state.uri.queryParameters['purpose'] ?? 'email_verify',
          ),
        ),
        GoRoute(path: '/forgot-password', builder: (_, __) => const ForgotPasswordScreen()),
        GoRoute(
          path: '/set-password',
          builder: (_, state) => SetPasswordScreen(
            email: state.uri.queryParameters['email'] ?? '',
            otp: state.uri.queryParameters['otp'] ?? '',
            verificationToken: state.uri.queryParameters['token'],
            purpose: state.uri.queryParameters['purpose'] ?? 'password_reset',
          ),
        ),

        // Customer storefront & account
        GoRoute(path: '/', builder: (_, __) => const HomeScreen()),
        GoRoute(path: '/search', builder: (_, __) => const SearchScreen()),
        GoRoute(
          path: '/shop',
          builder: (_, state) => ShopScreen(
            initialCategory: state.uri.queryParameters['category'],
            initialQuery: state.uri.queryParameters['q'],
          ),
        ),
        GoRoute(
          path: '/product/:slug',
          builder: (_, state) => ProductDetailScreen(
            slug: state.pathParameters['slug'] ?? '',
          ),
        ),
        GoRoute(
          path: '/campaign/:slug',
          builder: (_, state) => CampaignDetailScreen(
            slug: state.pathParameters['slug'] ?? '',
          ),
        ),
        GoRoute(
          path: '/seller-store/:id',
          builder: (_, state) => SellerStoreScreen(
            vendorId: int.tryParse(state.pathParameters['id'] ?? '') ?? 0,
          ),
        ),
        GoRoute(
          path: '/seller-store/:id/chat',
          builder: (_, state) => SellerChatScreen(
            vendorId: int.tryParse(state.pathParameters['id'] ?? '') ?? 0,
            productId: int.tryParse(state.uri.queryParameters['product_id'] ?? ''),
          ),
        ),
        GoRoute(path: '/cart', builder: (_, __) => const CartScreen()),
        GoRoute(path: '/checkout', builder: (_, __) => const CheckoutScreen()),
        GoRoute(
          path: '/order-success',
          builder: (_, state) => OrderSuccessScreen(
            orderId: int.tryParse(state.uri.queryParameters['orderId'] ?? '') ?? 0,
            orderNo: state.uri.queryParameters['orderNo'] ?? '',
            total: double.tryParse(state.uri.queryParameters['total'] ?? '') ?? 0.0,
            paymentType: state.uri.queryParameters['paymentType'] ?? 'cod',
          ),
        ),
        GoRoute(path: '/orders', builder: (_, __) => const OrdersScreen()),
        GoRoute(
          path: '/order/:id',
          builder: (_, state) => OrderDetailScreen(
            orderId: int.tryParse(state.pathParameters['id'] ?? '') ?? 0,
          ),
        ),
        GoRoute(
          path: '/order/:id/invoice',
          builder: (_, state) => InvoiceViewerScreen(
            orderId: int.tryParse(state.pathParameters['id'] ?? '') ?? 0,
          ),
        ),
        GoRoute(
          path: '/order/:id/pay',
          builder: (_, state) => PayOrderScreen(
            orderId: int.tryParse(state.pathParameters['id'] ?? '') ?? 0,
            orderNo: state.uri.queryParameters['orderNo'],
            totalNpr: double.tryParse(state.uri.queryParameters['total'] ?? ''),
          ),
        ),
        GoRoute(
          path: '/review/:productId',
          builder: (_, state) => WriteReviewScreen(
            productId: int.tryParse(state.pathParameters['productId'] ?? '') ?? 0,
            productName: state.uri.queryParameters['name'],
            orderId: int.tryParse(state.uri.queryParameters['orderId'] ?? ''),
          ),
        ),
        GoRoute(path: '/profile', builder: (_, __) => const ProfileScreen()),
        GoRoute(path: '/rewards', builder: (_, __) => const RewardsVouchersScreen()),
        GoRoute(path: '/profile/edit', builder: (_, __) => const EditProfileScreen()),
        GoRoute(path: '/profile/change-password', builder: (_, __) => const ChangePasswordScreen()),
        GoRoute(path: '/addresses', builder: (_, __) => const AddressBookScreen()),
        GoRoute(path: '/wishlist', builder: (_, __) => const WishlistScreen()),
        GoRoute(path: '/notifications', builder: (_, __) => const NotificationsScreen()),
        GoRoute(path: '/about', builder: (_, __) => const AboutScreen()),

        // Seller
        GoRoute(path: '/seller/login', builder: (_, __) => const PlaceholderScreen(title: 'Seller Login')),
        GoRoute(path: '/seller', builder: (_, __) => const PlaceholderScreen(title: 'Seller Dashboard')),
        GoRoute(path: '/seller/products', builder: (_, __) => const PlaceholderScreen(title: 'Seller Products')),
        GoRoute(path: '/seller/products/new', builder: (_, __) => const PlaceholderScreen(title: 'Add Product')),
        GoRoute(
          path: '/seller/products/:id/edit',
          builder: (_, state) => PlaceholderScreen(
            title: 'Edit Product',
            subtitle: '#${state.pathParameters['id']}',
          ),
        ),
        GoRoute(path: '/seller/inventory', builder: (_, __) => const PlaceholderScreen(title: 'Seller Inventory')),
        GoRoute(path: '/seller/orders', builder: (_, __) => const PlaceholderScreen(title: 'Seller Orders')),
        GoRoute(path: '/seller/earnings', builder: (_, __) => const PlaceholderScreen(title: 'Seller Earnings')),
        GoRoute(path: '/seller/settlements', builder: (_, __) => const PlaceholderScreen(title: 'Seller Settlements')),
        GoRoute(
          path: '/seller/settlements/:id',
          builder: (_, state) => PlaceholderScreen(
            title: 'Settlement Detail',
            subtitle: '#${state.pathParameters['id']}',
          ),
        ),
        GoRoute(path: '/seller/profile', builder: (_, __) => const PlaceholderScreen(title: 'Seller Profile')),

        // Admin
        GoRoute(path: '/admin/login', builder: (_, __) => const PlaceholderScreen(title: 'Admin Login')),
        GoRoute(path: '/admin', builder: (_, __) => const PlaceholderScreen(title: 'Admin Dashboard')),
        GoRoute(path: '/admin/sellers', builder: (_, __) => const PlaceholderScreen(title: 'Admin Sellers')),
        GoRoute(
          path: '/admin/sellers/:id',
          builder: (_, state) => PlaceholderScreen(
            title: 'Seller Detail',
            subtitle: '#${state.pathParameters['id']}',
          ),
        ),
        GoRoute(path: '/admin/products', builder: (_, __) => const PlaceholderScreen(title: 'Admin Products')),
        GoRoute(
          path: '/admin/products/:id',
          builder: (_, state) => PlaceholderScreen(
            title: 'Admin Product Detail',
            subtitle: '#${state.pathParameters['id']}',
          ),
        ),
        GoRoute(path: '/admin/kyc', builder: (_, __) => const PlaceholderScreen(title: 'Admin KYC')),
        GoRoute(
          path: '/admin/kyc/:id',
          builder: (_, state) => PlaceholderScreen(
            title: 'KYC Detail',
            subtitle: '#${state.pathParameters['id']}',
          ),
        ),
        GoRoute(path: '/admin/settlements', builder: (_, __) => const PlaceholderScreen(title: 'Admin Settlements')),
        GoRoute(path: '/admin/settlements/new', builder: (_, __) => const PlaceholderScreen(title: 'Create Settlement')),
        GoRoute(
          path: '/admin/settlements/:id',
          builder: (_, state) => PlaceholderScreen(
            title: 'Admin Settlement Detail',
            subtitle: '#${state.pathParameters['id']}',
          ),
        ),
        GoRoute(path: '/admin/campaigns', builder: (_, __) => const PlaceholderScreen(title: 'Admin Campaigns')),
        GoRoute(
          path: '/admin/campaigns/:id',
          builder: (_, state) => PlaceholderScreen(
            title: 'Admin Campaign Detail',
            subtitle: '#${state.pathParameters['id']}',
          ),
        ),
        GoRoute(path: '/admin/customers', builder: (_, __) => const PlaceholderScreen(title: 'Admin Customers')),
        GoRoute(
          path: '/admin/customers/:id',
          builder: (_, state) => PlaceholderScreen(
            title: 'Customer Detail',
            subtitle: '#${state.pathParameters['id']}',
          ),
        ),
        GoRoute(path: '/admin/reviews', builder: (_, __) => const PlaceholderScreen(title: 'Admin Reviews')),
        GoRoute(path: '/admin/categories', builder: (_, __) => const PlaceholderScreen(title: 'Admin Categories')),
        GoRoute(path: '/admin/notifications', builder: (_, __) => const PlaceholderScreen(title: 'Admin Notifications')),
      ],
    );
  }
}
