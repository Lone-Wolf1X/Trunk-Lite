import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';
import '../../core/constants/api_endpoints.dart';
import '../../core/constants/app_colors.dart';

class AboutScreen extends StatelessWidget {
  const AboutScreen({super.key});

  Future<void> _open(String url) async {
    final uri = Uri.parse(url);
    await launchUrl(uri, mode: LaunchMode.externalApplication);
  }

  @override
  Widget build(BuildContext context) {
    final base = ApiEndpoints.assetBaseUrl;
    return Scaffold(
      appBar: AppBar(title: const Text('About Trunk')),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          Card(
            shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
            child: Padding(
              padding: const EdgeInsets.all(20),
              child: Column(
                children: [
                  const Text('TRUNK', style: TextStyle(fontSize: 28, fontWeight: FontWeight.w800, color: AppColors.primary)),
                  const SizedBox(height: 6),
                  Container(
                    padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 4),
                    decoration: BoxDecoration(
                      color: AppColors.primary.withOpacity(0.1),
                      borderRadius: BorderRadius.circular(20),
                    ),
                    child: const Text('Made in Nepal 🇳🇵', style: TextStyle(fontWeight: FontWeight.w700, color: AppColors.primary)),
                  ),
                  const SizedBox(height: 12),
                  const Text(
                    'Curated gift hampers, beauty, fashion & Nepal essentials delivered across Nepal.',
                    textAlign: TextAlign.center,
                  ),
                  const SizedBox(height: 10),
                  const Text('Version 1.0.0', style: TextStyle(color: Colors.grey, fontSize: 12)),
                ],
              ),
            ),
          ),
          const SizedBox(height: 12),
          Card(
            shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
            child: Column(
              children: [
                ListTile(
                  leading: const Icon(Icons.business_outlined, color: AppColors.primary),
                  title: const Text('Developed & Managed by NextGen Innovations'),
                  subtitle: const Text('https://nextgeninnovations.com.np/'),
                  trailing: const Icon(Icons.open_in_new, size: 18),
                  onTap: () => _open('https://nextgeninnovations.com.np/'),
                ),
                const Divider(height: 1),
                ListTile(
                  leading: const Icon(Icons.info_outline),
                  title: const Text('About Trunk (Web)'),
                  trailing: const Icon(Icons.open_in_new, size: 18),
                  onTap: () => _open('$base/legal/about.php'),
                ),
                const Divider(height: 1),
                ListTile(
                  leading: const Icon(Icons.support_agent_outlined),
                  title: const Text('Contact & Report an Issue'),
                  trailing: const Icon(Icons.open_in_new, size: 18),
                  onTap: () => _open('$base/legal/contact.php'),
                ),
                const Divider(height: 1),
                ListTile(
                  leading: const Icon(Icons.description_outlined),
                  title: const Text('Terms & Conditions'),
                  trailing: const Icon(Icons.open_in_new, size: 18),
                  onTap: () => _open('$base/legal/terms.php'),
                ),
                const Divider(height: 1),
                ListTile(
                  leading: const Icon(Icons.privacy_tip_outlined),
                  title: const Text('Privacy Policy'),
                  trailing: const Icon(Icons.open_in_new, size: 18),
                  onTap: () => _open('$base/legal/privacy.php'),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}
