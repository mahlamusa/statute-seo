# 011 - Test Coverage

## Overview

Comprehensive unit and integration test suite targeting 80%+ code coverage across all PHP classes in the plugin.

## Requirements

### Unit Tests - Services

- [ ] Unit tests for `AuditService` - extend existing `tests/Services/AuditServiceTest.php` with mocked WordPress functions (currently requires WP loaded)
- [ ] Unit tests for `OpenAIService` - mock HTTP requests, test prompt building, response parsing, error handling
- [ ] Unit tests for `MigrationService` - test migration detection, plugin data mapping, rollback logic
- [ ] Unit tests for `RankMathMigrationService` - test settings migration, content meta migration, term meta, user meta mapping
- [ ] Unit tests for `AiAuditMapper` - test mapping of AI audit responses to internal audit format

### Unit Tests - Utils

- [ ] Unit tests for `Sanitizer` - test all sanitization methods with valid, invalid, and edge-case inputs
- [ ] Unit tests for `Validator` - test all validation rules with passing and failing inputs
- [ ] Unit tests for `Logger` - test log writing, log trimming/maintenance, log retrieval

### Unit Tests - Settings

- [ ] Unit tests for `Settings` - test `get_schema()`, `get_defaults()`, `get_all()`, `get_nested_values()` (password masking), `get_group()`, `get()`, `update_from_nested()` (including masked password preservation), `sanitize_field()` for all types (boolean, integer, multiselect, array, select, password, string)

### Integration Tests - REST Controllers

- [ ] Integration tests for `SettingsController` - GET/POST settings, permission checks, schema validation
- [ ] Integration tests for `ContentController` - CRUD operations, audit trigger, optimize trigger, permission checks
- [ ] Integration tests for `MigrationController` - migration detect, migrate, rollback endpoints, permission checks
- [ ] Integration tests for `DashboardController` - dashboard stats endpoint, permission checks
- [ ] Integration tests for `LogsController` - log retrieval, log clearing, permission checks
- [ ] Integration tests for `RoleManagerController` - role/capability CRUD, permission checks

### Integration Tests - Jobs

- [ ] Integration tests for `RunAuditJob` - job scheduling, execution, result storage via Action Scheduler
- [ ] Integration tests for `OptimizeContentJob` - job scheduling, execution, meta update via Action Scheduler
- [ ] Integration tests for `MigratePluginDataJob` - job scheduling, execution, progress tracking via Action Scheduler

### Integration Tests - Meta

- [ ] Integration tests for `MetaFields` registration - verify all meta keys registered, type enforcement, auth callbacks

### Coverage Target

- **Target**: 80%+ line coverage across `src/PHP/`
- **Measurement**: PHPUnit with `--coverage-html` using existing `phpunit.xml.dist` source configuration

## Dependencies

- **Depends on**: 010-security-hardening (tests should cover hardened code paths)
- **Blocks**: none

## Acceptance Criteria

1. All test files follow PSR-4 autoloading under `tests/` mirroring `src/PHP/` structure
2. Tests can run in isolation without a live WordPress installation (using WP_Mock or Brain\Monkey)
3. Integration tests use WP test framework (`WP_UnitTestCase`)
4. `composer test` runs the full suite
5. `composer test:coverage` generates HTML coverage report
6. Coverage meets or exceeds 80% line coverage on `src/PHP/`
