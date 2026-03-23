# 011 - Test Coverage: Plan

## Approach

### Testing Framework Setup

- Use **Brain\Monkey** (with Mockery) for unit tests that need WordPress function mocking
- Use **WP_UnitTestCase** (from `wordpress-develop` test suite) for integration tests
- Extend existing `phpunit.xml.dist` with separate test suites for unit vs integration tests
- Add `composer test` and `composer test:coverage` scripts

### Unit Test Strategy

Unit tests mock all WordPress dependencies (functions, globals) using Brain\Monkey. Each test file mirrors the `src/PHP/` directory structure under `tests/`.

**Services:**
- Extend `tests/Services/AuditServiceTest.php` - refactor existing tests to use Brain\Monkey instead of requiring WP loaded; add tests for each criterion method, score calculation, edge cases (empty content, missing meta)
- Create `tests/Services/OpenAIServiceTest.php` - mock `wp_remote_post`, test prompt construction for different post types, test response parsing (valid JSON, malformed, API errors), test rate limiting behavior
- Create `tests/Services/MigrationServiceTest.php` - mock `get_option`/`is_plugin_active`, test plugin detection, test migration dispatch logic
- Create `tests/Services/RankMathMigrationServiceTest.php` - mock `get_option`/`get_post_meta`/`update_post_meta`, test settings key mapping, test content meta migration, test term/user meta migration
- Create `tests/Services/AiAuditMapperTest.php` - test mapping of various AI response formats to audit criteria structure

**Utils:**
- Create `tests/Utils/SanitizerTest.php` - test each sanitization method
- Create `tests/Utils/ValidatorTest.php` - test each validation rule
- Create `tests/Utils/LoggerTest.php` - mock `get_option`/`update_option`, test log append, trim, retrieval

**Settings:**
- Create `tests/SettingsTest.php` - mock `get_option`/`update_option`, test schema structure, defaults, merging, password masking, field sanitization

### Integration Test Strategy

Integration tests use WordPress test framework with a real test database.

**REST Controllers:**
- Create `tests/REST/SettingsControllerTest.php` - test GET/POST endpoints, admin vs subscriber permissions, invalid payloads
- Create `tests/REST/ContentControllerTest.php` - test content listing, single content audit, optimize endpoint
- Create `tests/REST/MigrationControllerTest.php` - test detect, migrate, rollback endpoints
- Create `tests/REST/DashboardControllerTest.php` - test stats endpoint, permission checks
- Create `tests/REST/LogsControllerTest.php` - test log retrieval, clearing
- Create `tests/REST/RoleManagerControllerTest.php` - test role/capability management endpoints

**Jobs:**
- Create `tests/Jobs/RunAuditJobTest.php` - test job registration, execution, result persistence
- Create `tests/Jobs/OptimizeContentJobTest.php` - test job execution, meta updates
- Create `tests/Jobs/MigratePluginDataJobTest.php` - test job execution, progress tracking

**Meta:**
- Create `tests/Meta/MetaFieldsTest.php` - test meta key registration, type enforcement, authorization callbacks

## Files to Create/Modify

### New Files
```
tests/Services/OpenAIServiceTest.php
tests/Services/MigrationServiceTest.php
tests/Services/RankMathMigrationServiceTest.php
tests/Services/AiAuditMapperTest.php
tests/Utils/SanitizerTest.php
tests/Utils/ValidatorTest.php
tests/Utils/LoggerTest.php
tests/SettingsTest.php
tests/REST/SettingsControllerTest.php
tests/REST/ContentControllerTest.php
tests/REST/MigrationControllerTest.php
tests/REST/DashboardControllerTest.php
tests/REST/LogsControllerTest.php
tests/REST/RoleManagerControllerTest.php
tests/Jobs/RunAuditJobTest.php
tests/Jobs/OptimizeContentJobTest.php
tests/Jobs/MigratePluginDataJobTest.php
tests/Meta/MetaFieldsTest.php
```

### Modified Files
```
tests/Services/AuditServiceTest.php  (refactor to use Brain\Monkey)
tests/bootstrap.php                  (add Brain\Monkey setup, separate unit/integration bootstrap)
phpunit.xml.dist                     (add unit/integration test suites)
composer.json                        (add test scripts and dev dependencies)
```

## Dependencies

- `brain/monkey` (dev) - WordPress function mocking
- `mockery/mockery` (dev) - underlying mock framework for Brain\Monkey
- `yoast/phpunit-polyfills` (dev) - WP test suite compatibility if needed
