import 'dart:io';
import 'package:dio/dio.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:url_launcher/url_launcher.dart';
import '../constants/api_endpoints.dart';
import '../constants/app_colors.dart';
import '../constants/app_sizes.dart';
import '../network/api_client.dart';
import '../utils/helpers.dart';

class AppVersionInfo {
  final int versionCode;
  final String versionName;

  const AppVersionInfo({required this.versionCode, required this.versionName});
}

class AppReleaseInfo {
  final int latestVersionCode;
  final String? latestVersionName;
  final bool updateAvailable;
  final bool forceUpdate;
  final String? apkUrl;
  final String? sha256;
  final int fileSizeBytes;
  final String? releaseNotes;
  final String? downloadPageUrl;

  const AppReleaseInfo({
    required this.latestVersionCode,
    this.latestVersionName,
    required this.updateAvailable,
    required this.forceUpdate,
    this.apkUrl,
    this.sha256,
    required this.fileSizeBytes,
    this.releaseNotes,
    this.downloadPageUrl,
  });

  factory AppReleaseInfo.fromJson(Map<String, dynamic> json) {
    final data = (json['data'] as Map<String, dynamic>?) ?? json;
    return AppReleaseInfo(
      latestVersionCode: (data['latest_version_code'] as num?)?.toInt() ?? 0,
      latestVersionName: data['latest_version_name']?.toString(),
      updateAvailable: data['update_available'] == true,
      forceUpdate: data['force_update'] == true,
      apkUrl: data['apk_url']?.toString(),
      sha256: data['sha256']?.toString(),
      fileSizeBytes: (data['file_size_bytes'] as num?)?.toInt() ?? 0,
      releaseNotes: data['release_notes']?.toString(),
      downloadPageUrl: data['download_page_url']?.toString(),
    );
  }
}

class AppUpdateService {
  AppUpdateService._();
  static final AppUpdateService instance = AppUpdateService._();

  static const MethodChannel _channel = MethodChannel('com.trunk.trunk_app/app_updater');
  bool _checkedThisSession = false;

  Future<AppVersionInfo> getInstalledVersion() async {
    if (kIsWeb || !Platform.isAndroid) {
      return const AppVersionInfo(versionCode: 1, versionName: '1.0.0');
    }
    try {
      final res = await _channel.invokeMapMethod<String, dynamic>('getAppVersion');
      final code = (res?['versionCode'] as num?)?.toInt() ?? 1;
      final name = (res?['versionName']?.toString().isNotEmpty == true)
          ? res!['versionName'].toString()
          : '1.0.0';
      return AppVersionInfo(versionCode: code, versionName: name);
    } catch (_) {
      return const AppVersionInfo(versionCode: 1, versionName: '1.0.0');
    }
  }

  Future<(AppVersionInfo, AppReleaseInfo?)> fetchUpdateStatus() async {
    final installed = await getInstalledVersion();
    try {
      final res = await ApiClient.instance.get(
        ApiEndpoints.appVersion,
        query: {'app': 'customer', 'current_code': installed.versionCode},
      );
      if (res.data is Map<String, dynamic>) {
        final release = AppReleaseInfo.fromJson(res.data as Map<String, dynamic>);
        return (installed, release);
      }
    } catch (_) {}
    return (installed, null);
  }

  Future<void> checkAndPromptIfNeeded(BuildContext context, {bool manual = false}) async {
    if (!manual && _checkedThisSession) return;
    _checkedThisSession = true;

    final (installed, release) = await fetchUpdateStatus();
    if (!context.mounted) return;

    if (!kIsWeb && Platform.isIOS) {
      if (manual) {
        AppHelpers.showSnackBar(
          context,
          'You are on iOS (v${installed.versionName} • Build ${installed.versionCode}). Updates are delivered via Xcode / TestFlight.',
        );
      }
      return;
    }

    if (release == null) {
      if (manual) {
        AppHelpers.showSnackBar(context, 'Could not reach update server. Please try again later.', isError: true);
      }
      return;
    }

    if (!release.updateAvailable || release.apkUrl == null || release.apkUrl!.isEmpty) {
      if (manual) {
        AppHelpers.showSnackBar(
          context,
          'You are on the latest version (v${installed.versionName} • Build ${installed.versionCode}).',
        );
      }
      return;
    }

    await showDialog<void>(
      context: context,
      barrierDismissible: !release.forceUpdate,
      builder: (_) => _InAppUpdateDialog(installed: installed, release: release),
    );
  }
}

class _InAppUpdateDialog extends StatefulWidget {
  final AppVersionInfo installed;
  final AppReleaseInfo release;

  const _InAppUpdateDialog({required this.installed, required this.release});

  @override
  State<_InAppUpdateDialog> createState() => _InAppUpdateDialogState();
}

class _InAppUpdateDialogState extends State<_InAppUpdateDialog> {
  static const MethodChannel _channel = MethodChannel('com.trunk.trunk_app/app_updater');

  bool _downloading = false;
  double? _progress;
  String? _statusText;
  String? _errorText;
  String? _downloadedPath;

