// Week 15: Flutter Web state tests for the API client, using a fake HTTP
// client (package:http/testing.dart) instead of the real backend.

import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:frontend/services/api_service.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';

http.Response jsonResponse(Object body, int status) => http.Response(
      jsonEncode(body),
      status,
      headers: {'content-type': 'application/json'},
    );

Map<String, dynamic> loginBody({DateTime? expiresAt}) => {
      'message': 'Login successful.',
      'token': '1|controlled-test-token',
      'expires_at': (expiresAt ??
              DateTime.now().toUtc().add(const Duration(hours: 2)))
          .toIso8601String(),
      'user': {
        'id': 1,
        'name': 'Test Student',
        'email': 'student1@test.local',
        'role': 'student',
      },
    };

bool isLogin(http.Request request) => request.url.path.endsWith('/login');

Future<void> signIn(ApiService api) =>
    api.login(email: 'student1@test.local', password: 'not-a-real-password');

void main() {
  group('SEC02/SEC03 session handling', () {
    test('login keeps the token in memory with its expiry', () async {
      final api = ApiService.forTesting(
        MockClient((request) async => jsonResponse(loginBody(), 200)),
      );

      await signIn(api);

      expect(api.isAuthenticated, isTrue);
      expect(api.sessionExpiresAt, isNotNull);
    });

    test('a 401 on an authenticated call clears the session', () async {
      final api = ApiService.forTesting(MockClient((request) async {
        if (isLogin(request)) return jsonResponse(loginBody(), 200);
        return jsonResponse({
          'message': 'Your session is missing, invalid, or has expired. Please sign in again.',
          'code': 'unauthenticated',
        }, 401);
      }));

      await signIn(api);

      await expectLater(
        api.getActivities(),
        throwsA(isA<SessionExpiredException>()),
      );
      expect(api.isAuthenticated, isFalse);
    });

    test('an already-expired session is not sent to the server', () async {
      var protectedCalls = 0;
      final api = ApiService.forTesting(MockClient((request) async {
        if (isLogin(request)) {
          return jsonResponse(
            loginBody(
              expiresAt: DateTime.now().toUtc().subtract(const Duration(minutes: 1)),
            ),
            200,
          );
        }
        protectedCalls++;
        return jsonResponse({'data': <Object>[]}, 200);
      }));

      await signIn(api);

      await expectLater(
        api.getActivities(),
        throwsA(isA<SessionExpiredException>()),
      );
      expect(protectedCalls, 0);
    });

    test('wrong credentials show the server message, not a session error', () async {
      final api = ApiService.forTesting(MockClient(
        (request) async => jsonResponse({'message': 'Invalid email or password.'}, 401),
      ));

      try {
        await signIn(api);
        fail('login should have thrown');
      } on ApiException catch (e) {
        expect(e, isNot(isA<SessionExpiredException>()));
        expect(e.statusCode, 401);
        expect(e.message, 'Invalid email or password.');
      }
    });

    test('a 403 forbidden response keeps the session and reports the reason', () async {
      final api = ApiService.forTesting(MockClient((request) async {
        if (isLogin(request)) return jsonResponse(loginBody(), 200);
        return jsonResponse({
          'message': 'You do not have permission to perform this action.',
          'code': 'forbidden',
        }, 403);
      }));

      await signIn(api);

      await expectLater(
        api.createActivity({'title': 'x'}),
        throwsA(isA<ApiException>().having((e) => e.statusCode, 'statusCode', 403)),
      );
      expect(api.isAuthenticated, isTrue);
    });

    test('the bearer token is sent on protected calls', () async {
      String? authorization;
      final api = ApiService.forTesting(MockClient((request) async {
        if (isLogin(request)) return jsonResponse(loginBody(), 200);
        authorization = request.headers['Authorization'];
        return jsonResponse({'data': <Object>[]}, 200);
      }));

      await signIn(api);
      await api.getActivities();

      expect(authorization, 'Bearer 1|controlled-test-token');
    });
  });

  group('REL01-REL03 reservation retry automation', () {
    test('retries a 503 once with the same request key and recovers', () async {
      final keys = <String>[];
      final attempts = <String?>[];
      final api = ApiService.forTesting(MockClient((request) async {
        if (isLogin(request)) return jsonResponse(loginBody(), 200);
        final body = jsonDecode(request.body) as Map<String, dynamic>;
        keys.add(body['request_key'] as String);
        attempts.add(request.headers['X-Automation-Attempt']);

        if (attempts.length == 1) {
          return jsonResponse({'message': 'Temporary failure. Retrying.', 'retryable': true}, 503);
        }
        return jsonResponse({
          'message': 'Activity reservation recovered successfully after retry.',
          'recovered': true,
          'data': {'id': 5},
        }, 201);
      }));

      await signIn(api);
      final result = await api.reserveActivity(7);

      expect(result['recovered'], isTrue);
      expect(attempts, ['1', '2']);
      expect(keys.toSet(), hasLength(1));
    });

    test('stops after three attempts and reports the failure', () async {
      var calls = 0;
      final api = ApiService.forTesting(MockClient((request) async {
        if (isLogin(request)) return jsonResponse(loginBody(), 200);
        calls++;
        return jsonResponse({'message': 'Maximum retry attempts reached.', 'retryable': calls < 3}, 503);
      }));

      await signIn(api);

      await expectLater(
        api.reserveActivity(7),
        throwsA(isA<ApiException>().having((e) => e.statusCode, 'statusCode', 503)),
      );
      expect(calls, 3);
    });

    test('does not retry a business-rule refusal (409)', () async {
      var calls = 0;
      final api = ApiService.forTesting(MockClient((request) async {
        if (isLogin(request)) return jsonResponse(loginBody(), 200);
        calls++;
        return jsonResponse({'message': 'This activity is already full.', 'retryable': false}, 409);
      }));

      await signIn(api);

      await expectLater(
        api.reserveActivity(7),
        throwsA(isA<ApiException>().having((e) => e.message, 'message', 'This activity is already full.')),
      );
      expect(calls, 1);
    });
  });

  group('FR07 progress', () {
    test('progress summary is parsed', () async {
      final api = ApiService.forTesting(MockClient((request) async {
        if (isLogin(request)) return jsonResponse(loginBody(), 200);
        return jsonResponse({
          'data': {'required_hours': 40, 'approved_hours': 15.5, 'remaining_hours': 24.5, 'completed': false},
        }, 200);
      }));

      await signIn(api);
      final progress = await api.getProgress();

      expect(progress['remaining_hours'], 24.5);
      expect(progress['completed'], isFalse);
    });
  });
}
