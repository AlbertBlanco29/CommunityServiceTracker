# Community Service Hours Tracker: Flutter Web client

```bash
flutter pub get
flutter run -d chrome --web-port 5050 --dart-define=API_BASE_URL=https://backend.test/api
flutter test
```

- `lib/services/api_service.dart`: API client (in-memory session, expiry handling, bounded retry)
- `lib/validators.dart`: client validation rules that mirror the Laravel rules
- `test/`: validator, API-client state and widget/responsive tests

Full setup, configuration and evidence instructions: see the repository [README](../README.md).
