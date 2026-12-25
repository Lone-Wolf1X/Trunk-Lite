import 'package:flutter/foundation.dart';
import '../../../../core/network/api_exception.dart';
import '../../data/notification_models.dart';
import '../../data/notification_repository.dart';

class NotificationsProvider extends ChangeNotifier {
  final NotificationRepository _repo;

  List<AppNotification> _notifications = [];
  int _unreadCount = 0;
  int _page = 1;
  int _pages = 1;
  bool _isLoading = false;
  String? _error;

  List<AppNotification> get notifications => _notifications;
  int get unreadCount => _unreadCount;
  bool get isLoading => _isLoading;
  String? get error => _error;
  bool get hasMore => _page < _pages;

  NotificationsProvider({NotificationRepository? repository})
      : _repo = repository ?? NotificationRepository();

  Future<void> loadNotifications() async {
    _isLoading = true;
    _error = null;
    notifyListeners();
    try {
      final res = await _repo.getNotifications(page: 1);
      _notifications = res.notifications;
      _unreadCount = res.unreadCount;
      _page = res.page;
      _pages = res.pages;
    } on ApiException catch (e) {
      _error = e.message;
    } catch (_) {
      _error = 'Failed to load notifications.';
    } finally {
      _isLoading = false;
      notifyListeners();
    }
  }

  Future<void> loadMore() async {
    if (_isLoading || !hasMore) return;
    try {
      final res = await _repo.getNotifications(page: _page + 1);
      _notifications = [..._notifications, ...res.notifications];
      _unreadCount = res.unreadCount;
      _page = res.page;
      _pages = res.pages;
      notifyListeners();
    } catch (_) {}
  }

  Future<void> markRead(int id) async {
    await _repo.markRead(id);
    await loadNotifications();
  }

  Future<void> markAllRead() async {
    await _repo.markAllRead();
    await loadNotifications();
  }
}
