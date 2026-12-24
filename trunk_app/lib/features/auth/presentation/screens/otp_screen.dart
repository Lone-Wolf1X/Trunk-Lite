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
  int _secondsLeft = 60;
  Timer? _timer;

  @override
  void initState() {
    super.initState();
    _startTimer();
  }

  void _startTimer() {
    _timer?.cancel();
    setState(() => _secondsLeft = 60);
    _timer = Timer.periodic(const Duration(seconds: 1), (t) {
      if (!mounted) {
        t.cancel();
        return;
      }
      if (_secondsLeft <= 1) {
        t.cancel();
        setState(() => _secondsLeft = 0);
      } else {
        setState(() => _secondsLeft--);
      }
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
    super.dispose();
  }

  String get _otp => _controllers.map((c) => c.text.trim()).join();

  Future<void> _verify() async {
    final code = _otp;
    if (code.length != 6) {
      AppHelpers.showSnackBar(context, 'Enter the 6-digit OTP.', isError: true);
      return;
    }

    final auth = context.read<AuthProvider>();
    final ok = await auth.verifyOtp(widget.email, code, widget.purpose);
    if (!mounted) return;
    if (!ok) {
      AppHelpers.showSnackBar(context, auth.error ?? 'Invalid or expired OTP.', isError: true);
      return;
    }

    context.go(
      '/set-password?email=${Uri.encodeComponent(widget.email)}&otp=${Uri.encodeComponent(code)}&purpose=${Uri.encodeComponent(widget.purpose)}',
    );
  }

  Future<void> _resend() async {
    final auth = context.read<AuthProvider>();
    final ok = await auth.sendOtp(widget.email, widget.purpose);
    if (!mounted) return;
    if (ok) {
      AppHelpers.showSnackBar(context, 'OTP sent to ${widget.email}');
      _startTimer();
    } else {
      AppHelpers.showSnackBar(context, auth.error ?? 'Failed to resend OTP.', isError: true);
    }
  }

  @override
  Widget build(BuildContext context) {
    final isLoading = context.watch<AuthProvider>().isLoading;

    return Scaffold(
      appBar: AppBar(title: const Text('Verify OTP')),
      body: SafeArea(
        child: Padding(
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
              const SizedBox(height: AppSizes.xl),
              Row(
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: List.generate(6, (i) {
                  return SizedBox(
                    width: 46,
                    child: TextField(
                      controller: _controllers[i],
                      focusNode: _focusNodes[i],
                      keyboardType: TextInputType.number,
                      textAlign: TextAlign.center,
                      maxLength: 1,
                      inputFormatters: [FilteringTextInputFormatter.digitsOnly],
                      decoration: const InputDecoration(counterText: ''),
                      onChanged: (val) {
                        if (val.isNotEmpty && i < 5) {
                          _focusNodes[i + 1].requestFocus();
                        } else if (val.isEmpty && i > 0) {
                          _focusNodes[i - 1].requestFocus();
                        }
                      },
                    ),
                  );
                }),
              ),
              const SizedBox(height: AppSizes.xl),
              AppButton(
                label: 'Verify',
                isLoading: isLoading,
                onPressed: _verify,
              ),
              const SizedBox(height: AppSizes.md),
              Center(
                child: TextButton(
                  onPressed: _secondsLeft == 0 && !isLoading ? _resend : null,
                  child: Text(
                    _secondsLeft > 0
                        ? 'Resend OTP in ${_secondsLeft}s'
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
