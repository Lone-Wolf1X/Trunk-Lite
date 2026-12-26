import 'package:flutter/material.dart';
import '../../../../core/constants/api_endpoints.dart';
import '../../../../core/constants/app_colors.dart';
import '../../../../core/constants/app_sizes.dart';
import '../../../../core/network/api_client.dart';
import '../../../../core/utils/helpers.dart';
import '../../../../shared/widgets/empty_state.dart';
import '../../../../shared/widgets/error_state.dart';
import '../../../../shared/widgets/loading_indicator.dart';

class SellerChatsScreen extends StatefulWidget {
  const SellerChatsScreen({super.key});

  @override
  State<SellerChatsScreen> createState() => _SellerChatsScreenState();
}

class _SellerChatsScreenState extends State<SellerChatsScreen> {
  bool _loading = true;
  String? _error;
  List<Map<String, dynamic>> _threads = [];

  @override
  void initState() {
    super.initState();
    _loadThreads();
  }

  Future<void> _loadThreads() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final res = await ApiClient.instance.get(ApiEndpoints.sellerChats);
      final data = (res.data as Map<String, dynamic>?)?['data'] as Map<String, dynamic>? ?? {};
      final raw = (data['threads'] as List<dynamic>?) ?? const [];
      if (!mounted) return;
      setState(() {
        _threads = raw.whereType<Map<String, dynamic>>().toList();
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

  void _openThread(int customerId, String customerName) async {
    await Navigator.of(context).push(
      MaterialPageRoute<void>(
        builder: (_) => _SellerChatThreadPage(
          customerId: customerId,
          customerName: customerName,
        ),
      ),
    );
    if (mounted) _loadThreads();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('Buyer Chats'),
        actions: [
          IconButton(icon: const Icon(Icons.refresh), onPressed: _loadThreads),
        ],
      ),
      body: _loading
          ? const LoadingIndicator()
          : _error != null
              ? ErrorState(message: _error!, onRetry: _loadThreads)
              : _threads.isEmpty
                  ? const EmptyState(
                      icon: Icons.chat_bubble_outline,
                      title: 'No buyer messages yet',
                      subtitle: 'When customers ask questions from your store or products, they will appear here.',
                    )
                  : RefreshIndicator(
                      onRefresh: _loadThreads,
                      child: ListView.separated(
                        padding: const EdgeInsets.all(AppSizes.md),
                        itemCount: _threads.length,
                        separatorBuilder: (_, __) => const SizedBox(height: 8),
                        itemBuilder: (_, i) {
                          final t = _threads[i];
                          final cid = int.tryParse(t['customer_id']?.toString() ?? '') ?? 0;
                          final name = (t['customer_name'] ?? 'Customer #$cid').toString();
                          final lastMsg = (t['last_message'] ?? '').toString();
                          final unread = int.tryParse(t['unread_count']?.toString() ?? '') ?? 0;
                          final time = (t['last_message_at'] ?? '').toString();

                          return Card(
                            child: ListTile(
                              leading: CircleAvatar(
                                backgroundColor: AppColors.primary.withOpacity(0.12),
                                child: Text(
                                  name.isNotEmpty ? name[0].toUpperCase() : 'C',
                                  style: const TextStyle(
                                    color: AppColors.primary,
                                    fontWeight: FontWeight.w700,
                                  ),
                                ),
                              ),
                              title: Row(
                                children: [
                                  Expanded(
                                    child: Text(
                                      name,
                                      style: const TextStyle(fontWeight: FontWeight.w700),
                                      maxLines: 1,
                                      overflow: TextOverflow.ellipsis,
                                    ),
                                  ),
                                  if (unread > 0)
                                    Container(
                                      padding: const EdgeInsets.symmetric(horizontal: 7, vertical: 2),
                                      decoration: BoxDecoration(
                                        color: AppColors.danger,
                                        borderRadius: BorderRadius.circular(99),
                                      ),
                                      child: Text(
                                        '$unread',
                                        style: const TextStyle(color: Colors.white, fontSize: 11, fontWeight: FontWeight.w700),
                                      ),
                                    ),
                                ],
                              ),
                              subtitle: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  const SizedBox(height: 2),
                                  Text(lastMsg, maxLines: 1, overflow: TextOverflow.ellipsis),
                                  if (time.isNotEmpty)
                                    Text(
                                      time,
                                      style: const TextStyle(fontSize: 11, color: AppColors.textMuted),
                                    ),
                                ],
                              ),
                              trailing: const Icon(Icons.chevron_right),
                              onTap: () => _openThread(cid, name),
                            ),
                          );
                        },
                      ),
                    ),
    );
  }
}

class _SellerChatThreadPage extends StatefulWidget {
  final int customerId;
  final String customerName;

  const _SellerChatThreadPage({
    required this.customerId,
    required this.customerName,
  });

  @override
  State<_SellerChatThreadPage> createState() => _SellerChatThreadPageState();
}

