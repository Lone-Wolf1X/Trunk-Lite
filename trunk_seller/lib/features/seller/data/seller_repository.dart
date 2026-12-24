import 'dart:io';
import 'package:dio/dio.dart';
import '../../../core/constants/api_endpoints.dart';
import '../../../core/network/api_client.dart';
import '../../../core/storage/secure_storage.dart';
import 'seller_models.dart';

class SellerRepository {
  final ApiClient _client;

  SellerRepository({ApiClient? client}) : _client = client ?? ApiClient.instance;

  Future<SellerAuthResponse> login(String email, String password) async {
    final res = await _client.post(
      ApiEndpoints.sellerAuthLogin,
      data: {'email': email.trim().toLowerCase(), 'password': password},
    );
    final auth = SellerAuthResponse.fromJson(res.data as Map<String, dynamic>);
    await SecureStorage.saveToken(auth.token);
    if (auth.refreshToken != null) {
      await SecureStorage.saveRefreshToken(auth.refreshToken!);
    }
    await SecureStorage.saveRole('seller');
    await SecureStorage.saveUserId(auth.seller.vendorId);
    return auth;
  }

  Future<SellerUser> getMe() async {
    final res = await _client.get(ApiEndpoints.sellerAuthMe);
    final data = res.data as Map<String, dynamic>;
    return SellerUser.fromJson((data['seller'] as Map<String, dynamic>?) ?? data);
  }

  Future<void> logout() async {
    try {
      await _client.post(ApiEndpoints.sellerAuthLogout);
    } finally {
      await SecureStorage.clearAll();
    }
  }

  Future<SellerDashboard> getDashboard() async {
    final res = await _client.get(ApiEndpoints.sellerDashboard);
    return SellerDashboard.fromJson(res.data as Map<String, dynamic>);
  }

  Future<SellerProductListResponse> getProducts({
    String approvalStatus = 'all',
    String? category,
    String? q,
    int page = 1,
    int perPage = 20,
  }) async {
    final res = await _client.get(
      ApiEndpoints.sellerProducts,
      query: {
        'approval_status': approvalStatus,
        if (category != null && category.isNotEmpty) 'category': category,
        if (q != null && q.isNotEmpty) 'q': q,
        'page': page,
        'per_page': perPage,
      },
    );
    return SellerProductListResponse.fromJson(res.data as Map<String, dynamic>);
  }

  Future<SellerProduct> getProduct(int id) async {
    final res = await _client.get(ApiEndpoints.sellerProduct(id));
    final root = res.data as Map<String, dynamic>;
    final data = (root['data'] as Map<String, dynamic>?) ?? root;
    return SellerProduct.fromJson((data['product'] as Map<String, dynamic>?) ?? data);
  }

  Future<SellerProduct> createProduct(ProductCreateRequest req, {List<File>? images}) async {
    final files = <MapEntry<String, MultipartFile>>[];
    if (images != null) {
      for (int i = 0; i < images.length; i++) {
        files.add(MapEntry('images[$i]', await MultipartFile.fromFile(images[i].path)));
      }
    }
    final res = await _client.postMultipart(
      ApiEndpoints.sellerProducts,
      fields: req.toFields(),
      files: files,
    );
    final data = res.data as Map<String, dynamic>;
    return SellerProduct.fromJson((data['product'] as Map<String, dynamic>?) ?? data);
  }

  Future<SellerProduct> updateProduct(int id, ProductCreateRequest req) async {
    final res = await _client.put(ApiEndpoints.sellerProduct(id), data: req.toFields());
    final data = res.data as Map<String, dynamic>;
    return SellerProduct.fromJson((data['product'] as Map<String, dynamic>?) ?? data);
  }

  Future<void> deleteProduct(int id) async {
    await _client.delete(ApiEndpoints.sellerProduct(id));
  }

  Future<List<InventoryItem>> getInventory({bool lowStock = false}) async {
    final res = await _client.get(
      ApiEndpoints.sellerInventory,
      query: {if (lowStock) 'low_stock': 1},
    );
    final root = res.data as Map<String, dynamic>;
    final data = (root['data'] as Map<String, dynamic>?) ?? root;
    final list = (data['products'] as List<dynamic>?) ?? const [];
    return list.whereType<Map<String, dynamic>>().map(InventoryItem.fromJson).toList();
  }

  Future<InventoryItem> restock(int productId, int quantity, String reason) async {
    final res = await _client.post(
      ApiEndpoints.sellerRestock,
      data: {'product_id': productId, 'quantity': quantity, 'reason': reason},
    );
    final data = res.data as Map<String, dynamic>;
    return InventoryItem.fromJson((data['product'] as Map<String, dynamic>?) ?? data);
  }

