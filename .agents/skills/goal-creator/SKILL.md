---
name: goal-creator
description:
    Create and start an iterative Codex goal for an existing task or milestone, or
    draft the objective for review. Use only when the user requests a goal.
---

# Start a goal

-   `$goal-creator {target}` starts work.
-   `$goal-creator draft {target}` previews the objective without changing the
    workspace or goal state.

## Resolve the scope

Read [AGENTS.md](../../../AGENTS.md) and the
[project board](../../../.plans/README.md). **The task or milestone must already
exist in `.plans/`.** Accept a name, ID, path or description of the intended
outcome.

Identify the matching plan before making changes. If several plans fit, summarize
the differences and ask which to use. If none fits, stop and offer to define the
work separately with `helm-task`.

For a milestone, follow its delivery order and dependencies. Include only unfinished
tasks within scope. For a single task, flag unmet prerequisites before proceeding.
If the requested work is complete, report that and stop.

## Create the objective

Write a self-contained objective of up to 2,000 characters unless requested
otherwise. Include the plan path, intended outcome, scope, branch, user constraints,
per-task workflow, three-round limit and acceptance criteria.

For a start request, check for an existing goal. Continue matching work and preserve
unrelated unfinished goals. Otherwise use the goal creation tool and begin
immediately. If the tool is unavailable, return the objective and explain that it
has not started.

Use the relevant feature branch or create one from the requested base or current
HEAD. Preserve unrelated changes. Keep commits local unless the user directs
otherwise.

## Work one task at a time

1. Mark the task active using `helm-task`. Compare the plan with current behavior
   and callers. Correct stale details within scope. Raise unresolved product
   decisions.
2. Implement the change with focused regression coverage. Use the applicable design,
   testing and review skills from the project.
3. Test the affected behavior and review the diff against acceptance criteria and
   project conventions. Track unrelated findings separately.
4. After the initial review, allow **three correction rounds per task**. Each round
   includes fixes, retesting and another review. New findings count toward the same
   limit. If material issues remain after round three, leave the task open and
   uncommitted. Stop and report the remaining issues, their impact, attempted fixes
   and what needs a decision.
5. Update the relevant documentation and tracking records with verification results.
   Use `helm-commit` to make one local commit per completed task. If review uncovers
   a correction to the most recent task, retest and amend its local commit before
   continuing. Keep unrelated changes out of the amendment. Continue automatically.

## Verify the outcome

Run the applicable full suites, lint, static checks and build. Exercise affected
workflows in the project's integration environment on the revision being delivered.
Apply the same three-round limit to final integration review.

Report commits, verification evidence, skipped checks, remaining risks and
repository status. Mark the goal complete only when the acceptance criteria are met.
