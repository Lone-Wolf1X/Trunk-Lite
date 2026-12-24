import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import '../../../../core/constants/app_colors.dart';
import '../../../../core/constants/app_sizes.dart';
import '../../../../core/utils/helpers.dart';
import '../../../../core/utils/validators.dart';
import '../../../../shared/widgets/app_button.dart';
import '../../../../shared/widgets/app_text_field.dart';
import '../../../../shared/widgets/empty_state.dart';
import '../../../../shared/widgets/loading_indicator.dart';
import '../../data/profile_models.dart';
import '../providers/profile_provider.dart';

class AddressBookScreen extends StatefulWidget {
  const AddressBookScreen({super.key});

  @override
  State<AddressBookScreen> createState() => _AddressBookScreenState();
}

class _AddressBookScreenState extends State<AddressBookScreen> {
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) {
        context.read<ProfileProvider>().loadAddresses();
      }
    });
  }

  void _openForm([Address? existing]) {
    showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      builder: (_) => _AddressFormModal(existing: existing),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('My Addresses')),
      floatingActionButton: FloatingActionButton.extended(
        onPressed: () => _openForm(),
        icon: const Icon(Icons.add),
        label: const Text('Add'),
      ),
      body: Consumer<ProfileProvider>(
        builder: (context, provider, _) {
          if (provider.isLoading && provider.addresses.isEmpty) {
            return const LoadingIndicator();
          }
          if (provider.addresses.isEmpty) {
            return EmptyState(
              icon: Icons.location_off_outlined,
              title: 'No saved addresses',
              actionLabel: 'Add Address',
              onAction: () => _openForm(),
            );
          }

          return ListView.separated(
            padding: const EdgeInsets.all(AppSizes.lg),
            itemCount: provider.addresses.length,
            separatorBuilder: (_, __) => const SizedBox(height: AppSizes.sm),
            itemBuilder: (_, i) {
              final a = provider.addresses[i];
              return Card(
                child: ListTile(
                  title: Row(
                    children: [
                      Text(a.label, style: const TextStyle(fontWeight: FontWeight.w700)),
                      if (a.isDefault) ...[
                        const SizedBox(width: 8),
                        Container(
                          padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 2),
                          decoration: BoxDecoration(
                            color: AppColors.successLight,
                            borderRadius: BorderRadius.circular(4),
                          ),
                          child: const Text('Default', style: TextStyle(fontSize: 10, color: AppColors.success)),
                        ),
                      ],
                    ],
                  ),
                  subtitle: Text('${a.fullName} • ${a.phone}\n${a.addressLine1}, ${a.city}, ${a.province}'),
                  isThreeLine: true,
                  trailing: PopupMenuButton<String>(
                    onSelected: (val) async {
                      if (val == 'edit') {
                        _openForm(a);
                      } else if (val == 'delete') {
                        final ok = await AppHelpers.showConfirmDialog(context, 'Delete Address', 'Delete this address?');
                        if (ok && context.mounted) {
                          await provider.deleteAddress(a.addressId);
                        }
                      }
                    },
                    itemBuilder: (_) => const [
                      PopupMenuItem(value: 'edit', child: Text('Edit')),
                      PopupMenuItem(value: 'delete', child: Text('Delete')),
                    ],
                  ),
                ),
              );
            },
          );
        },
      ),
    );
  }
}

class _AddressFormModal extends StatefulWidget {
  final Address? existing;

  const _AddressFormModal({this.existing});

  @override
  State<_AddressFormModal> createState() => _AddressFormModalState();
}

class _AddressFormModalState extends State<_AddressFormModal> {
  final _formKey = GlobalKey<FormState>();
  final _labelCtrl = TextEditingController(text: 'Home');
  final _nameCtrl = TextEditingController();
  final _phoneCtrl = TextEditingController();
  final _addrCtrl = TextEditingController();
  final _cityCtrl = TextEditingController();
  String _province = 'Bagmati';
  bool _isDefault = false;