  Future<List<SellerOrder>> getOrders({String? status}) async {
    final res = await _client.get(
      ApiEndpoints.sellerOrders,
      query: {if (status != null && status.isNotEmpty) 'status': status},
    );
    final root = res.data as Map<String, dynamic>;
    final data = (root['data'] as Map<String, dynamic>?) ?? root;
    final list = (data['orders'] as List<dynamic>?) ?? const [];
    return list.whereType<Map<String, dynamic>>().map(SellerOrder.fromJson).toList();
  }

  Future<void> updateOrderStatus(
    int orderId, {
    required String status,
    String? courier,
    String? trackingId,
  }) async {
    await _client.put(
      ApiEndpoints.sellerOrderStatus(orderId),
      data: {
        'status': status,
        if (courier != null && courier.isNotEmpty) 'courier': courier,
        if (trackingId != null && trackingId.isNotEmpty) 'tracking_id': trackingId,
      },
    );
  }

  Future<(List<SellerEarning>, SellerEarningSummary)> getEarnings({int? settled}) async {
    final res = await _client.get(
      ApiEndpoints.sellerEarnings,
      query: {if (settled != null) 'settled': settled},
    );
    final root = res.data as Map<String, dynamic>;
    final data = (root['data'] as Map<String, dynamic>?) ?? root;
    final list = (data['items'] as List<dynamic>?) ?? const [];
    final summary = SellerEarningSummary.fromJson(
      (data['summary'] as Map<String, dynamic>?) ?? const {},
    );
    return (
      list.whereType<Map<String, dynamic>>().map(SellerEarning.fromJson).toList(),
      summary,
    );
  }

  Future<List<SellerSettlement>> getSettlements({String? status}) async {
    final res = await _client.get(
      ApiEndpoints.sellerSettlements,
      query: {if (status != null && status.isNotEmpty) 'status': status},
    );
    final root = res.data as Map<String, dynamic>;
    final data = (root['data'] as Map<String, dynamic>?) ?? root;
    final list = (data['settlements'] as List<dynamic>?) ?? const [];
    return list.whereType<Map<String, dynamic>>().map(SellerSettlement.fromJson).toList();
  }

  Future<SellerSettlement> getSettlement(int id) async {
    final res = await _client.get(ApiEndpoints.sellerSettlement(id));
    final root = res.data as Map<String, dynamic>;
    final data = (root['data'] as Map<String, dynamic>?) ?? root;
    return SellerSettlement.fromJson((data['settlement'] as Map<String, dynamic>?) ?? data);
  }

  Future<void> confirmSettlement(int id) async {
    await _client.post(ApiEndpoints.sellerSettlementConfirm(id));
  }

  Future<void> disputeSettlement(int id, String reason) async {
    await _client.post(ApiEndpoints.sellerSettlementDispute(id), data: {'reason': reason});
  }

  Future<List<SellerReview>> getReviews({String? status}) async {
    final res = await _client.get(
      ApiEndpoints.sellerReviews,
      query: {if (status != null && status.isNotEmpty) 'status': status},
    );
    final root = res.data as Map<String, dynamic>;
    final data = (root['data'] as Map<String, dynamic>?) ?? root;
    final list = (data['reviews'] as List<dynamic>?) ?? const [];
    return list.whereType<Map<String, dynamic>>().map(SellerReview.fromJson).toList();
  }

  Future<void> flagReview(int id, String reason) async {
    await _client.post(ApiEndpoints.sellerReviewFlag(id), data: {'reason': reason});
  }

  Future<SellerProfile> getProfile() async {
    final res = await _client.get(ApiEndpoints.sellerProfile);
    final root = res.data as Map<String, dynamic>;
    final data = (root['data'] as Map<String, dynamic>?) ?? root;
    return SellerProfile.fromJson((data['vendor'] as Map<String, dynamic>?) ?? data);
  }

  Future<SellerProfile> updateProfile(Map<String, dynamic> payload) async {
    final res = await _client.put(ApiEndpoints.sellerProfile, data: payload);
    final data = res.data as Map<String, dynamic>;
    return SellerProfile.fromJson((data['vendor'] as Map<String, dynamic>?) ?? data);
  }

  Future<(List<SellerNotification>, int)> getNotifications({bool unreadOnly = false}) async {
    final res = await _client.get(
      ApiEndpoints.sellerNotifications,
      query: {if (unreadOnly) 'unread_only': 1},
    );
    final root = res.data as Map<String, dynamic>;
    final data = (root['data'] as Map<String, dynamic>?) ?? root;
    final list = (data['notifications'] as List<dynamic>?) ?? const [];
    final unread = (data['unread_count'] as num?)?.toInt() ?? 0;
    return (
      list.whereType<Map<String, dynamic>>().map(SellerNotification.fromJson).toList(),
      unread,
    );
  }

  Future<void> markNotificationRead(int id) async {
    await _client.post(ApiEndpoints.sellerNotificationRead(id));
  }
}
