// API service for managing and sending school-wide announcements from Web Admin.
import 'dart:convert';
import 'package:http/http.dart' as http;
import '../core/api_config.dart';
import '../models/announcement_model.dart';
import 'auth_service.dart';

class AnnouncementService {
  static Future<Map<String, String>> _headers() async {
    final token = await AuthService.getToken();
    return {
      'Content-Type': 'application/json',
      'Accept': 'application/json',
      if (token != null) 'Authorization': 'Bearer $token',
    };
  }

  static Future<List<AnnouncementModel>> getAnnouncements() async {
    try {
      final response = await http
          .get(Uri.parse(ApiConfig.announcementsUrl), headers: await _headers())
          .timeout(const Duration(seconds: 12));
      if (response.statusCode == 200) {
        final Map<String, dynamic> body = jsonDecode(response.body);
        if (body['status'] == true && body['data'] is List) {
          return (body['data'] as List)
              .map((e) => AnnouncementModel.fromJson(Map<String, dynamic>.from(e)))
              .toList();
        }
      }
      return [];
    } catch (_) {
      return [];
    }
  }

  static Future<List<String>> getDepartments() async {
    try {
      final response = await http
          .get(Uri.parse(ApiConfig.departmentsUrl), headers: await _headers())
          .timeout(const Duration(seconds: 10));
      if (response.statusCode == 200) {
        final Map<String, dynamic> body = jsonDecode(response.body);
        if (body['status'] == true && body['data'] is List) {
          return List<String>.from(body['data'].map((e) => e.toString()));
        }
      }
      return [];
    } catch (_) {
      return [];
    }
  }

  static Future<List<Map<String, dynamic>>> getClasses() async {
    try {
      final response = await http
          .get(Uri.parse(ApiConfig.classesUrl), headers: await _headers())
          .timeout(const Duration(seconds: 10));
      if (response.statusCode == 200) {
        final Map<String, dynamic> body = jsonDecode(response.body);
        if (body['status'] == true && body['data'] is List) {
          return List<Map<String, dynamic>>.from(
            (body['data'] as List).map((e) => Map<String, dynamic>.from(e)),
          );
        }
      }
      return [];
    } catch (_) {
      return [];
    }
  }

  static Future<Map<String, dynamic>> sendAnnouncement({
    required String title,
    required String body,
    required String targetRole,
    String? targetDepartment,
    int? targetYearLevel,
    int? targetClassId,
    String? targetGeneration,
  }) async {
    try {
      final Map<String, dynamic> payload = {
        'title': title.trim(),
        'body': body.trim(),
        'target_role': targetRole,
      };
      if (targetDepartment != null && targetDepartment.trim().isNotEmpty) {
        payload['target_department'] = targetDepartment.trim();
      }
      if (targetYearLevel != null) {
        payload['target_year_level'] = targetYearLevel;
      }
      if (targetClassId != null) {
        payload['target_class_id'] = targetClassId;
      }
      if (targetGeneration != null && targetGeneration.trim().isNotEmpty) {
        payload['target_generation'] = targetGeneration.trim();
      }
      final response = await http
          .post(
            Uri.parse(ApiConfig.announcementsUrl),
            headers: await _headers(),
            body: jsonEncode(payload),
          )
          .timeout(const Duration(seconds: 20));
      final Map<String, dynamic> data = jsonDecode(response.body);
      return {
        'success': response.statusCode == 201 && data['status'] == true,
        'message': data['message'] ?? 'មិនអាចផ្ញើសេចក្ដីជូនដំណឹងបានទេ',
        'data': data['data'],
      };
    } catch (e) {
      return {
        'success': false,
        'message': 'មានបញ្ហាក្នុងការតភ្ជាប់ទៅ Server',
      };
    }
  }

  static Future<bool> deleteAnnouncement(int id) async {
    try {
      final response = await http
          .delete(
            Uri.parse(ApiConfig.announcementDetailUrl(id)),
            headers: await _headers(),
          )
          .timeout(const Duration(seconds: 10));
      return response.statusCode == 200;
    } catch (_) {
      return false;
    }
  }
}
