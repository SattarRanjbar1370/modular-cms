# تغییرات

## Unreleased — CI Compatibility Fix — 2026-12-01

### Fixed

- Composer lock resolution is now constrained to the declared PHP 8.3 minimum so both CI matrix versions can install the same lock file.
- GitHub Actions checkout upgraded to `actions/checkout@v5` for the current runner runtime.

## Unreleased — Pre-Phase 2 Quality Baseline — 2026-12-01

### Added

- دستورالعمل دائمی توسعه در `AGENTS.md`؛
- GitHub Actions برای Composer validation، Composer security audit، Pint و PHPUnit روی PHP 8.3 و 8.4؛
- سیاست گسترده‌تر gitignore برای دیتابیس محلی، dump، backup، release archive و secret fileها.

## Unreleased — Phase 1 — 2026-12-01

### Added

- اسکلت مستقل Laravel برای Modular CMS؛
- مستندات محدوده، ممیزی مرجع، معماری، دیتابیس، installer/updater، theme و امنیت؛
- مرزهای اولیه installer، updater، recovery، backup و diagnostics؛
- gitignore و تنظیمات حذف secret، backup، media و release archive؛
- workflow اولیه GitHub Actions برای اعتبارسنجی Composer.

### Not implemented yet

- مدیریت واقعی محتوا، کاربران، رسانه، نظرات، پیام‌ها و آمار؛
- اجرای installer یا updater؛
- schema نهایی و migrationهای production؛
- قالب یا صفحه‌ساز؛
- انتشار release عملیاتی.
