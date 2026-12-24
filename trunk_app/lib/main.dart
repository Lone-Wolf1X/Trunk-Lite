import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:provider/provider.dart';
import 'app.dart';
import 'features/auth/presentation/providers/auth_provider.dart';
import 'features/cart/presentation/providers/cart_provider.dart';
import 'features/home/presentation/providers/home_provider.dart';
import 'features/orders/presentation/providers/orders_provider.dart';
import 'features/products/presentation/providers/campaign_provider.dart';
import 'features/products/presentation/providers/product_detail_provider.dart';
import 'features/products/presentation/providers/products_provider.dart';
import 'features/profile/presentation/providers/profile_provider.dart';
import 'features/wishlist/presentation/providers/wishlist_provider.dart';

void main() {
  WidgetsFlutterBinding.ensureInitialized();
  SystemChrome.setSystemUIOverlayStyle(
    const SystemUiOverlayStyle(
      statusBarColor: Colors.transparent,
      statusBarIconBrightness: Brightness.dark,
    ),
  );

  runApp(
    MultiProvider(
      providers: [
        ChangeNotifierProvider<AuthProvider>(create: (_) => AuthProvider()),
        ChangeNotifierProvider<HomeProvider>(create: (_) => HomeProvider()),
        ChangeNotifierProvider<ProductsProvider>(create: (_) => ProductsProvider()),
        ChangeNotifierProvider<ProductDetailProvider>(create: (_) => ProductDetailProvider()),
        ChangeNotifierProvider<CampaignProvider>(create: (_) => CampaignProvider()),
        ChangeNotifierProvider<CartProvider>(create: (_) => CartProvider()),
        ChangeNotifierProvider<OrdersProvider>(create: (_) => OrdersProvider()),
        ChangeNotifierProvider<ProfileProvider>(create: (_) => ProfileProvider()),
        ChangeNotifierProvider<WishlistProvider>(create: (_) => WishlistProvider()),
      ],
      child: const TrunkApp(),
    ),
  );
}
