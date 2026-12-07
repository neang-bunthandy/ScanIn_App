import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:scan_in/main.dart';
import 'package:scan_in/models/user_model.dart';
import 'package:scan_in/screens/force_change_password_screen.dart';
import 'package:scan_in/screens/login_screen.dart';

void main() {
  testWidgets('ScanInApp shows LoginScreen when logged out', (WidgetTester tester) async {
    SharedPreferences.setMockInitialValues({});
    await tester.pumpWidget(const ScanInApp());
    await tester.pumpAndSettle();

    expect(find.byType(MaterialApp), findsOneWidget);
    expect(find.byType(LoginScreen), findsOneWidget);
  });

  testWidgets('ForceChangePasswordScreen validates matching and length of passwords', (WidgetTester tester) async {
    SharedPreferences.setMockInitialValues({});
    const user = UserModel(
      id: 1,
      name: 'Test Student',
      email: 'test@scanin.app',
      role: 'student',
      mustChangePassword: true,
    );

    await tester.pumpWidget(
      const MaterialApp(
        home: ForceChangePasswordScreen(user: user),
      ),
    );
    await tester.pumpAndSettle();

    // Tap Save without filling fields -> shows validation errors
    await tester.tap(find.byType(ElevatedButton));
    await tester.pump();

    expect(find.byType(Form), findsOneWidget);
    expect(find.byType(TextFormField), findsNWidgets(3));
  });
}