class _SellerChatThreadPageState extends State<_SellerChatThreadPage> {
  final TextEditingController _msgCtrl = TextEditingController();
  final ScrollController _scrollCtrl = ScrollController();
  bool _loading = true;
  bool _sending = false;
  List<Map<String, dynamic>> _messages = [];

  @override
  void initState() {
    super.initState();
    _loadMessages();
  }

  @override
  void dispose() {
    _msgCtrl.dispose();
    _scrollCtrl.dispose();
    super.dispose();
  }

  Future<void> _loadMessages() async {
    try {
      final res = await ApiClient.instance.get(
        ApiEndpoints.sellerChats,
        query: {'customer_id': widget.customerId},
      );
      final data = (res.data as Map<String, dynamic>?)?['data'] as Map<String, dynamic>? ?? {};
      final raw = (data['messages'] as List<dynamic>?) ?? const [];
      if (!mounted) return;
      setState(() {
        _messages = raw.whereType<Map<String, dynamic>>().toList();
        _loading = false;
      });
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (_scrollCtrl.hasClients) {
          _scrollCtrl.jumpTo(_scrollCtrl.position.maxScrollExtent);
        }
      });
    } catch (e) {
      if (!mounted) return;
      setState(() => _loading = false);
      AppHelpers.showSnackBar(context, e.toString(), isError: true);
    }
  }

  Future<void> _send() async {
    final text = _msgCtrl.text.trim();
    if (text.isEmpty || _sending) return;
    setState(() => _sending = true);
    try {
      final res = await ApiClient.instance.post(
        ApiEndpoints.sellerChatReply(widget.customerId),
        data: {'message': text},
      );
      final data = (res.data as Map<String, dynamic>?)?['data'] as Map<String, dynamic>? ?? {};
      final msg = data['message'] as Map<String, dynamic>?;
      _msgCtrl.clear();
      if (!mounted) return;
      setState(() {
        if (msg != null) _messages.add(msg);
        _sending = false;
      });
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (_scrollCtrl.hasClients) {
          _scrollCtrl.animateTo(
            _scrollCtrl.position.maxScrollExtent,
            duration: const Duration(milliseconds: 250),
            curve: Curves.easeOut,
          );
        }
      });
    } catch (e) {
      if (!mounted) return;
      setState(() => _sending = false);
      AppHelpers.showSnackBar(context, e.toString(), isError: true);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: Text(widget.customerName),
        actions: [
          IconButton(icon: const Icon(Icons.refresh), onPressed: _loadMessages),
        ],
      ),
      body: Column(
        children: [
          Expanded(
            child: _loading
                ? const LoadingIndicator()
                : _messages.isEmpty
                    ? const Center(child: Text('No messages yet.'))
                    : ListView.builder(
                        controller: _scrollCtrl,
                        padding: const EdgeInsets.all(AppSizes.md),
                        itemCount: _messages.length,
                        itemBuilder: (_, i) {
                          final m = _messages[i];
                          final isSeller = m['sender_role'] == 'seller';
                          return Align(
                            alignment: isSeller ? Alignment.centerRight : Alignment.centerLeft,
                            child: Container(
                              margin: const EdgeInsets.only(bottom: 8),
                              padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
                              constraints: BoxConstraints(
                                maxWidth: MediaQuery.of(context).size.width * 0.75,
                              ),
                              decoration: BoxDecoration(
                                color: isSeller ? AppColors.primary : Colors.white,
                                borderRadius: BorderRadius.circular(14),
                                border: isSeller ? null : Border.all(color: AppColors.border),
                              ),
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Text(
                                    (m['message'] ?? '').toString(),
                                    style: TextStyle(
                                      color: isSeller ? Colors.white : AppColors.textPrimary,
                                      fontSize: 14,
                                    ),
                                  ),
                                  const SizedBox(height: 4),
                                  Text(
                                    (m['created_at'] ?? '').toString(),
                                    style: TextStyle(
                                      color: isSeller ? Colors.white70 : AppColors.textMuted,
                                      fontSize: 10,
                                    ),
                                  ),
                                ],
                              ),
                            ),
                          );
                        },
                      ),
          ),
          SafeArea(
            child: Container(
              padding: const EdgeInsets.fromLTRB(12, 8, 12, 8),
              decoration: const BoxDecoration(
                color: Colors.white,
                border: Border(top: BorderSide(color: AppColors.border)),
              ),
              child: Row(
                children: [
                  Expanded(
                    child: TextField(
                      controller: _msgCtrl,
                      textInputAction: TextInputAction.send,
                      onSubmitted: (_) => _send(),
                      decoration: const InputDecoration(
                        hintText: 'Reply to buyer...',
                        border: OutlineInputBorder(),
                        contentPadding: EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                      ),
                    ),
                  ),
                  const SizedBox(width: 8),
                  IconButton.filled(
                    onPressed: _sending ? null : _send,
                    icon: _sending
                        ? const SizedBox(
                            width: 18,
                            height: 18,
                            child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white),
                          )
                        : const Icon(Icons.send),
                  ),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }
}
