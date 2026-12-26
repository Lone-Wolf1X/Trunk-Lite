import 'dart:math';
import 'package:flutter/material.dart';

class SnowfallOverlay extends StatefulWidget {
  final int flakeCount;

  const SnowfallOverlay({super.key, this.flakeCount = 32});

  @override
  State<SnowfallOverlay> createState() => _SnowfallOverlayState();
}

class _SnowfallOverlayState extends State<SnowfallOverlay> with SingleTickerProviderStateMixin {
  late final AnimationController _ctrl;
  late final List<_Snowflake> _flakes;

  @override
  void initState() {
    super.initState();
    final rng = Random(42);
    _flakes = List.generate(widget.flakeCount, (_) {
      return _Snowflake(
        x: rng.nextDouble(),
        y: rng.nextDouble(),
        radius: 1.6 + rng.nextDouble() * 2.6,
        speed: 0.14 + rng.nextDouble() * 0.24,
        drift: (rng.nextDouble() - 0.5) * 0.08,
        opacity: 0.35 + rng.nextDouble() * 0.45,
      );
    });
    _ctrl = AnimationController(vsync: this, duration: const Duration(seconds: 12))..repeat();
  }

  @override
  void dispose() {
    _ctrl.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return IgnorePointer(
      child: RepaintBoundary(
        child: AnimatedBuilder(
          animation: _ctrl,
          builder: (_, __) => CustomPaint(
            painter: _SnowPainter(_flakes, _ctrl.value),
            size: Size.infinite,
          ),
        ),
      ),
    );
  }
}

class _Snowflake {
  final double x;
  final double y;
  final double radius;
  final double speed;
  final double drift;
  final double opacity;

  const _Snowflake({
    required this.x,
    required this.y,
    required this.radius,
    required this.speed,
    required this.drift,
    required this.opacity,
  });
}

class _SnowPainter extends CustomPainter {
  final List<_Snowflake> flakes;
  final double t;

  _SnowPainter(this.flakes, this.t);

  @override
  void paint(Canvas canvas, Size size) {
    final paint = Paint()..style = PaintingStyle.fill;
    for (final f in flakes) {
      final dy = ((f.y + t * f.speed * 3.0) % 1.0) * size.height;
      final dx = ((f.x + sin(t * 2 * pi + f.y * 6) * f.drift) % 1.0) * size.width;
      paint.color = Colors.white.withOpacity(f.opacity);
      canvas.drawCircle(Offset(dx < 0 ? dx + size.width : dx, dy), f.radius, paint);
      paint.color = const Color(0xFF93C5FD).withOpacity(f.opacity * 0.35);
      canvas.drawCircle(Offset(dx < 0 ? dx + size.width : dx, dy), f.radius + 0.6, paint);
    }
  }

  @override
  bool shouldRepaint(covariant _SnowPainter oldDelegate) => oldDelegate.t != t;
}
