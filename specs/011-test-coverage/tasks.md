# 011 - Test Coverage: Tasks

**Depends on**: 010-security-hardening

## Setup

- [ ] Install Brain\Monkey and Mockery dev dependencies via Composer (`wp-plugin-development`) - **S**
- [ ] Create `tests/bootstrap-unit.php` for Brain\Monkey setup (`wp-plugin-development`) - **S**
- [ ] Update `phpunit.xml.dist` with separate `unit` and `integration` test suites (`wp-plugin-development`) - **S**
- [ ] Add `composer test`, `composer test:unit`, `composer test:integration`, and `composer test:coverage` scripts (`wp-plugin-development`) - **S**

## Unit Tests - Services

- [ ] Refactor `tests/Services/AuditServiceTest.php` to use Brain\Monkey mocks instead of requiring WP loaded (`wp-plugin-development`, `simplify`) - **M**
- [ ] Add unit tests for each AuditService criterion method: basic_seo, additional, title_readability, content_readability (`wp-plugin-development`) - **L**
- [ ] Add unit tests for AuditService score calculation and edge cases (`wp-plugin-development`) - **S**
- [ ] Create `tests/Services/OpenAIServiceTest.php` - mock wp_remote_post, test prompt building, response parsing, error handling (`wp-plugin-development`) - **L**
- [ ] Create `tests/Services/MigrationServiceTest.php` - test plugin detection, migration dispatch (`wp-plugin-development`) - **M**
- [ ] Create `tests/Services/RankMathMigrationServiceTest.php` - test settings mapping, content meta, term meta, user meta migration (`wp-plugin-development`) - **L**
- [ ] Create `tests/Services/AiAuditMapperTest.php` - test AI response to audit criteria mapping (`wp-plugin-development`) - **M**

## Unit Tests - Utils

- [ ] Create `tests/Utils/SanitizerTest.php` - test all sanitization methods with valid, invalid, edge-case inputs (`wp-plugin-development`, `wp-phpstan`) - **M**
- [ ] Create `tests/Utils/ValidatorTest.php` - test all validation rules (`wp-plugin-development`, `wp-phpstan`) - **M**
- [ ] Create `tests/Utils/LoggerTest.php` - test log writing, trimming, retrieval (`wp-plugin-development`) - **M**

## Unit Tests - Settings

- [ ] Create `tests/SettingsTest.php` - test schema, defaults, get/set, password masking, sanitize_field for all types (`wp-plugin-development`, `wp-phpstan`) - **L**

## Integration Tests - REST Controllers

- [ ] Create `tests/REST/SettingsControllerTest.php` - GET/POST settings, permission checks, validation (`wp-plugin-development`) - **M**
- [ ] Create `tests/REST/ContentControllerTest.php` - content CRUD, audit, optimize endpoints (`wp-plugin-development`) - **M**
- [ ] Create `tests/REST/MigrationControllerTest.php` - detect, migrate, rollback endpoints (`wp-plugin-development`) - **M**
- [ ] Create `tests/REST/DashboardControllerTest.php` - stats endpoint, permissions (`wp-plugin-development`) - **S**
- [ ] Create `tests/REST/LogsControllerTest.php` - log retrieval, clearing, permissions (`wp-plugin-development`) - **S**
- [ ] Create `tests/REST/RoleManagerControllerTest.php` - role/capability CRUD, permissions (`wp-plugin-development`) - **M**

## Integration Tests - Jobs

- [ ] Create `tests/Jobs/RunAuditJobTest.php` - job scheduling, execution, result storage (`wp-plugin-development`) - **M**
- [ ] Create `tests/Jobs/OptimizeContentJobTest.php` - job execution, meta updates (`wp-plugin-development`) - **M**
- [ ] Create `tests/Jobs/MigratePluginDataJobTest.php` - job execution, progress tracking (`wp-plugin-development`) - **M**

## Integration Tests - Meta

- [ ] Create `tests/Meta/MetaFieldsTest.php` - meta key registration, type enforcement, auth callbacks (`wp-plugin-development`) - **M**

## Coverage Verification

- [ ] Run full test suite and generate coverage report (`wp-plugin-development`) - **S**
- [ ] Verify 80%+ line coverage on `src/PHP/`, identify and fill gaps (`wp-plugin-development`, `simplify`) - **M**
