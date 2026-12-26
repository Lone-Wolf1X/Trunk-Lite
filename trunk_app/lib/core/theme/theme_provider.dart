import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import '../constants/app_colors.dart';
import '../storage/local_storage.dart';

enum SeasonalThemeMode { classic, valentine, newYear }

class ThemeProvider extends ChangeNotifier {
  static const String _storageKey = 'seasonal_theme_mode';
  static const String _snowKey = 'snowfall_enabled';

  SeasonalThemeMode _mode = SeasonalThemeMode.classic;
  bool _snowfallEnabled = true;

  SeasonalThemeMode get mode => _mode;
  bool get snowfallEnabled => _snowfallEnabled;

  Future<void> setSnowfall(bool enabled) async {
    _snowfallEnabled = enabled;
    notifyListeners();
    try {
      await LocalStorage.saveBool(_snowKey, enabled);
    } catch (_) {}
  }

  Color get primaryColor {
    switch (_mode) {
      case SeasonalThemeMode.valentine:
        return const Color(0xFFD92D6B);
      case SeasonalThemeMode.newYear:
        return const Color(0xFF0F766E);
      case SeasonalThemeMode.classic:
        return AppColors.primary;
    }
  }

  Color get accentTint {
    switch (_mode) {
      case SeasonalThemeMode.valentine:
        return const Color(0xFFFDF2F6);
      case SeasonalThemeMode.newYear:
        return const Color(0xFFF0FDFA);
      case SeasonalThemeMode.classic:
        return const Color(0xFFEFF6FF);
    }
  }

  String get modeLabel {
    switch (_mode) {
      case SeasonalThemeMode.valentine:
        return 'Valentine Rose';
      case SeasonalThemeMode.newYear:
        return 'New Year Gold & Teal';
      case SeasonalThemeMode.classic:
        return 'TRUNK Classic';
    }
  }

  String? get greetingBanner {
    switch (_mode) {
      case SeasonalThemeMode.valentine:
        return 'Valentine Edition • Curated gifts & hampers for your loved ones';
      case SeasonalThemeMode.newYear:
        return 'New Year Edition • Fresh picks & festive deals across Nepal';
      case SeasonalThemeMode.classic:
        return null;
    }
  }

  Future<void> load() async {
    try {
      final raw = await LocalStorage.getString(_storageKey);
      if (raw != null) {
        _mode = SeasonalThemeMode.values.firstWhere(
          (m) => m.name == raw,
          orElse: () => SeasonalThemeMode.classic,
        );
        notifyListeners();
      }
    } catch (_) {
      // Ignore storage read errors in tests or restricted environments.
    }
  }

  Future<void> setMode(SeasonalThemeMode newMode) async {
    if (_mode == newMode) return;
    _mode = newMode;
    HapticFeedback.selectionClick();
    notifyListeners();
    try {
      await LocalStorage.saveString(_storageKey, newMode.name);
    } catch (_) {}
  }
}
