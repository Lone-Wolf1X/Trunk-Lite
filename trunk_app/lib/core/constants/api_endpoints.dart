import 'dart:io';
import 'package:flutter/foundation.dart';

class ApiEndpoints {
  ApiEndpoints._();

  static const bool _useLocal = bool.fromEnvironment('USE_LOCAL_API', defaultValue: false);

  static String get baseUrl {
    if (_useLocal) {
      if (kIsWeb) return 'http://127.0.0.1:18900/api/v1';
      if (Platform.isAndroid) return 'http://10.0.2.2:18900/api/v1';
      return 'http://127.0.0.1:18900/api/v1';
    }
    return 'https://nextgeninnovations.com.np/trunk/api/v1';
  }

  static String get assetBaseUrl {
    if (_useLocal) {
      if (kIsWeb) return 'http://127.0.0.1:18900';
      if (Platform.isAndroid) return 'http://10.0.2.2:18900';
      return 'http://127.0.0.1:18900';
    }
    return 'https://nextgeninnovations.com.np/trunk';
  }

  // Health & App Releases
  static const String health = '/health';
  static const String appVersion = '/app/version';

  // Customer Auth
  static const String authRegister = '/auth/register';
  static const String authLogin = '/auth/login';
  static const String authGoogle = '/auth/google';
  static const String authOtpSend = '/auth/otp/send';
  static const String authOtpVerify = '/auth/otp/verify';
  static const String authSetPassword = '/auth/set-password';
  static const String authRefresh = '/auth/refresh';
  static const String authMe = '/auth/me';
  static const String authLogout = '/auth/logout';

  // Seller Auth
  static const String sellerAuthLogin = '/seller/auth/login';
  static const String sellerAuthMe = '/seller/auth/me';
  static const String sellerAuthLogout = '/seller/auth/logout';

  // Admin Auth
  static const String adminAuthLogin = '/admin/auth/login';
  static const String adminAuthMe = '/admin/auth/me';
  static const String adminAuthLogout = '/admin/auth/logout';

  // Catalog
  static const String products = '/products';
  static String productDetail(String slug) => '/products/$slug';
  static String productReviews(int id) => '/products/$id/reviews';
  static String productSubmitReview(int id) => '/products/$id/reviews';
  static const String categories = '/categories';
  static String categoryDetail(String slug) => '/categories/$slug';
  static const String campaigns = '/campaigns';
  static String campaignDetail(String slug) => '/campaigns/$slug';
  static const String vouchers = '/vouchers';
  static String voucherCollect(int id) => '/vouchers/$id/collect';
  static const String loyalty = '/loyalty';
  static const String loyaltyCheckin = '/loyalty/checkin';
  static const String loyaltySpin = '/loyalty/spin';
  static String sellerStore(int id) => '/sellers/$id';
  static String sellerChat(int id) => '/sellers/$id/chat';

  // Cart
  static const String cart = '/cart';
  static const String cartAdd = '/cart/add';
  static const String cartUpdate = '/cart/update';
  static String cartRemove(int id) => '/cart/remove/$id';
  static const String cartClear = '/cart/clear';

  // Orders & Payments
  static const String paymentMethods = '/payment-methods';
  static const String orders = '/orders';
  static const String orderCreate = '/orders';
  static String orderDetail(int id) => '/orders/$id';
  static String orderInvoice(int id) => '/orders/$id/invoice';
  static String orderReturn(int id) => '/orders/$id/return';
  static String orderProof(int id) => '/orders/$id/proof';
  static String orderCancel(int id) => '/orders/$id/cancel';
  static const String orderTrack = '/orders/track';

  // Customer
  static const String customerProfile = '/customer/profile';
  static const String customerUpdateProfile = '/customer/profile';
  static const String customerChangePassword = '/customer/change-password';
  static const String customerAddresses = '/customer/addresses';
  static String customerAddress(int id) => '/customer/addresses/$id';

  // Wishlist
  static const String wishlist = '/wishlist';
  static const String wishlistAdd = '/wishlist/add';
  static String wishlistRemove(int id) => '/wishlist/remove/$id';

  // Notifications
  static const String notificationsDevice = '/notifications/device';
  static const String notifications = '/notifications';
  static String notificationRead(int id) => '/notifications/$id/read';
  static const String notificationsReadAll = '/notifications/read-all';

  // Seller
  static const String sellerDashboard = '/seller/dashboard';
  static const String sellerProducts = '/seller/products';
  static String sellerProduct(int id) => '/seller/products/$id';
  static const String sellerInventory = '/seller/inventory';
  static const String sellerRestock = '/seller/inventory/restock';
  static const String sellerOrders = '/seller/orders';
  static String sellerOrderStatus(int id) => '/seller/orders/$id/status';
  static const String sellerEarnings = '/seller/earnings';
  static const String sellerSettlements = '/seller/settlements';
  static String sellerSettlement(int id) => '/seller/settlements/$id';
  static String sellerSettlementConfirm(int id) => '/seller/settlements/$id/confirm';
  static String sellerSettlementDispute(int id) => '/seller/settlements/$id/dispute';
  static const String sellerReviews = '/seller/reviews';
  static String sellerReviewFlag(int id) => '/seller/reviews/$id/flag';
  static const String sellerProfile = '/seller/profile';
  static const String sellerNotifications = '/seller/notifications';
  static String sellerNotificationRead(int id) => '/seller/notifications/$id/read';

  // Admin
  static const String adminDashboard = '/admin/dashboard';
  static const String adminSellers = '/admin/sellers';
  static String adminSeller(int id) => '/admin/sellers/$id';
  static String adminSellerStatus(int id) => '/admin/sellers/$id/status';
  static const String adminKyc = '/admin/kyc';
  static String adminKycVerify(int id) => '/admin/kyc/$id/verify';
  static const String adminProducts = '/admin/products';
  static String adminProductApprove(int id) => '/admin/products/$id/approve';
  static String adminProductReject(int id) => '/admin/products/$id/reject';
  static const String adminSettlements = '/admin/settlements';
  static const String adminSettlementCreate = '/admin/settlements';
  static String adminSettlement(int id) => '/admin/settlements/$id';
  static String adminSettlementStatus(int id) => '/admin/settlements/$id/status';
  static const String adminCampaigns = '/admin/campaigns';
  static const String adminCampaignCreate = '/admin/campaigns';
  static String adminCampaign(int id) => '/admin/campaigns/$id';
  static String adminCampaignDealAdd(int id) => '/admin/campaigns/$id/deals';
  static String adminCampaignDealRemove(int cid, int did) => '/admin/campaigns/$cid/deals/$did';
  static const String adminReviews = '/admin/reviews';
  static String adminReviewApprove(int id) => '/admin/reviews/$id/approve';
  static String adminReviewReject(int id) => '/admin/reviews/$id/reject';
  static const String adminCustomers = '/admin/customers';
  static String adminCustomer(int id) => '/admin/customers/$id';
  static const String adminCategories = '/admin/categories';
  static const String adminCategoryCreate = '/admin/categories';
  static String adminCategory(int id) => '/admin/categories/$id';
  static const String adminNotifications = '/admin/notifications';
  static String adminNotificationRead(int id) => '/admin/notifications/$id/read';
}
