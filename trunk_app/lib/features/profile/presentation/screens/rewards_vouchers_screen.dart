import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:provider/provider.dart';
import '../../../../core/constants/api_endpoints.dart';
import '../../../../core/constants/app_colors.dart';
import '../../../../core/constants/app_sizes.dart';
import '../../../../core/network/api_client.dart';
import '../../../../core/utils/helpers.dart';
import '../../../../shared/widgets/empty_state.dart';
import '../../../../shared/widgets/error_state.dart';
import '../../../../shared/widgets/loading_indicator.dart';
import '../../../auth/presentation/providers/auth_provider.dart';

class RewardsVouchersScreen extends StatefulWidget {
  const RewardsVouchersScreen({super.key});

  @override
  State<RewardsVouchersScreen> createState() => _RewardsVouchersScreenState();
}

class _RewardsVouchersScreenState extends State<RewardsVouchersScreen> {
  bool _loading = true;
  bool _checkingIn = false;
  bool _spinning = false;
  int? _collectingId;
  String? _error;
  Map<String, dynamic> _loyalty = const {};
  List<Map<String, dynamic>> _vouchers = const [];

  @override
  void initState() {
    super.initState();
    _loadAll();
  }

  Future<void> _loadAll() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final isAuth = context.read<AuthProvider>().isAuthenticated;
      final futures = <Future<dynamic>>[
        ApiClient.instance.get(ApiEndpoints.vouchers),
        if (isAuth) ApiClient.instance.get(ApiEndpoints.loyalty),
      ];
      final res = await Future.wait(futures);
      final vData = (res[0].data as Map<String, dynamic>?)?['data'] as Map<String, dynamic>? ?? {};
      final rawVouchers = (vData['vouchers'] as List<dynamic>?) ?? const [];
      final lData = (isAuth && res.length > 1)
          ? ((res[1].data as Map<String, dynamic>?)?['data'] as Map<String, dynamic>? ?? {})
          : const <String, dynamic>{};

