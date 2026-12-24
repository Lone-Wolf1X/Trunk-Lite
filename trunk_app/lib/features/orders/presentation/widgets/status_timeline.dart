import 'package:flutter/material.dart';
import '../../../../core/constants/app_colors.dart';
import '../../../../core/constants/app_sizes.dart';

class StatusTimeline extends StatelessWidget {
  final String currentStatus;

  const StatusTimeline({super.key, required this.currentStatus});

  @override
  Widget build(BuildContext context) {
    if (currentStatus == 'cancelled' || currentStatus == 'rto') {
      return Container(
        padding: const EdgeInsets.all(AppSizes.md),
        decoration: BoxDecoration(
          color: AppColors.dangerLight,
          borderRadius: BorderRadius.circular(AppSizes.radiusSm),
        ),
        child: Text(
          'Order ${currentStatus.toUpperCase()}',
          style: const TextStyle(color: AppColors.danger, fontWeight: FontWeight.w700),
        ),
      );
    }

    const steps = ['pending', 'confirmed', 'dispatched', 'delivered'];
    const labels = ['Pending', 'Confirmed', 'Dispatched', 'Delivered'];
    final mapped = currentStatus == 'packed' ? 'confirmed' : currentStatus;
    final activeIdx = steps.indexOf(mapped);

    return Row(
      children: List.generate(steps.length, (i) {
        final done = i <= activeIdx;
        return Expanded(
          child: Column(
            children: [
              Row(
                children: [
                  if (i > 0)
                    Expanded(
                      child: Container(
                        height: 2,
                        color: done ? AppColors.success : AppColors.border,
                      ),
                    ),
                  Icon(
                    done ? Icons.check_circle : Icons.radio_button_unchecked,
                    size: 20,
                    color: done ? AppColors.success : AppColors.textMuted,
                  ),
                  if (i < steps.length - 1)
                    Expanded(
                      child: Container(
                        height: 2,
                        color: i < activeIdx ? AppColors.success : AppColors.border,
                      ),
                    ),
                ],
              ),
              const SizedBox(height: 4),
              Text(
                labels[i],
                style: TextStyle(
                  fontSize: 10,
                  fontWeight: done ? FontWeight.w600 : FontWeight.w400,
                  color: done ? AppColors.textPrimary : AppColors.textMuted,
                ),
              ),
            ],
          ),
        );
      }),
    );
  }
}