  static const _provinces = ['Koshi', 'Madhesh', 'Bagmati', 'Gandaki', 'Lumbini', 'Karnali', 'Sudurpashchim'];

  @override
  void initState() {
    super.initState();
    final e = widget.existing;
    if (e != null) {
      _labelCtrl.text = e.label;
      _nameCtrl.text = e.fullName;
      _phoneCtrl.text = e.phone;
      _addrCtrl.text = e.addressLine1;
      _cityCtrl.text = e.city;
      if (_provinces.contains(e.province)) _province = e.province;
      _isDefault = e.isDefault;
    }
  }

  @override
  void dispose() {
    _labelCtrl.dispose();
    _nameCtrl.dispose();
    _phoneCtrl.dispose();
    _addrCtrl.dispose();
    _cityCtrl.dispose();
    super.dispose();
  }

  Future<void> _save() async {
    if (!_formKey.currentState!.validate()) return;
    final addr = Address(
      addressId: widget.existing?.addressId ?? 0,
      label: _labelCtrl.text.trim(),
      fullName: _nameCtrl.text.trim(),
      phone: _phoneCtrl.text.trim(),
      province: _province,
      district: _cityCtrl.text.trim(),
      city: _cityCtrl.text.trim(),
      addressLine1: _addrCtrl.text.trim(),
      isDefault: _isDefault,
    );
    final err = await context.read<ProfileProvider>().saveAddress(addr, editId: widget.existing?.addressId);
    if (!mounted) return;
    if (err != null) {
      AppHelpers.showSnackBar(context, err, isError: true);
    } else {
      Navigator.of(context).pop();
    }
  }

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: EdgeInsets.only(
        left: AppSizes.lg,
        right: AppSizes.lg,
        top: AppSizes.lg,
        bottom: MediaQuery.of(context).viewInsets.bottom + AppSizes.lg,
      ),
      child: SingleChildScrollView(
        child: Form(
          key: _formKey,
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Text(widget.existing == null ? 'Add Address' : 'Edit Address', style: const TextStyle(fontSize: AppSizes.fontLg, fontWeight: FontWeight.w700)),
              const SizedBox(height: AppSizes.md),
              AppTextField(controller: _labelCtrl, label: 'Label (Home/Office)', validator: (v) => Validators.required(v, 'Label')),
              const SizedBox(height: AppSizes.sm),
              AppTextField(controller: _nameCtrl, label: 'Recipient Name', validator: (v) => Validators.required(v, 'Name')),
              const SizedBox(height: AppSizes.sm),
              AppTextField(controller: _phoneCtrl, label: 'Mobile (98XXXXXXXX)', keyboardType: TextInputType.phone, validator: Validators.phone),
              const SizedBox(height: AppSizes.sm),
              AppTextField(controller: _addrCtrl, label: 'Street / Location', validator: (v) => Validators.required(v, 'Location')),
              const SizedBox(height: AppSizes.sm),
              AppTextField(controller: _cityCtrl, label: 'City / Municipality', validator: (v) => Validators.required(v, 'City')),
              const SizedBox(height: AppSizes.sm),
              DropdownButtonFormField<String>(
                value: _province,
                decoration: const InputDecoration(labelText: 'Province'),
                items: _provinces.map((p) => DropdownMenuItem(value: p, child: Text(p))).toList(),
                onChanged: (v) => setState(() => _province = v ?? 'Bagmati'),
              ),
              SwitchListTile(
                contentPadding: EdgeInsets.zero,
                title: const Text('Set as default address'),
                value: _isDefault,
                onChanged: (v) => setState(() => _isDefault = v),
              ),
              const SizedBox(height: AppSizes.md),
              AppButton(label: 'Save Address', onPressed: _save),
            ],
          ),
        ),
      ),
    );
  }
}
