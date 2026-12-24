import 'package:flutter/foundation.dart';
import '../../../../core/network/api_exception.dart';
import '../../data/product_repository.dart';
import '../../data/review_models.dart';

class CampaignProvider extends ChangeNotifier {
  final ProductRepository _repo;

  CampaignDetail? _campaignDetail;
  bool _isLoading = false;
  String? _error;

  CampaignDetail? get campaignDetail => _campaignDetail;
  bool get isLoading => _isLoading;
  String? get error => _error;

  CampaignProvider({ProductRepository? repository})
      : _repo = repository ?? ProductRepository();

  Future<void> loadCampaign(String slug) async {
    _isLoading = true;
    _error = null;
    notifyListeners();

    try {
      _campaignDetail = await _repo.getCampaignDetail(slug);
      _isLoading = false;
      notifyListeners();
    } on ApiException catch (e) {
      _error = e.message;
      _isLoading = false;
      notifyListeners();
    } catch (_) {
      _error = 'Failed to load campaign.';
      _isLoading = false;
      notifyListeners();
    }
  }
}