  String _formatSize(int bytes) {
    if (bytes <= 0) return 'Unknown size';
    return '${(bytes / (1024 * 1024)).toStringAsFixed(1)} MB';
  }

  Future<void> _downloadAndInstall() async {
    final url = widget.release.apkUrl;
    if (url == null || url.isEmpty) return;

    setState(() {
      _downloading = true;
      _errorText = null;
      _progress = 0;
      _statusText = 'Preparing download...';
    });

    try {
      String filePath = _downloadedPath ?? '';
      if (filePath.isEmpty || !File(filePath).existsSync()) {
        final name = 'trunk-customer-v${widget.release.latestVersionName ?? widget.release.latestVersionCode}.apk';
        final target = await _channel.invokeMethod<String>('getApkDownloadPath', {'fileName': name});
        if (target == null || target.isEmpty) {
          throw Exception('Could not access temporary storage.');
        }
        filePath = target;

        await Dio().download(
          url,
          filePath,
          onReceiveProgress: (received, total) {
            if (!mounted) return;
            setState(() {
              if (total > 0) {
                _progress = received / total;
                _statusText = 'Downloading ${(received / (1024 * 1024)).toStringAsFixed(1)} / ${(total / (1024 * 1024)).toStringAsFixed(1)} MB';
              } else {
                _progress = null;
                _statusText = 'Downloading ${(received / (1024 * 1024)).toStringAsFixed(1)} MB...';
              }
            });
          },
        );
        _downloadedPath = filePath;
      }

      if (!mounted) return;
      setState(() {
        _progress = null;
        _statusText = 'Verifying SHA-256 & opening Android installer...';
      });

      final installStatus = await _channel.invokeMethod<String>('verifyAndInstallApk', {
        'filePath': filePath,
        'expectedSha256': widget.release.sha256 ?? '',
      });

      if (!mounted) return;
      if (installStatus == 'NEEDS_PERMISSION') {
        setState(() {
          _downloading = false;
          _statusText = 'Allow "Install unknown apps" for Trunk in Settings, then tap Install Update again.';
        });
      } else {
        setState(() {
          _downloading = false;
          _statusText = 'Installer opened. Tap Install to finish updating.';
        });
      }
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _downloading = false;
        _errorText = e.toString();
      });
    }
  }

  Future<void> _openWebDownload() async {
    final raw = widget.release.downloadPageUrl ?? widget.release.apkUrl;
    if (raw == null || raw.isEmpty) return;
    final uri = Uri.tryParse(raw);
    if (uri != null && await canLaunchUrl(uri)) {
      await launchUrl(uri, mode: LaunchMode.externalApplication);
    }
  }

  @override
  Widget build(BuildContext context) {
    final r = widget.release;
    return PopScope(
      canPop: !r.forceUpdate && !_downloading,
      child: AlertDialog(
        title: Row(
          children: [
            const Icon(Icons.system_update_rounded, color: AppColors.primary),
            const SizedBox(width: AppSizes.sm),
            Expanded(
              child: Text(
                'Update v${r.latestVersionName ?? r.latestVersionCode}',
                style: const TextStyle(fontSize: AppSizes.fontLg, fontWeight: FontWeight.w700),
              ),
            ),
          ],
        ),
        content: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                'Installed: v${widget.installed.versionName} (Build ${widget.installed.versionCode}) → New: Build ${r.latestVersionCode} (${_formatSize(r.fileSizeBytes)})',
                style: const TextStyle(fontSize: AppSizes.fontXs, color: AppColors.textSecondary),
              ),
              if (r.releaseNotes != null && r.releaseNotes!.trim().isNotEmpty) ...[
                const SizedBox(height: AppSizes.md),
                const Text("What's New:", style: TextStyle(fontWeight: FontWeight.w600, fontSize: AppSizes.fontSm)),
                const SizedBox(height: 4),
                Text(r.releaseNotes!, style: const TextStyle(fontSize: AppSizes.fontSm)),
              ],
              if (_downloading || _statusText != null) ...[
                const SizedBox(height: AppSizes.md),
                if (_downloading) LinearProgressIndicator(value: _progress),
                if (_statusText != null) ...[
                  const SizedBox(height: 6),
                  Text(_statusText!, style: const TextStyle(fontSize: AppSizes.fontXs, color: AppColors.textSecondary)),
                ],
              ],
              if (_errorText != null) ...[
                const SizedBox(height: AppSizes.sm),
                Text(_errorText!, style: const TextStyle(fontSize: AppSizes.fontXs, color: AppColors.danger)),
              ],
            ],
          ),
        ),
        actions: [
          if (!r.forceUpdate && !_downloading)
            TextButton(
              onPressed: () => Navigator.of(context).pop(),
              child: const Text('Later'),
            ),
          if (!_downloading)
            TextButton(
              onPressed: _openWebDownload,
              child: const Text('Download via Browser'),
            ),
          FilledButton.icon(
            onPressed: _downloading ? null : _downloadAndInstall,
            icon: const Icon(Icons.download_rounded, size: 18),
            label: Text(_downloadedPath != null ? 'Install Update' : 'Update Now'),
          ),
        ],
      ),
    );
  }
}
