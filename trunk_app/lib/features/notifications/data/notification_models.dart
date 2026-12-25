class AppNotification {
  final int id;
  final String type;
  final String title;
  final String? body;
  final String? link;
  final bool isRead;
  final DateTime? createdAt;

  const AppNotification({
    required this.id,
    required this.type,
    required this.title,
    this.body,
    this.link,
    this.isRead = false,
    this.createdAt,
  });

  factory AppNotification.fromJson(Map<String, dynamic> json) {
    return AppNotification(
      id: (json['id'] as num?)?.toInt() ?? (json['notification_id'] as num?)?.toInt() ?? 0,
      type: (json['type'] ?? '') as String,
      title: (json['title'] ?? '') as String,
      body: json['body'] as String?,
      link: json['link'] as String?,
      isRead: json['is_read'] == true || json['is_read'] == 1,
      createdAt: json['created_at'] != null ? DateTime.tryParse(json['created_at'].toString()) : null,
    );
  }
}

class NotificationListResponse {
  final List<AppNotification> notifications;
  final int unreadCount;
  final int total;
  final int pages;
  final int page;

  const NotificationListResponse({
    required this.notifications,
    required this.unreadCount,
    required this.total,
    required this.pages,
    required this.page,
  });

  factory NotificationListResponse.fromJson(Map<String, dynamic> json) {
    final data = (json['data'] as Map<String, dynamic>?) ?? json;
    final pag = (data['pagination'] as Map<String, dynamic>?) ?? const <String, dynamic>{};
    final list = (data['notifications'] as List<dynamic>?) ?? const [];
    return NotificationListResponse(
      notifications: list.whereType<Map<String, dynamic>>().map(AppNotification.fromJson).toList(),
      unreadCount: (data['unread_count'] as num?)?.toInt() ?? 0,
      total: (pag['total'] as num?)?.toInt() ?? list.length,
      pages: (pag['pages'] as num?)?.toInt() ?? 1,
      page: (pag['page'] as num?)?.toInt() ?? 1,
    );
  }
}
