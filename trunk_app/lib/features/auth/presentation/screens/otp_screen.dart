import 'dart:async';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:go_router/go_router.dart';
import 'package:provider/provider.dart';
import '../../../../core/constants/app_colors.dart';
import '../../../../core/constants/app_sizes.dart';
import '../../../../core/utils/helpers.dart';
import '../../../../shared/widgets/app_button.dart';
import '../providers/auth_provider.dart';

class OtpScreen extends StatefulWidget {
  final String email;
  final String purpose;

  const OtpScreen({
    super.key,
    required this.email,
    this.purpose = 'email_verify',
  });

  @override
  State<OtpScreen> createState() => _OtpScreenState();
}

class _OtpScreenState extends State<OtpScreen> {
  final List<TextEditingController> _controllers = List.generate(6, (_) => TextEditingController());
  final List<FocusNode> _focusNodes = List.generate(6, (_) => FocusNode());
  final List<FocusNode> _keyFocusNodes = List.generate(6, (_) => FocusNode(skipTraversal: true));
  int _resendSecondsLeft = 60;
  int _expirySecondsLeft = 600;
  String? _inlineError;
  Timer? _timer;

  @override
  void initState() {
    super.initState();
    final auth = context.read<AuthProvider>();
    _startTimers(
      resendSeconds: auth.otpResendIn,
      expirySeconds: auth.otpExpiresIn,
    );
  }

  void _startTimers({int resendSeconds = 60, int expirySeconds = 600}) {
    _timer?.cancel();
    setState(() {
      _resendSecondsLeft = resendSeconds;
      _expirySecondsLeft = expirySeconds;
    });
    _timer = Timer.periodic(const Duration(seconds: 1), (t) {
      if (!mounted) {
        t.cancel();
        return;
      }
      if (_resendSecondsLeft == 0 && _expirySecondsLeft == 0) {
        t.cancel();
        return;
      }
      setState(() {
        if (_resendSecondsLeft > 0) _resendSecondsLeft--;
        if (_expirySecondsLeft > 0) _expirySecondsLeft--;
      });
    });
  }

  @override
  void dispose() {
    _timer?.cancel();
    for (final c in _controllers) {
      c.dispose();
    }
    for (final f in _focusNodes) {
      f.dispose();
    }
    for (final kf in _keyFocusNodes) {
      kf.dispose();
    }
    super.dispose();
  }

  String get _otp => _controllers.map((c) => c.text.trim()).join();

  String _formatCountdown(int sec) {
    final m = (sec ~/ 60).toString().padLeft(2, '0');
    final s = (sec % 60).toString().padLeft(2, '0');
    return '$m:$s';
  }

  void _applyPastedDigits(String raw, int startIndex) {
    final digits = raw.replaceAll(RegExp(r'\D'), '');
    if (digits.isEmpty) return;

    if (digits.length > 1) {
      // Distribute across boxes cleanly (start at 0 when pasting full 6-digit code)
      final offset = digits.length >= 6 ? 0 : startIndex;
      for (int k = 0; k < digits.length && (offset + k) < 6; k++) {
        _controllers[offset + k].text = digits[k];
      }
      final nextIdx = (offset + digits.length).clamp(0, 5);
      _focusNodes[nextIdx].requestFocus();
    } else {
      _controllers[startIndex].text = digits;
      _controllers[startIndex].selection = const TextSelection.collapsed(offset: 1);
      if (startIndex < 5) {
        _focusNodes[startIndex + 1].requestFocus();
      }
    }
    setState(() => _inlineError = null);
  }

  Future<void> _pasteFromClipboard() async {
    final clip = await Clipboard.getData(Clipboard.kTextPlain);
    final text = clip?.text ?? '';
    final digits = text.replaceAll(RegExp(r'\D'), '');
    if (digits.length < 6) {
      if (mounted) {
        AppHelpers.showSnackBar(context, 'Clipboard does not contain a 6-digit code.', isError: true);
      }
      return;
    }
    _applyPastedDigits(digits.substring(0, 6), 0);
  }

  void _clearBoxes() {
    for (final c in _controllers) {
      c.clear();
    }
    _focusNodes.first.requestFocus();
  }

  Future<void> _verify() async {
    final code = _otp;
    if (_expirySecondsLeft <= 0) {
      setState(() => _inlineError = 'This code has expired (10-minute limit). Please tap Resend OTP.');
      return;
    }
    if (code.length != 6) {
      setState(() => _inlineError = 'Please enter all 6 digits of the verification code.');
      return;
    }

    setState(() => _inlineError = null);
    final auth = context.read<AuthProvider>();
    final ok = await auth.verifyOtp(widget.email, code, widget.purpose);
    if (!mounted) return;
    if (!ok) {
      final msg = auth.error ?? 'Invalid or expired OTP.';
      setState(() => _inlineError = msg);
      AppHelpers.showSnackBar(context, msg, isError: true);
      return;
    }

    final token = auth.lastOtpVerificationToken ?? '';
    context.go(
      '/set-password?email=${Uri.encodeComponent(widget.email)}&otp=${Uri.encodeComponent(code)}&token=${Uri.encodeComponent(token)}&purpose=${Uri.encodeComponent(widget.purpose)}',
    );
  }

