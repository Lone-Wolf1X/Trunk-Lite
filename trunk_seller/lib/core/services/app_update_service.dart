import 'dart:io';
import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';
import '../constants/api_endpoints.dart';
import '../constants/app_colors.dart';
import '../constants/app_sizes.dart';
import '../network/api_client.dart';
import '../utils/helpers.dart';

class SellerAppReleaseInfo {
  final int latestVersionCode;
  final String? latestVersionName;
  final bool updateAvailable;
  final bool forceUpdate;
  final String? apkUrl;
  final int fileSizeBytes;
  final String? releaseNotes;
  final String? downloadPageUrl;

  const SellerAppReleaseInfo({
    required this.latestVersionCode,
    this.latestVersionName,
    required this.updateAvailable,
    required this.forceUpdate,
    this.apkUrl,
    required this.fileSizeBytes,
    this.releaseNotes,
    this.downloadPageUrl,
  });

  factory SellerAppReleaseInfo.fromJson(Map<String, dynamic> json) {
    final data = (json['data'] as Map<String, dynamic>?) ?? json;
    return SellerAppReleaseInfo(
      latestVersionCode: (data['latest_version_code'] as num?)?.toInt() ?? 0,
      latestVersionName: data['latest_version_name']?.toString(),
      updateAvailable: data['update_available'] == true,
      forceUpdate: data['force_update'] == true,
      apkUrl: data['apk_url']?.toString(),
      fileSizeBytes: (data['file_size_bytes'] as num?)?.toInt() ?? 0,
      releaseNotes: data['release_notes']?.toString(),
      downloadPageUrl: data['download_page_url']?.toString(),
    );
  }
}

class AppUpdateService {
  AppUpdateService._();
  static final AppUpdateService instance = AppUpdateService._();

  static const int currentVersionCode = 3;
  static const String currentVersionName = '1.0.2';

  bool _checkedThisSession = false;

  Future<SellerAppReleaseInfo?> fetchUpdateStatus() async {
    try {
      final res = await ApiClient.instance.get(
        ApiEndpoints.appVersion,
        query: {'app': 'seller', 'current_code': currentVersionCode},
      );
      if (res.data is Map<String, dynamic>) {
        return SellerAppReleaseInfo.fromJson(res.data as Map<String, dynamic>);
      }
    } catch (_) {}
    return null;
  }

  Future<void> checkAndPromptIfNeeded(BuildContext context, {bool manual = false}) async {
    if (!manual && _checkedThisSession) return;
    _checkedThisSession = true;

    if (!kIsWeb && Platform.isIOS) {
      if (manual) {
        AppHelpers.showSnackBar(
          context,
          'You are on iOS (v$currentVersionName • Build $currentVersionCode). Updates are delivered via Xcode / TestFlight.',
        );
      }
      return;
    }

    final release = await fetchUpdateStatus();
    if (!context.mounted) return;

    if (release == null) {
      if (manual) {
        AppHelpers.showSnackBar(context, 'Could not reach update server.', isError: true);
      }
      return;
    }

    if (!release.updateAvailable || (release.apkUrl == null && release.downloadPageUrl == null)) {
      if (manual) {
        AppHelpers.showSnackBar(
          context,
          'You are on the latest version (v$currentVersionName • Build $currentVersionCode).',
        );
      }
      return;
    }

    final sizeMb = release.fileSizeBytes > 0
        ? '${(release.fileSizeBytes / (1024 * 1024)).toStringAsFixed(1)} MB'
        : '';

    await showDialog<void>(
      context: context,
      barrierDismissible: !release.forceUpdate,
      builder: (ctx) => AlertDialog(
        title: const Row(
          children: [
            Icon(Icons.system_update, color: AppColors.primary),
            SizedBox(width: 8),
            Expanded(child: Text('Seller App Update')),
          ],
        ),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              'New version v${release.latestVersionName ?? release.latestVersionCode}'
              '${sizeMb.isNotEmpty ? ' ($sizeMb)' : ''} is available.',
              style: const TextStyle(fontWeight: FontWeight.w600),
            ),
            if (release.releaseNotes != null && release.releaseNotes!.isNotEmpty) ...[
              const SizedBox(height: AppSizes.sm),
              Text(
                release.releaseNotes!,
                style: const TextStyle(fontSize: 13, color: AppColors.textSecondary),
              ),
            ],
          ],
        ),
        actions: [
          if (!release.forceUpdate)
            TextButton(
              onPressed: () => Navigator.of(ctx).pop(),
              child: const Text('Later'),
            ),
          ElevatedButton.icon(
            icon: const Icon(Icons.download_rounded, size: 18),
            label: const Text('Download Update'),
            onPressed: () async {
              final target = (release.apkUrl != null && release.apkUrl!.isNotEmpty)
                  ? release.apkUrl!
                  : release.downloadPageUrl!;
              final uri = Uri.tryParse(target);
              if (uri != null) {
                await launchUrl(uri, mode: LaunchMode.externalApplication);
              }
              if (ctx.mounted && !release.forceUpdate) {
                Navigator.of(ctx).pop();
              }
            },
          ),
        ],
      ),
    );
  }
}