      if (!mounted) return;
      setState(() {
        _vouchers = rawVouchers.whereType<Map<String, dynamic>>().toList();
        _loyalty = lData;
        _loading = false;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _error = e.toString();
        _loading = false;
      });
    }
  }

  Future<void> _checkin() async {
    if (_checkingIn) return;
    setState(() => _checkingIn = true);
    try {
      final res = await ApiClient.instance.post(ApiEndpoints.loyaltyCheckin);
      final body = res.data as Map<String, dynamic>? ?? {};
      final data = body['data'] as Map<String, dynamic>? ?? {};
      final msg = (body['message'] ?? 'Checked in!').toString();
      if (!mounted) return;
      setState(() {
        if (data['status'] is Map<String, dynamic>) {
          _loyalty = data['status'] as Map<String, dynamic>;
        }
        _checkingIn = false;
      });
      HapticFeedback.mediumImpact();
      AppHelpers.showSnackBar(context, msg);
    } catch (e) {
      if (!mounted) return;
      setState(() => _checkingIn = false);
      AppHelpers.showSnackBar(context, e.toString(), isError: true);
    }
  }

  Future<void> _spinAndWin() async {
    if (_spinning) return;
    setState(() => _spinning = true);
    try {
      final res = await ApiClient.instance.post(ApiEndpoints.loyaltySpin);
      final body = res.data as Map<String, dynamic>? ?? {};
      final data = body['data'] as Map<String, dynamic>? ?? {};
      final rewardLabel = (data['reward_label'] ?? body['message'] ?? 'Bonus Reward!').toString();
      if (!mounted) return;
      setState(() {
        if (data['status'] is Map<String, dynamic>) {
          _loyalty = data['status'] as Map<String, dynamic>;
        }
        _spinning = false;
      });
      HapticFeedback.heavyImpact();
      await showDialog<void>(
        context: context,
        builder: (ctx) => AlertDialog(
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(20)),
          title: const Row(
            children: [
              Icon(Icons.celebration_rounded, color: AppColors.warning),
              SizedBox(width: 8),
              Text('Spin & Win!'),
            ],
          ),
          content: Text(
            'Congratulations! You won:\n\n$rewardLabel',
            style: const TextStyle(fontSize: 15, fontWeight: FontWeight.w700),
          ),
          actions: [
            ElevatedButton(
              onPressed: () => Navigator.of(ctx).pop(),
              child: const Text('Awesome!'),
            ),
          ],
        ),
      );
      if (mounted) _loadAll();
    } catch (e) {
      if (!mounted) return;
      setState(() => _spinning = false);
      AppHelpers.showSnackBar(context, e.toString(), isError: true);
    }
  }

  Future<void> _collectVoucher(int voucherId) async {
    if (_collectingId != null) return;
    setState(() => _collectingId = voucherId);
    try {
      final res = await ApiClient.instance.post(ApiEndpoints.voucherCollect(voucherId));
      final msg = (res.data is Map && res.data['message'] != null)
          ? res.data['message'].toString()
          : 'Voucher collected!';
      if (!mounted) return;
      AppHelpers.showSnackBar(context, msg);
      setState(() => _collectingId = null);
      _loadAll();
    } catch (e) {
      if (!mounted) return;
      setState(() => _collectingId = null);
      AppHelpers.showSnackBar(context, e.toString(), isError: true);
    }
  }

  @override
  Widget build(BuildContext context) {
    final isAuth = context.watch<AuthProvider>().isAuthenticated;
    final pts = int.tryParse(_loyalty['points_balance']?.toString() ?? '') ?? 0;
    final streak = int.tryParse(_loyalty['login_streak']?.toString() ?? '') ?? 0;
    final checkedToday = _loyalty['checked_in_today'] == true;
    final nextPts = int.tryParse(_loyalty['next_checkin_points']?.toString() ?? '') ?? 100;
    final spinEligible = _loyalty['spin_eligible'] == true;
    final nextSpinStreak = int.tryParse(_loyalty['next_spin_streak']?.toString() ?? '') ?? 3;
    final nprVal = (pts / 1000.0).toStringAsFixed(2);
    final logs = ((_loyalty['logs'] as List<dynamic>?) ?? const []).whereType<Map<String, dynamic>>().toList();

    return Scaffold(
      appBar: AppBar(title: const Text('Rewards & Vouchers')),
      body: _loading
          ? const LoadingIndicator()
          : _error != null
              ? ErrorState(message: _error!, onRetry: _loadAll)
              : RefreshIndicator(
                  onRefresh: _loadAll,
                  child: ListView(
                    padding: const EdgeInsets.all(AppSizes.lg),
                    children: [
                      if (isAuth)
                        Container(
                          padding: const EdgeInsets.all(AppSizes.lg),
                          decoration: BoxDecoration(
                            gradient: const LinearGradient(
                              begin: Alignment.topLeft,
                              end: Alignment.bottomRight,
                              colors: [Color(0xFF0F3D5E), Color(0xFF0F766E)],
                            ),
                            borderRadius: BorderRadius.circular(20),
                          ),
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Row(
                                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                                children: [
                                  const Text(
                                    'TRUNK Loyalty Points',
                                    style: TextStyle(color: Colors.white70, fontSize: 13, fontWeight: FontWeight.w600),
                                  ),
                                  Container(
                                    padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 3),
                                    decoration: BoxDecoration(
                                      color: Colors.white.withOpacity(0.18),
                                      borderRadius: BorderRadius.circular(99),
                                    ),
                                    child: Text(
                                      '🔥 Day $streak Streak',
                                      style: const TextStyle(color: Colors.white, fontSize: 11.5, fontWeight: FontWeight.w700),
                                    ),
                                  ),
                                ],
                              ),
                              const SizedBox(height: 8),
                              Text(
                                '$pts pts',
                                style: const TextStyle(color: Colors.white, fontSize: 30, fontWeight: FontWeight.w800),
                              ),
                              Text(
                                'Worth NPR $nprVal (1000 pts = NPR 1 on targeted products)',
                                style: const TextStyle(color: Colors.white70, fontSize: 12),
                              ),
                              const SizedBox(height: 14),
                              SizedBox(
                                width: double.infinity,
                                child: ElevatedButton.icon(
                                  onPressed: (checkedToday || _checkingIn) ? null : _checkin,
                                  icon: Icon(checkedToday ? Icons.check_circle : Icons.bolt_rounded),
                                  label: Text(
                                    checkedToday
                                        ? 'Checked In Today • Come back tomorrow for 2x!'
                                        : (_checkingIn ? 'Claiming...' : 'Daily Check-in (+$nextPts pts)'),
                                  ),
                                  style: ElevatedButton.styleFrom(
                                    backgroundColor: Colors.white,
                                    foregroundColor: const Color(0xFF0F3D5E),
                                    disabledBackgroundColor: Colors.white.withOpacity(0.25),
                                    disabledForegroundColor: Colors.white,
                                    shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
                                  ),
                                ),
                              ),
                            ],
                          ),
                        ),
                      if (isAuth) ...[
                        const SizedBox(height: AppSizes.md),
                        Container(
                          padding: const EdgeInsets.all(AppSizes.md),
                          decoration: BoxDecoration(
                            gradient: LinearGradient(
                              colors: spinEligible
                                  ? [const Color(0xFFFEF3C7), const Color(0xFFFDE68A)]
                                  : [Colors.white, const Color(0xFFF9FAFB)],
                            ),
                            borderRadius: BorderRadius.circular(16),
                            border: Border.all(
                              color: spinEligible ? AppColors.warning : AppColors.border,
                            ),
                          ),
                          child: Row(
                            children: [
                              Container(
                                width: 46,
                                height: 46,
                                decoration: BoxDecoration(
                                  color: (spinEligible ? AppColors.warning : AppColors.textMuted).withOpacity(0.18),
                                  borderRadius: BorderRadius.circular(12),
                                ),
                                child: Icon(
                                  Icons.casino_rounded,
                                  color: spinEligible ? const Color(0xFFD97706) : AppColors.textMuted,
                                ),
                              ),
                              const SizedBox(width: 12),
                              Expanded(
                                child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    const Text(
                                      '3-Day Streak Spin & Win',
                                      style: TextStyle(fontWeight: FontWeight.w800, fontSize: 13.5),
                                    ),
                                    Text(
                                      spinEligible
                                          ? 'Unlocked! Spin for bonus points or a free voucher.'
                                          : 'Reach Day $nextSpinStreak streak to unlock your Spin & Win!',
                                      style: const TextStyle(fontSize: 11.5, color: AppColors.textSecondary),
                                    ),
                                  ],
                                ),
                              ),
                              const SizedBox(width: 8),
                              ElevatedButton(
                                onPressed: (spinEligible && !_spinning) ? _spinAndWin : null,
                                style: ElevatedButton.styleFrom(
                                  backgroundColor: const Color(0xFFD97706),
                                  padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 8),
                                  minimumSize: Size.zero,
                                ),
                                child: Text(
                                  _spinning ? 'Spinning...' : (spinEligible ? 'SPIN' : 'Locked'),
                                  style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w800),
                                ),
                              ),
                            ],
                          ),
                        ),
                      ],
                      const SizedBox(height: AppSizes.xl),
                      const Text(
                        'Collectible Vouchers',
                        style: TextStyle(fontSize: 17, fontWeight: FontWeight.w800),
                      ),
                      const SizedBox(height: 4),
                      const Text(
                        'Collect vouchers here first, then apply them at checkout.',
                        style: TextStyle(fontSize: 12, color: AppColors.textSecondary),
                      ),
                      const SizedBox(height: AppSizes.md),
                      if (_vouchers.isEmpty)
                        const EmptyState(
                          icon: Icons.confirmation_number_outlined,
                          title: 'No vouchers available right now',
                          subtitle: 'Check back soon for new seller & seasonal voucher codes.',
                        )
                      else
                        ..._vouchers.map((v) {
                          final vid = int.tryParse(v['voucher_id']?.toString() ?? '') ?? 0;
                          final code = (v['code'] ?? '').toString();
                          final title = (v['title'] ?? '').toString();
                          final desc = (v['description'] ?? '').toString();
                          final isCollected = v['is_collected'] == true;
                          final isUsed = v['is_used'] == true;
                          final dType = (v['discount_type'] ?? 'fixed').toString();
                          final dVal = double.tryParse(v['discount_value']?.toString() ?? '') ?? 0;
                          final minOrd = double.tryParse(v['min_order_npr']?.toString() ?? '') ?? 0;

                          return Card(
                            margin: const EdgeInsets.only(bottom: 12),
                            child: Padding(
                              padding: const EdgeInsets.all(14),
                              child: Row(
                                children: [
                                  Container(
                                    width: 56,
                                    height: 56,
                                    decoration: BoxDecoration(
                                      color: AppColors.primary.withOpacity(0.1),
                                      borderRadius: BorderRadius.circular(12),
                                    ),
                                    child: Center(
                                      child: Text(
                                        dType == 'percent' ? '${dVal.toInt()}%\nOFF' : 'Rs.${dVal.toInt()}\nOFF',
                                        textAlign: TextAlign.center,
                                        style: const TextStyle(
                                          color: AppColors.primary,
                                          fontWeight: FontWeight.w800,
                                          fontSize: 12,
                                          height: 1.15,
                                        ),
                                      ),
                                    ),
                                  ),
                                  const SizedBox(width: 12),
                                  Expanded(
                                    child: Column(
                                      crossAxisAlignment: CrossAxisAlignment.start,
                                      children: [
                                        Row(
                                          children: [
                                            Container(
                                              padding: const EdgeInsets.symmetric(horizontal: 7, vertical: 2),
                                              decoration: BoxDecoration(
                                                color: AppColors.background,
                                                borderRadius: BorderRadius.circular(6),
                                                border: Border.all(color: AppColors.border),
                                              ),
                                              child: Text(
                                                code,
                                                style: const TextStyle(fontSize: 11, fontWeight: FontWeight.w800),
                                              ),
                                            ),
                                          ],
                                        ),
                                        const SizedBox(height: 4),
                                        Text(
                                          title,
                                          maxLines: 2,
                                          overflow: TextOverflow.ellipsis,
                                          style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 14),
                                        ),
                                        if (desc.isNotEmpty)
                                          Text(
                                            desc,
                                            maxLines: 2,
                                            overflow: TextOverflow.ellipsis,
                                            style: const TextStyle(fontSize: 11.5, color: AppColors.textSecondary),
                                          ),
                                        if (minOrd > 0)
                                          Text(
                                            'Min. spend NPR ${minOrd.toInt()}',
                                            style: const TextStyle(fontSize: 11, color: AppColors.textMuted),
                                          ),
                                      ],
                                    ),
                                  ),
                                  const SizedBox(width: 8),
                                  if (isUsed)
                                    const Chip(label: Text('Used', style: TextStyle(fontSize: 11)))
                                  else if (isCollected)
                                    const Chip(
                                      backgroundColor: AppColors.successLight,
                                      label: Text(
                                        'Collected',
                                        style: TextStyle(color: AppColors.success, fontSize: 11, fontWeight: FontWeight.w700),
                                      ),
                                    )
                                  else
                                    ElevatedButton(
                                      onPressed: _collectingId == vid ? null : () => _collectVoucher(vid),
                                      style: ElevatedButton.styleFrom(
                                        padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                                        minimumSize: Size.zero,
                                      ),
                                      child: Text(_collectingId == vid ? '...' : 'Collect', style: const TextStyle(fontSize: 12)),
                                    ),
                                ],
                              ),
                            ),
                          );
                        }),
                      if (logs.isNotEmpty) ...[
                        const SizedBox(height: AppSizes.lg),
                        const Text('Points History', style: TextStyle(fontSize: 15, fontWeight: FontWeight.w700)),
                        const SizedBox(height: 8),
                        ...logs.take(10).map((lg) {
                          final chg = int.tryParse(lg['points_change']?.toString() ?? '') ?? 0;
                          return ListTile(
                            dense: true,
                            contentPadding: EdgeInsets.zero,
                            title: Text((lg['reason'] ?? '').toString(), style: const TextStyle(fontSize: 13)),
                            subtitle: Text((lg['created_at'] ?? '').toString(), style: const TextStyle(fontSize: 11)),
                            trailing: Text(
                              '${chg >= 0 ? '+' : ''}$chg',
                              style: TextStyle(
                                fontWeight: FontWeight.w800,
                                color: chg >= 0 ? AppColors.success : AppColors.danger,
                              ),
                            ),
                          );
                        }),
                      ],
                    ],
                  ),
                ),
    );
  }
}
