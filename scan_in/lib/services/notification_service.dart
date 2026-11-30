// Local notification scheduling service for class reminders (15 minutes before class).
import 'package:flutter/foundation.dart';
import 'package:flutter_local_notifications/flutter_local_notifications.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:timezone/data/latest_all.dart' as tz;
import 'package:timezone/timezone.dart' as tz;
import '../core/app_datetime.dart';
import '../core/app_language.dart';
import '../models/class_model.dart';

class NotificationService {
  static const String _prefKey = 'notifications_enabled';
  static const String _channelId = 'scanin_class_reminders';
  static const String _channelName = 'Class Reminders';
  static const String _channelDesc = 'Notifications 15 minutes before class starts';

  static final FlutterLocalNotificationsPlugin _plugin = FlutterLocalNotificationsPlugin();
  static bool _initialized = false;

  static Future<void> init() async {
    if (_initialized || kIsWeb) return;
    try {
      tz.initializeTimeZones();
      tz.setLocalLocation(tz.getLocation('Asia/Phnom_Penh'));

      const androidInit = AndroidInitializationSettings('@mipmap/ic_launcher');
      const darwinInit = DarwinInitializationSettings(
        requestAlertPermission: true,
        requestBadgePermission: true,
        requestSoundPermission: true,
      );
      const settings = InitializationSettings(
        android: androidInit,
        iOS: darwinInit,
        macOS: darwinInit,
      );

      await _plugin.initialize(settings: settings);
      _initialized = true;
    } catch (_) {}
  }

  static Future<bool> isEnabled() async {
    try {
      final prefs = await SharedPreferences.getInstance();
      return prefs.getBool(_prefKey) ?? true;
    } catch (_) {
      return true;
    }
  }

  static Future<void> setEnabled(bool value) async {
    try {
      final prefs = await SharedPreferences.getInstance();
      await prefs.setBool(_prefKey, value);
    } catch (_) {}
  }

  static Future<bool> requestPermission() async {
    if (kIsWeb) return false;
    await init();
    try {
      final androidImpl = _plugin.resolvePlatformSpecificImplementation<
          AndroidFlutterLocalNotificationsPlugin>();
      if (androidImpl != null) {
        final granted = await androidImpl.requestNotificationsPermission();
        return granted ?? true;
      }
      final iosImpl = _plugin.resolvePlatformSpecificImplementation<
          IOSFlutterLocalNotificationsPlugin>();
      if (iosImpl != null) {
        final granted = await iosImpl.requestPermissions(
          alert: true,
          badge: true,
          sound: true,
        );
        return granted ?? true;
      }
      return true;
    } catch (_) {
      return false;
    }
  }

  static Future<int> syncClassReminders(
    List<ClassModel> classes, {
    required bool enabled,
    bool isLecturer = false,
  }) async {
    if (kIsWeb) return 0;
    await init();
    if (!_initialized) return 0;

    try {
      await _plugin.cancelAll();
    } catch (_) {}

    if (!enabled || classes.isEmpty) return 0;

    final now = DateTime.now();
    int scheduledCount = 0;

    const androidDetails = AndroidNotificationDetails(
      _channelId,
      _channelName,
      channelDescription: _channelDesc,
      importance: Importance.high,
      priority: Priority.high,
    );
    const darwinDetails = DarwinNotificationDetails();
    const details = NotificationDetails(
      android: androidDetails,
      iOS: darwinDetails,
      macOS: darwinDetails,
    );

    for (final c in classes) {
      final startTime = _parseStartTime(c.time);
      if (startTime == null) continue;

      final nextSessionStart = _findNextClassStart(c, startTime, now);
      if (nextSessionStart == null) continue;

      final reminderTime = nextSessionStart.subtract(const Duration(minutes: 15));
      if (!reminderTime.isAfter(now)) continue;

      final tzDate = tz.TZDateTime.from(reminderTime, tz.local);
      final title = isLecturer
          ? AppLanguage.tr('រំលឹកម៉ោងបង្រៀន (១៥ នាទីទៀត)', 'Teaching Reminder (in 15 min)')
          : AppLanguage.tr('រំលឹកម៉ោងរៀន (១៥ នាទីទៀត)', 'Class Reminder (in 15 min)');
      final roomText = c.room.isNotEmpty ? c.room : '-';
      final body = '${c.subjectName} (${c.time}) · ${AppLanguage.tr('បន្ទប់', 'Room')} $roomText';

      try {
        await _plugin.zonedSchedule(
          id: c.id,
          title: title,
          body: body,
          scheduledDate: tzDate,
          notificationDetails: details,
          androidScheduleMode: AndroidScheduleMode.inexactAllowWhileIdle,
        );
        scheduledCount++;
      } catch (_) {}
    }

    return scheduledCount;
  }

  static ({int hour, int minute})? _parseStartTime(String timeStr) {
    final match = RegExp(r'(\d{1,2})\s*[:.]\s*(\d{2})').firstMatch(timeStr);
    if (match == null) return null;
    final h = int.tryParse(match.group(1) ?? '');
    final m = int.tryParse(match.group(2) ?? '');
    if (h == null || m == null || h < 0 || h > 23 || m < 0 || m > 59) return null;
    return (hour: h, minute: m);
  }

  static DateTime? _findNextClassStart(
    ClassModel c,
    ({int hour, int minute}) startTime,
    DateTime now,
  ) {
    if (c.classDate != null && c.classDate!.trim().isNotEmpty) {
      final parsed = DateTime.tryParse(c.classDate!.trim());
      if (parsed == null) return null;
      return DateTime(parsed.year, parsed.month, parsed.day, startTime.hour, startTime.minute);
    }

    for (int offset = 0; offset < 14; offset++) {
      final day = DateTime(now.year, now.month, now.day).add(Duration(days: offset));
      if (AppDateTime.matchesClassSchedule(c.dayOfWeek, null, day)) {
        final candidate = DateTime(day.year, day.month, day.day, startTime.hour, startTime.minute);
        if (candidate.subtract(const Duration(minutes: 15)).isAfter(now)) {
          return candidate;
        }
      }
    }
    return null;
  }
}
