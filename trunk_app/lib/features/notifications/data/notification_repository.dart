import '../../../core/constants/api_endpoints.dart';
import '../../../core/network/api_client.dart';
import 'notification_models.dart';

class NotificationRepository {
  final ApiClient _client;

  NotificationRepository({ApiClient? client}) : _client = client ?? ApiClient.instance;

  Future<void> registerDevice(String fcmToken, String deviceType) async {
    await _client.post(
      ApiEndpoints.notificationsDevice,
      data: {'fcm_token': fcmToken, 'device_type': deviceType},
    );
  }

  Future<NotificationListResponse> getNotifications({
    int page = 1,
    int perPage = 20,
    bool unreadOnly = false,
  }) async {
    final res = await _client.get(
      ApiEndpoints.notifications,
      query: {
        'page': page,
        'per_page': perPage,
        if (unreadOnly) 'unread_only': 1,
      },
    );
    return NotificationListResponse.fromJson(res.data as Map<String, dynamic>);
  }

  Future<void> markRead(int id) async {
    await _client.post(ApiEndpoints.notificationRead(id));
  }

  Future<void> markAllRead() async {
    await _client.post(ApiEndpoints.notificationsReadAll);
  }
}