  Future<void> _resend() async {
    final auth = context.read<AuthProvider>();
    final ok = await auth.sendOtp(widget.email, widget.purpose);
    if (!mounted) return;
    if (ok) {
      _clearBoxes();
      setState(() => _inlineError = null);
      AppHelpers.showSnackBar(context, 'New OTP sent to ${widget.email}');
      _startTimers(
        resendSeconds: auth.otpResendIn,
        expirySeconds: auth.otpExpiresIn,
      );
    } else {
      final msg = auth.error ?? 'Failed to resend OTP.';
      setState(() => _inlineError = msg);
      AppHelpers.showSnackBar(context, msg, isError: true);
    }
  }

  @override
  Widget build(BuildContext context) {
    final isLoading = context.watch<AuthProvider>().isLoading;
    final isExpired = _expirySecondsLeft <= 0;

    return Scaffold(
      appBar: AppBar(title: const Text('Verify OTP')),
      body: SafeArea(
        child: SingleChildScrollView(
          padding: const EdgeInsets.all(AppSizes.xl),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              const Text(
                'Enter Verification Code',
                style: TextStyle(fontSize: AppSizes.fontXl, fontWeight: FontWeight.w700),
              ),
              const SizedBox(height: AppSizes.xs),
              Text(
                'We sent a 6-digit code to ${widget.email}',
                style: const TextStyle(color: AppColors.textSecondary),
              ),
              const SizedBox(height: AppSizes.sm),
              Align(
                alignment: Alignment.centerLeft,
                child: Container(
                  padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                  decoration: BoxDecoration(
                    color: isExpired ? AppColors.dangerLight : AppColors.successLight,
                    borderRadius: BorderRadius.circular(20),
                  ),
                  child: Text(
                    isExpired
                        ? 'Code expired — tap Resend OTP'
                        : 'Valid for ${_formatCountdown(_expirySecondsLeft)}',
                    style: TextStyle(
                      fontSize: AppSizes.fontXs,
                      fontWeight: FontWeight.w600,
                      color: isExpired ? AppColors.danger : AppColors.success,
                    ),
                  ),
                ),
              ),
              if (_inlineError != null) ...[
                const SizedBox(height: AppSizes.md),
                Container(
                  padding: const EdgeInsets.all(AppSizes.sm),
                  decoration: BoxDecoration(
                    color: AppColors.dangerLight,
                    borderRadius: BorderRadius.circular(AppSizes.radiusSm),
                  ),
                  child: Row(
                    children: [
                      const Icon(Icons.error_outline, color: AppColors.danger, size: 18),
                      const SizedBox(width: AppSizes.xs),
                      Expanded(
                        child: Text(
                          _inlineError!,
                          style: const TextStyle(color: AppColors.danger, fontSize: AppSizes.fontXs, fontWeight: FontWeight.w600),
                        ),
                      ),
                    ],
                  ),
                ),
              ],
              const SizedBox(height: AppSizes.xl),
              Row(
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: List.generate(6, (i) {
                  return SizedBox(
                    width: 46,
                    child: KeyboardListener(
                      focusNode: _keyFocusNodes[i],
                      onKeyEvent: (event) {
                        if (event is KeyDownEvent &&
                            event.logicalKey == LogicalKeyboardKey.backspace &&
                            _controllers[i].text.isEmpty &&
                            i > 0) {
                          _controllers[i - 1].clear();
                          _focusNodes[i - 1].requestFocus();
                        }
                      },
                      child: TextField(
                        controller: _controllers[i],
                        focusNode: _focusNodes[i],
                        keyboardType: TextInputType.number,
                        textAlign: TextAlign.center,
                        style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w700),
                        inputFormatters: [FilteringTextInputFormatter.digitsOnly],
                        decoration: const InputDecoration(counterText: '', contentPadding: EdgeInsets.symmetric(vertical: 12)),
                        onChanged: (val) {
                          if (val.isEmpty) {
                            if (i > 0) _focusNodes[i - 1].requestFocus();
                            setState(() {});
                            return;
                          }
                          _applyPastedDigits(val, i);
                        },
                      ),
                    ),
                  );
                }),
              ),
              const SizedBox(height: AppSizes.sm),
              Align(
                alignment: Alignment.centerRight,
                child: TextButton.icon(
                  onPressed: _pasteFromClipboard,
                  icon: const Icon(Icons.content_paste, size: 16),
                  label: const Text('Paste 6-digit code'),
                ),
              ),
              const SizedBox(height: AppSizes.lg),
              AppButton(
                label: 'Verify OTP',
                isLoading: isLoading,
                onPressed: _verify,
              ),
              const SizedBox(height: AppSizes.md),
              Center(
                child: TextButton(
                  onPressed: _resendSecondsLeft == 0 && !isLoading ? _resend : null,
                  child: Text(
                    _resendSecondsLeft > 0
                        ? 'Resend OTP in ${_resendSecondsLeft}s'
                        : 'Resend OTP',
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
