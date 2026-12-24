import 'package:fl_chart/fl_chart.dart';
import 'package:flutter/material.dart';
import '../../../../core/constants/app_colors.dart';
import '../../../../core/constants/app_sizes.dart';
import '../../data/seller_models.dart';

class ProductStatusChart extends StatelessWidget {
  final List<ProductStatusCount> counts;

  const ProductStatusChart({super.key, required this.counts});

  Color _color(String status) => switch (status) {
        'approved' => AppColors.success,
        'pending' => AppColors.warning,
        'rejected' => AppColors.danger,
        _ => AppColors.info,
      };

  @override
  Widget build(BuildContext context) {
    if (counts.isEmpty) {
      return const SizedBox.shrink();
    }

    return Card(
      child: Padding(
        padding: const EdgeInsets.all(AppSizes.lg),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            const Text('Product Approval Status', style: TextStyle(fontWeight: FontWeight.w700)),
            const SizedBox(height: AppSizes.md),
            SizedBox(
              height: 150,
              child: Row(
                children: [
                  Expanded(
                    child: PieChart(
                      PieChartData(
                        sectionsSpace: 2,
                        centerSpaceRadius: 28,
                        sections: counts
                            .map(
                              (c) => PieChartSectionData(
                                value: c.count.toDouble(),
                                color: _color(c.status),
                                title: '${c.count}',
                                radius: 42,
                                titleStyle: const TextStyle(color: Colors.white, fontWeight: FontWeight.w700, fontSize: 12),
                              ),
                            )
                            .toList(),
                      ),
                    ),
                  ),
                  Column(
                    mainAxisAlignment: MainAxisAlignment.center,
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: counts
                        .map(
                          (c) => Padding(
                            padding: const EdgeInsets.symmetric(vertical: 3),
                            child: Row(
                              children: [
                                Container(width: 10, height: 10, color: _color(c.status)),
                                const SizedBox(width: 6),
                                Text('${c.status} (${c.count})', style: const TextStyle(fontSize: 12)),
                              ],
                            ),
                          ),
                        )
                        .toList(),
                  ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}
