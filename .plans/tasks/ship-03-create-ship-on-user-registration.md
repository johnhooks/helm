---
status: draft
area: dev
priority: p2
---

# Create a ship when a user registers

## Problem

A new WordPress account has no playable ship until an operator runs
`wp helm ship create`. A pilot should be able to open the Bridge on
first sign-in and start playing.

## Proposed solution

Create one starter ship when WordPress creates a user. Share the
creation logic with [the CLI](../../src/Helm/CLI/ShipCommand.php).
Resolve the published `sol` star and its system node, assign the user
as owner and save the initial state and starter fittings together.
Keep existing ships and progress intact if registration runs again.

If the catalog or starter equipment is unavailable, leave the account
intact, log the user ID and cause, and allow an operator to retry
through the CLI. Keep ship reads free of initialization.

## Verification

-   Create a subscriber and check that the Bridge and player abilities
    see one fully equipped ship at Sol.
-   Repeat the registration callback and try the CLI for the same user.
    Verify that the original ship and inventory are unchanged.
-   Check creation before star seeding and recovery after seeding.
-   Check the demo seed and test fixtures that create their own ships.
