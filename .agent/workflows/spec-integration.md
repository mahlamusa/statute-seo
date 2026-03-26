---
description: Workflow for researching, planning, and breaking down a new plugin integration or feature spec in SEO Maestro.
---

# Plugin Integration & Spec Implementation Workflow

Follow these steps to transition from a simple prompt or requirement to a fully actionable implementation plan.

## 1. Requirement Refinement (Prompt to PRD)
If you start with a simple prompt, research the target functionality and expand it into a full Product Requirements Document (PRD).

- **Action**: Create `specs/xxx-spec-name/requirements.md`.
- **Content**: Include Background, User Stories, Functional Requirements, Technical Constraints, and SEO/Data specifics.
- **Goal**: Clear understanding of *what* needs to be built.

## 2. Technical Research & Integration Analysis
Analyze the codebase and any reference plugins to identify integration points.

- **Action**:
    - Analyze the target plugin's architecture (how it works).
    - Analyze reference plugins (e.g., Rank Math) to see how they implemented similar features.
    - Identify SEO Maestro hooks and services that need modification.
- **Tools**: Use `grep_search`, `view_file`, and `list_dir` to map out the logic.

## 3. Detailed Implementation Planning
Write a comprehensive plan for the implementation.

- **Action**: Create `specs/xxx-spec-name/plan.md`.
- **Content**:
    - **Proposed Changes**: Grouped by component (e.g., [Plugin Core], [Frontend Integration]). Use relative file paths for readability.
    - **Logic Flow**: Describe how the new module will interact with existing services.
    - **Verification Plan**: Prioritize automated verification using MU-plugins to mock environments and verify output.
    - **Acceptance Criteria**: Clear checkboxes for what defines "done".

## 4. Actionable Task Breakdown
Break the plan down into granular, developer-ready tasks.

- **Action**: Create `specs/xxx-spec-name/tasks.md`.
- **Content**:
    - **Granularity**: Each task should be a logical unit of work.
    - **Context**: Include relative file paths and line references where possible.
    - **Examples**: Provide snippets or logic summaries for complex parts.
    - **Checkmarks**: Always include `[ ]` for progress tracking.
    - **Verification**: Each task should have its own mini-acceptance criteria.

## 5. Implementation & Continuous Verification
Begin implementation phase.

- **Action**: Follow the tasks one by one.
- **Verification**: After each major step, perform verification using MU-plugins to mock the environment and ensure correct metadata output. Avoid manual checks and WP CLI commands, Use MU-plugins provide a reproducible test case and browser access and browser tools to test.
- **Correction**: If verification fails (e.g., missing meta tags), debug priorities and logic before moving to the next task.