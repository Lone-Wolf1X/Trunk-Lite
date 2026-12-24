import '../../../core/utils/helpers.dart';

class CartItem {
  final int cartId;
  final int productId;
  final String name;
  final String slug;
  final String? image;
  final int quantity;
  final double unitPrice;
  final double effectivePrice;
  final double subtotal;
  final int stockQty;
  final bool wholesaleApplied;
  final bool dealApplied;
  final String? categoryName;
  final String? categorySlug;

  const CartItem({
    required this.cartId,
    required this.productId,
    required this.name,
    required this.slug,
    this.image,
    required this.quantity,
    required this.unitPrice,
    required this.effectivePrice,
    required this.subtotal,
    required this.stockQty,
    this.wholesaleApplied = false,
    this.dealApplied = false,
    this.categoryName,
    this.categorySlug,
  });

  factory CartItem.fromJson(Map<String, dynamic> json) {
    final cat = json['category'] is Map<String, dynamic>
        ? json['category'] as Map<String, dynamic>
        : const <String, dynamic>{};
    return CartItem(
      cartId: (json['cart_id'] as num?)?.toInt() ?? 0,
      productId: (json['product_id'] as num?)?.toInt() ?? 0,
      name: (json['name'] ?? '') as String,
      slug: (json['slug'] ?? '') as String,
      image: AppHelpers.imageUrl(json['image'] as String?),
      quantity: (json['quantity'] as num?)?.toInt() ?? 1,
      unitPrice: (json['unit_price'] as num?)?.toDouble() ?? 0.0,
      effectivePrice: (json['effective_price'] as num?)?.toDouble() ?? 0.0,
      subtotal: (json['subtotal'] as num?)?.toDouble() ?? 0.0,
      stockQty: (json['stock_qty'] as num?)?.toInt() ?? 0,
      wholesaleApplied: json['wholesale_applied'] == true,
      dealApplied: json['deal_applied'] == true,
      categoryName: cat['name'] as String?,
      categorySlug: cat['slug'] as String?,
    );
  }
}

class CartSummary {
  final double subtotal;
  final double shipping;
  final double total;
  final int itemCount;

  const CartSummary({
    this.subtotal = 0,
    this.shipping = 0,
    this.total = 0,
    this.itemCount = 0,
  });

  factory CartSummary.fromJson(Map<String, dynamic> json) {
    return CartSummary(
      subtotal: (json['subtotal'] as num?)?.toDouble() ?? 0.0,
      shipping: (json['shipping'] as num?)?.toDouble() ?? 0.0,
      total: (json['total'] as num?)?.toDouble() ?? 0.0,
      itemCount: (json['item_count'] as num?)?.toInt() ?? 0,
    );
  }
}

class Cart {
  final List<CartItem> items;
  final CartSummary summary;

  const Cart({
    this.items = const [],
    this.summary = const CartSummary(),
  });

  factory Cart.fromJson(Map<String, dynamic> json) {
    final cartMap = (json['cart'] as Map<String, dynamic>?) ?? json;
    final rawItems = (cartMap['items'] as List<dynamic>?) ?? const [];
    final sumMap = (cartMap['summary'] as Map<String, dynamic>?) ?? const <String, dynamic>{};
    return Cart(
      items: rawItems.whereType<Map<String, dynamic>>().map(CartItem.fromJson).toList(),
      summary: CartSummary.fromJson(sumMap),
    );
  }
}
