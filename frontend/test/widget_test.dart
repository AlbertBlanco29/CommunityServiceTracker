import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:frontend/main.dart';
import 'package:frontend/services/api_service.dart';

void main() {
  testWidgets('Community Service Tracker login page loads',
      (WidgetTester tester) async {
    await tester.pumpWidget(const CommunityServiceApp());

    expect(find.text('Community Service'), findsOneWidget);
    expect(find.text('Welcome back'), findsOneWidget);
    expect(find.text('Sign In'), findsOneWidget);
  });

  testWidgets('SEC02 expired-session notice is shown on the sign-in page',
      (WidgetTester tester) async {
    const notice = 'Your session has expired. Please sign in again.';

    await tester.pumpWidget(
      const MaterialApp(home: LoginScreen(notice: notice)),
    );

    expect(find.text(notice), findsOneWidget);
  });

  testWidgets('VAL01 empty sign-in shows a validation message without calling the API',
      (WidgetTester tester) async {
    tester.view.physicalSize = const Size(1200, 1600);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);

    await tester.pumpWidget(const CommunityServiceApp());

    await tester.tap(find.text('Sign In'));
    await tester.pump();

    expect(find.text('Please complete all fields.'), findsOneWidget);
  });

  testWidgets('VAL04 service-hour form blocks invalid hours and empty description',
      (WidgetTester tester) async {
    tester.view.physicalSize = const Size(1200, 1600);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);

    await tester.pumpWidget(
      const MaterialApp(
        home: ServiceHourFormPage(
          reservation: {
            'id': 1,
            'activity': {'title': 'Coastal Clean-up', 'estimated_hours': 4},
          },
        ),
      ),
    );

    await tester.enterText(find.byType(TextFormField).first, '0');
    await tester.tap(find.text('Submit for Approval'));
    await tester.pump();

    expect(find.text('Enter a value greater than 0 and no more than 24.'), findsOneWidget);
    expect(find.text('Please describe the service completed.'), findsOneWidget);

    await tester.enterText(find.byType(TextFormField).first, '1.005');
    await tester.tap(find.text('Submit for Approval'));
    await tester.pump();

    expect(find.text('Use a number with at most 2 decimal places, e.g. 3.5'), findsOneWidget);
  });

  test('D-07 network failures show a friendly message without internal URLs', () {
    final message = friendlyError(
      Exception('ClientException: Failed to fetch, uri=http://127.0.0.1:8000/api/activities'),
    );

    expect(message, 'Cannot reach the server right now. Check your connection and try again.');
    expect(message.contains('127.0.0.1'), isFalse);
    expect(friendlyError(const ApiException(403, 'You do not have permission to perform this action.')),
        'You do not have permission to perform this action.');
  });

  for (final size in const [Size(375, 812), Size(768, 1024), Size(1440, 900)]) {
    testWidgets('RESP01 sign-in page renders without overflow at ${size.width.toInt()}x${size.height.toInt()}',
        (WidgetTester tester) async {
      tester.view.physicalSize = size;
      tester.view.devicePixelRatio = 1.0;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);

      await tester.pumpWidget(const CommunityServiceApp());
      await tester.pumpAndSettle();

      expect(tester.takeException(), isNull);
      expect(find.text('Sign In'), findsOneWidget);
    });
  }
}
