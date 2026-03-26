# Tasks - bbPress SEO Module (026)

## Research & Planning
- [x] Research bbPress conditional functions (`bbp_is_forum_archive`, `bbp_is_single_forum`, etc.)
- [x] Research Rank Math bbPress implementation (hooks, schema, meta handling)
- [x] Create `plan.md` for bbPress SEO

## Development

### Phase 1: Core Setup
- [ ] Update `src/PHP/Settings.php` with bbPress module defaults.
- [ ] Register bbPress module in `src/PHP/Services/ModuleRegistry.php`.
- [ ] Update `src/PHP/Plugin.php` to boot the bbPress service.

### Phase 2: Frontend Implementation
- [ ] Create `src/PHP/Frontend/BbPress.php`.
    - [ ] Implement detection for forums, topics, replies, and archives.
    - [ ] Hook into `seo_maestro_head` for meta output.
    - [ ] Implement `noindex` logic for forums and user profiles.
- [ ] Update `src/PHP/Frontend/MetaOutput.php` for bbPress variable replacement (`%forum_title%`, etc.).
- [ ] Implement `QAPage` schema for topics in `src/PHP/Frontend/SchemaOutput.php`.

### Phase 3: Admin & Meta
- [ ] Enable SEO meta box for bbPress post types in `src/PHP/Admin/PostMetaBox.php`.
- [ ] (Optional) Add specific fields to the SEO meta box if needed for bbPress.

## Verification
- [ ] Verify meta box appearance on Forum, Topic, and Reply edit screens.
- [ ] Verify frontend titles and descriptions match settings.
- [ ] Verify `QAPage` schema output for topics.
- [ ] Verify `noindex` control for specific forums and archives.
- [ ] Final audit for FQCNs and coding standards.
