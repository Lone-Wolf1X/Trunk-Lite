import 'dart:async';
import 'package:dio/dio.dart';
import 'package:flutter/foundation.dart';
import '../constants/api_endpoints.dart';
import '../constants/app_strings.dart';
import '../storage/secure_storage.dart';
import 'api_exception.dart';

class ApiClient {
  ApiClient._internal() {
    _dio = Dio(
      BaseOptions(
        baseUrl: ApiEndpoints.baseUrl,
        connectTimeout: const Duration(seconds: 12),
        receiveTimeout: const Duration(seconds: 18),
        sendTimeout: const Duration(seconds: 18),
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
        },
      ),
    );

    _dio.interceptors.add(
      InterceptorsWrapper(
        onRequest: (options, handler) async {
          options.headers['X-Trace-Id'] = 'app-${DateTime.now().microsecondsSinceEpoch}';
          final token = await SecureStorage.getToken();
          if (token != null && token.isNotEmpty) {
            options.headers['Authorization'] = 'Bearer $token';
          }
          handler.next(options);
        },
        onError: (error, handler) async {
          final status = error.response?.statusCode;
          final requestOptions = error.requestOptions;

          if (status == 401 &&
              requestOptions.path != ApiEndpoints.authRefresh &&
              requestOptions.extra['retried'] != true) {
            final newToken = await _tryRefreshToken();
            if (newToken != null) {
              requestOptions.extra['retried'] = true;
              requestOptions.headers['Authorization'] = 'Bearer $newToken';
              try {
                final retryResponse = await _dio.fetch(requestOptions);
                return handler.resolve(retryResponse);
              } catch (e) {
                return handler.next(error);
              }
            } else {
              await SecureStorage.clearAll();
              onUnauthorized?.call();
            }
          }
          handler.next(error);
        },
      ),
    );
  }

  static final ApiClient instance = ApiClient._internal();
  late final Dio _dio;
  VoidCallback? onUnauthorized;
  Completer<String?>? _refreshCompleter;

  Future<String?> _tryRefreshToken() async {
    if (_refreshCompleter != null) {
      return _refreshCompleter!.future;
    }
    _refreshCompleter = Completer<String?>();
    try {
      final refresh = await SecureStorage.getRefreshToken();
      if (refresh == null || refresh.isEmpty) {
        _refreshCompleter!.complete(null);
        return null;
      }
      final res = await Dio(BaseOptions(baseUrl: ApiEndpoints.baseUrl)).post(
        ApiEndpoints.authRefresh,
        data: {'refresh_token': refresh},
      );
      final token = res.data is Map ? res.data['token'] as String? : null;
      if (token != null && token.isNotEmpty) {
        await SecureStorage.saveToken(token);
        _refreshCompleter!.complete(token);
        return token;
      }
      _refreshCompleter!.complete(null);
      return null;
    } catch (_) {
      _refreshCompleter!.complete(null);
      return null;
    } finally {
      _refreshCompleter = null;
    }
  }

  ApiException _mapError(DioException e) {
    if (e.type == DioExceptionType.connectionTimeout ||
        e.type == DioExceptionType.receiveTimeout ||
        e.type == DioExceptionType.sendTimeout) {
      return const ApiException(message: AppStrings.timeoutError);
    }
    if (e.type == DioExceptionType.connectionError) {
      return const ApiException(message: AppStrings.networkError);
    }
    final status = e.response?.statusCode;
    final data = e.response?.data;
    if (data is Map<String, dynamic>) {
      return ApiException(
        statusCode: status,
        message: (data['message'] as String?) ?? AppStrings.genericError,
        errors: data['errors'] is Map<String, dynamic>
            ? data['errors'] as Map<String, dynamic>
            : null,
      );
    }
    return ApiException(
      statusCode: status,
      message: status != null && status >= 500
          ? 'Server error ($status). Please try again.'
          : AppStrings.genericError,
    );
  }

  Future<Response<dynamic>> get(String path, {Map<String, dynamic>? query}) async {
    try {
      return await _dio.get(path, queryParameters: query);
    } on DioException catch (e) {
      throw _mapError(e);
    }
  }

  Future<Response<dynamic>> post(String path, {dynamic data}) async {
    try {
      return await _dio.post(path, data: data);
    } on DioException catch (e) {
      throw _mapError(e);
    }
  }

  Future<Response<dynamic>> put(String path, {dynamic data}) async {
    try {
      return await _dio.put(path, data: data);
    } on DioException catch (e) {
      throw _mapError(e);
    }
  }

  Future<Response<dynamic>> delete(String path) async {
    try {
      return await _dio.delete(path);
    } on DioException catch (e) {
      throw _mapError(e);
    }
  }

  Future<Response<dynamic>> postMultipart(
    String path, {
    Map<String, dynamic>? fields,
    List<MapEntry<String, MultipartFile>>? files,
  }) async {
    try {
      final formData = FormData();
      if (fields != null) {
        fields.forEach((k, v) {
          if (v != null) formData.fields.add(MapEntry(k, v.toString()));
        });
      }
      if (files != null) {
        formData.files.addAll(files);
      }
      return await _dio.post(
        path,
        data: formData,
        options: Options(contentType: 'multipart/form-data'),
      );
    } on DioException catch (e) {
      throw _mapError(e);
    }
  }
}
