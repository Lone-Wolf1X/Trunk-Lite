import 'dart:io';
import 'package:firebase_core/firebase_core.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_local_notifications/flutter_local_notifications.dart';
import '../constants/api_endpoints.dart';
import '../network/api_client.dart';
import '../storage/secure_storage.dart';

class PushService {
  PushService._();

  static final PushService instance = PushService._();
  final FlutterLocalNotificationsPlugin _localNotifs = FlutterLocalNotificationsPlugin();

  bool _initialized = false;
  void Function(String link)? onNavigate;

  static const AndroidNotificationChannel _channel = AndroidNotificationChannel(
    'trunk_seller_high_importance',
    'Trunk Seller Notifications',
    description: 'Order, inventory, and settlement alerts from Trunk',
    importance: Importance.high,
  );

  Future<void> initialize() async {
    if (_initialized) return;
    try {
      await Firebase.initializeApp();
      _initialized = true;
    } catch (e) {
      debugPrint('Firebase init skipped: $e');
      return;
    }

    final messaging = FirebaseMessaging.instance;
    await messaging.requestPermission(alert: true, badge: true, sound: true);
    await _setupLocalNotifications();

    FirebaseMessaging.onMessage.listen((RemoteMessage msg) {
      final notif = msg.notification;
      if (notif == null) return;
      _localNotifs.show(
        notif.hashCode,
        notif.title,
        notif.body,
        NotificationDetails(
          android: AndroidNotificationDetails(
            _channel.id,
            _channel.name,
            channelDescription: _channel.description,
            importance: Importance.high,
            priority: Priority.high,
          ),
        ),
        payload: msg.data['link']?.toString(),
      );
    });

    FirebaseMessaging.onMessageOpenedApp.listen((RemoteMessage msg) {
      final link = msg.data['link']?.toString();
      if (link != null && link.isNotEmpty) {
        onNavigate?.call(link);
      }
    });

    final initial = await messaging.getInitialMessage();
    if (initial != null) {
      final link = initial.data['link']?.toString();
      if (link != null && link.isNotEmpty) {
        onNavigate?.call(link);
      }
    }

    messaging.onTokenRefresh.listen((token) => _saveToken(token));
    await registerTokenIfLoggedIn();
  }

  Future<void> _setupLocalNotifications() async {
    const androidInit = AndroidInitializationSettings('@mipmap/ic_launcher');
    const iosInit = DarwinInitializationSettings();
    await _localNotifs.initialize(
      const InitializationSettings(android: androidInit, iOS: iosInit),
      onDidReceiveNotificationResponse: (resp) {
        final link = resp.payload;
        if (link != null && link.isNotEmpty) {
          onNavigate?.call(link);
        }
      },
    );

    final androidPlugin = _localNotifs
        .resolvePlatformSpecificImplementation<AndroidFlutterLocalNotificationsPlugin>();
    await androidPlugin?.requestNotificationsPermission();
    await androidPlugin?.createNotificationChannel(_channel);
  }

  Future<void> registerTokenIfLoggedIn() async {
    if (!_initialized) return;
    try {
      final jwt = await SecureStorage.getToken();
      if (jwt == null || jwt.isEmpty) return;
      final token = await FirebaseMessaging.instance.getToken();
      if (token != null && token.isNotEmpty) {
        await _saveToken(token);
      }
    } catch (e) {
      debugPrint('FCM registerToken skipped: $e');
    }
  }

  Future<void> _saveToken(String fcmToken) async {
    try {
      final jwt = await SecureStorage.getToken();
      if (jwt == null || jwt.isEmpty) return;
      final deviceType = kIsWeb ? 'web' : (Platform.isIOS ? 'ios' : 'android');
      await ApiClient.instance.post(
        ApiEndpoints.notificationsDevice,
        data: {'fcm_token': fcmToken, 'device_type': deviceType},
      );
    } catch (e) {
      debugPrint('FCM token upload failed: $e');
    }
  }
}
