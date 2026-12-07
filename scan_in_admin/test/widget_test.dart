import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:scan_in_admin/core/app_routes.dart';
import 'package:scan_in_admin/main.dart';
import 'package:scan_in_admin/models/announcement_model.dart';
import 'package:scan_in_admin/models/attendance_audit_log_model.dart';
import 'package:scan_in_admin/models/leave_request_model.dart';

void main() {
  testWidgets('ScanInAdminApp smoke test renders login route', (WidgetTester tester) async {
    await tester.pumpWidget(const ScanInAdminApp(initialRoute: AppRoutes.login));
    expect(find.byType(ScanInAdminApp), findsOneWidget);
    expect(find.byType(MaterialApp), findsOneWidget);
  });

  test('Admin models parse JSON cleanly', () {
    final ann = AnnouncementModel.fromJson({
      'id': 1,
      'title': 'Notice',
      'body': 'Body',
      'target_role': 'all',
      'target_class_id': 10,
      'target_class_name': 'Python',
      'sent_count': 5,
      'sender_name': 'Admin',
      'sender_role': 'admin',
      'is_read': false,
    });
    expect(ann.targetClassId, 10);
    expect(ann.targetClassName, 'Python');

    final leave = LeaveRequestModel.fromJson({
      'id': 2,
      'user_id': 3,
      'student_name': 'Student A',
      'class_id': 4,
      'class_name': 'Mobile App',
      'subject_code': 'MOB401',
      'leave_date': '2026-12-08',
      'reason': 'Sick',
      'status': 'pending',
    });
    expect(leave.status, 'pending');

    final log = AttendanceAuditLogModel.fromJson({
      'id': 5,
      'class_name': 'Mobile App',
      'subject_code': 'MOB401',
      'student_name': 'Student A',
      'student_code': 'IT20-001',
      'changed_by_name': 'Lecturer X',
      'changed_by_role': 'lecturer',
      'old_status': 'absent',
      'new_status': 'excused',
    });
    expect(log.oldStatus, 'absent');
    expect(log.newStatus, 'excused');
  });
}
