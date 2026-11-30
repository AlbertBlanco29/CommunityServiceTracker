// Week 14/15: client-side validation rules.
//
// These mirror the Laravel validation rules so the user gets the same
// answer before and after submission. The server remains the authority:
// these checks improve feedback, they are not a security control.

const double maxServiceHours = 24;
const int maxDescriptionLength = 2000;
const int minRejectionReasonLength = 5;
const int maxRejectionReasonLength = 1000;

final RegExp _twoDecimalNumber = RegExp(r'^\d+(\.\d{1,2})?$');

/// Server rule: required|numeric|decimal:0,2|gt:0|max:24
String? validateServiceHours(String? value) {
  final text = (value ?? '').trim();

  if (text.isEmpty) {
    return 'Enter the number of hours completed.';
  }

  if (!_twoDecimalNumber.hasMatch(text)) {
    return 'Use a number with at most 2 decimal places, e.g. 3.5';
  }

  final parsed = double.parse(text);

  if (parsed <= 0 || parsed > maxServiceHours) {
    return 'Enter a value greater than 0 and no more than 24.';
  }

  return null;
}

/// Server rule: required|string|max:2000
String? validateServiceDescription(String? value) {
  final text = (value ?? '').trim();

  if (text.isEmpty) {
    return 'Please describe the service completed.';
  }

  if (text.length > maxDescriptionLength) {
    return 'Keep the description under $maxDescriptionLength characters.';
  }

  return null;
}

/// Server rule: required|string|min:5|max:1000
String? validateRejectionReason(String? value) {
  final text = (value ?? '').trim();

  if (text.length < minRejectionReasonLength) {
    return 'Please enter a reason of at least $minRejectionReasonLength characters.';
  }

  if (text.length > maxRejectionReasonLength) {
    return 'Keep the reason under $maxRejectionReasonLength characters.';
  }

  return null;
}
