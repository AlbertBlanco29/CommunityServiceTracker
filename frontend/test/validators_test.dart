// Week 15: client validation boundaries. These mirror the Laravel rules
// (see backend ServiceHourWorkflowTest VAL04-VAL06) so both layers agree.

import 'package:flutter_test/flutter_test.dart';
import 'package:frontend/validators.dart';

void main() {
  group('VAL04/VAL05 service hours', () {
    final cases = <String, bool>{
      '': false,
      'abc': false,
      '0': false,
      '-1': false,
      '0.001': false, // D-03: would be stored as 0.00 by the database
      '0.01': true,
      '0.5': true,
      '3.25': true,
      '24': true,
      '24.01': false,
      '25': false,
    };

    cases.forEach((input, accepted) {
      test('"$input" is ${accepted ? 'accepted' : 'rejected'}', () {
        final result = validateServiceHours(input);
        expect(result == null, accepted, reason: 'message: $result');
      });
    });
  });

  group('VAL06 description and rejection reason', () {
    test('empty description is rejected', () {
      expect(validateServiceDescription('   '), isNotNull);
    });

    test('2000 characters is accepted, 2001 is rejected', () {
      expect(validateServiceDescription('x' * 2000), isNull);
      expect(validateServiceDescription('x' * 2001), isNotNull);
    });

    test('rejection reason needs at least 5 characters', () {
      expect(validateRejectionReason('no'), isNotNull);
      expect(validateRejectionReason('Missing signature'), isNull);
    });
  });
}
