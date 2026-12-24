import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:provider/provider.dart';
import '../../../../core/constants/app_sizes.dart';
import '../../../../core/utils/helpers.dart';
import '../../../../core/utils/validators.dart';
import '../../../../shared/widgets/app_button.dart';
import '../../../../shared/widgets/app_text_field.dart';
import '../providers/profile_provider.dart';

class EditProfileScreen extends StatefulWidget {
  const EditProfileScreen({super.key});

  @override
  State<EditProfileScreen> createState() => _EditProfileScreenState();
}

class _EditProfileScreenState extends State<EditProfileScreen> {
  final _formKey = GlobalKey<FormState>();
  final _nameCtrl = TextEditingController();
  final _phoneCtrl = TextEditingController();

  @override
  void initState() {
    super.initState();
    final p = context.read<ProfileProvider>().profile;
    if (p != null) {
      _nameCtrl.text = p.fullName;
      _phoneCtrl.text = p.phone;
    }
  }

  @override
  void dispose() {
    _nameCtrl.dispose();
    _phoneCtrl.dispose();
    super.dispose();
  }

  Future<void> _save() async {
    if (!_formKey.currentState!.validate()) return;
    final err = await context.read<ProfileProvider>().updateProfile(_nameCtrl.text, _phoneCtrl.text);
    if (!mounted) return;
    if (err != null) {
      AppHelpers.showSnackBar(context, err, isError: true);
    } else {
      AppHelpers.showSnackBar(context, 'Profile updated.');
      context.pop();
    }
  }

  @override
  Widget build(BuildContext context) {
    final loading = context.watch<ProfileProvider>().isLoading;

    return Scaffold(
      appBar: AppBar(title: const Text('Edit Profile')),
      body: Padding(
        padding: const EdgeInsets.all(AppSizes.lg),
        child: Form(
          key: _formKey,
          child: Column(
            children: [
              AppTextField(
                controller: _nameCtrl,
                label: 'Full Name',
                validator: (v) => Validators.required(v, 'Full name'),
              ),
              const SizedBox(height: AppSizes.md),
              AppTextField(
                controller: _phoneCtrl,
                label: 'Mobile (98XXXXXXXX)',
                keyboardType: TextInputType.phone,
                validator: Validators.phone,
              ),
              const SizedBox(height: AppSizes.xl),
              AppButton(label: 'Save Changes', isLoading: loading, onPressed: _save),
            ],
          ),
        ),
      ),
    );
  }
}
