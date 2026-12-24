import 'package:intl/intl.dart';

class Formatters {
  Formatters._();

  static String formatPrice(double amount) {
    final fmt = NumberFormat('#,##0.##', 'en_US');
    return 'Rs. ${fmt.format(amount)}';
  }

  static String formatDate(DateTime date) {
    return DateFormat('MMM dd, yyyy').format(date);
  }

  static String formatDateTime(DateTime date) {
    return DateFormat('MMM dd, yyyy h:mm a').format(date);
  }

  static String formatRating(double rating) {
    return rating.toStringAsFixed(1);
  }

  static String formatOrderStatus(String status) {
    if (status.isEmpty) return '';
    return status[0].toUpperCase() + status.substring(1).replaceAll('_', ' ');
  }

  static String formatSettlementStatus(String status) {
    if (status.isEmpty) return '';
    return status[0].toUpperCase() + status.substring(1).replaceAll('_', ' ');
  }
}
