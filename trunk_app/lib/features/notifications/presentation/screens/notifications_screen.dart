import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:provider/provider.dart';
import '../../../../core/constants/app_colors.dart';
import '../../../../core/constants/app_sizes.dart';
import '../../../../core/utils/formatters.dart';
import '../../../../shared/widgets/empty_state.dart';
import '../../../../shared/widgets/error_state.dart';
import '../../../../shared/widgets/loading_indicator.dart';
import '../providers/notifications_provider.dart';

class NotificationsScreen extends StatefulWidget {
  const NotificationsScreen({super.key});

  @override
  State<NotificationsScreen> createState() => _NotificationsScreenState();
}

class _NotificationsScreenState extends State<NotificationsScreen> {
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) {
        context.read<NotificationsProvider>().loadNotifications();
      }
    });
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('Notifications'),
        actions: [
          Consumer<NotificationsProvider>(
            builder: (_, p, __) => p.unreadCount > 0
                ? TextButton(
                    onPressed: p.markAllRead,
                    child: const Text('Mark all read'),
                  )
                : const SizedBox.shrink(),
          ),
        ],
      ),
      body: Consumer<NotificationsProvider>(
        builder: (context, provider, _) {
          if (provider.isLoading && provider.notifications.isEmpty) {
            return const LoadingIndicator();
          }
          if (provider.error != null && provider.notifications.isEmpty) {
            return ErrorState(message: provider.error!, onRetry: provider.loadNotifications);
          }
          if (provider.notifications.isEmpty) {
            return const EmptyState(
              icon: Icons.notifications_none,
              title: 'No notifications',
              subtitle: 'Order updates and offers will appear here.',
            );
          }

          return RefreshIndicator(
            onRefresh: provider.loadNotifications,
            child: ListView.separated(
              padding: const EdgeInsets.all(AppSizes.lg),
              itemCount: provider.notifications.length,
              separatorBuilder: (_, __) => const SizedBox(height: AppSizes.xs),
              itemBuilder: (_, i) {
                final n = provider.notifications[i];
                return Card(
                  child: ListTile(
                    leading: Icon(
                      n.isRead ? Icons.notifications_none : Icons.notifications_active,
                      color: n.isRead ? AppColors.textMuted : AppColors.primary,
                    ),
                    title: Text(
                      n.title,
                      style: TextStyle(fontWeight: n.isRead ? FontWeight.w500 : FontWeight.w700),
                    ),
                    subtitle: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        if (n.body != null) Text(n.body!),
                        if (n.createdAt != null)
                          Text(
                            Formatters.formatDateTime(n.createdAt!),
                            style: const TextStyle(fontSize: 11, color: AppColors.textMuted),
                          ),
                      ],
                    ),
                    trailing: n.isRead
                        ? null
                        : const CircleAvatar(radius: 4, backgroundColor: AppColors.primary),
                    onTap: () async {
                      if (!n.isRead) {
                        await provider.markRead(n.id);
                      }
                      if (context.mounted && n.link != null && n.link!.startsWith('/order/')) {
                        context.push(n.link!);
                      }
                    },
                  ),
                );
              },
            ),
          );
        },
      ),
    );
  }
}
