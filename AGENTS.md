# Ismenos Development Instructions

Build Ismenos as a self-hosted, Android-friendly, NFC-first water intake tracker.

Stack:
- CodeIgniter 4 backend
- PHP 8.3+
- MariaDB
- Vue 3 + TypeScript + Tailwind + ECharts frontend in /frontend
- Docker Compose deployment
- Apprise notifications

Rules:
- Do not hard-code domains.
- Use APP_BASE_URL for generated URLs.
- NFC URLs must be short: /s/{token}
- Store only hashed NFC tokens.
- Intake events are immutable source of truth.
- Use soft undo instead of destructive deletion where possible.
- Keep CodeIgniter public entrypoint in /public.
- Keep business logic in services:
  - IntakeService
  - NfcService
  - StatsService
  - NotificationService
- Add migrations for all schema changes.
- Keep README and docs updated.