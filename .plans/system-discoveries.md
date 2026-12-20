# Add system discovery and recovery

[Continuous system discovery](continuous-system-discovery.md) supersedes this
prototype. The decisions and playtests below describe the original single deposit,
single wreck and separate search controls. See
[system scanning](../docs/system-scanning.md) for the current rules and
[the playable loop](../docs/dev/system-discovery-prototype.md) for a walkthrough.

## Playable loop

Survey the current system, learn about its planets and asteroid belts, discover a
finite resource pocket or abandoned ship, and bring resources or an existing module
into cargo. Use the existing star map and action timeline with a small list of
discoveries. Open discoveries in a modal from a star’s context menu; keep the log in
the sidebar. Do not restore the system map.

## Prototype decisions

-   Reuse the existing seeded planet and belt generator. Do not reveal the whole
    system on arrival. Continuous scans accumulate work and reveal eligible findings
    at five-minute checkpoints. Empty checkpoints add no discovery records.
-   Every prototype system has one seeded ore pocket of 30–80 units and one derelict
    carrying a used ACU Mk I. Guaranteed rewards make the loop easy to try.
    Richness, scarcity and broader content remain tuning decisions. Survey, resource
    and salvage focuses use separate retained work and module rates.
-   Candidate identities include a generation version. Resource selection uses a
    separate derived seed, so adding POIs does not change generated planets.
-   Player observations are private historical snapshots. Shared deposits and
    explicitly registered derelicts have separate tables. Replaying a seed never
    refills resources or replaces transferred modules. Discovery does not reserve.
-   Wrecks are actual unowned ship posts and ship state with existing inventory. The
    derelict record grants salvage eligibility; lack of an owner or an empty
    capacitor alone never does. A stripped wreck persists.
-   Survey is one multiphase ship action with survey, resources and salvage focuses.
    Structural surveys complete at the last planet or belt; focused searches remain
    continuous. VRS leads surveying, DSC resources, ACU salvage. Core output scales
    work and draw; draw doubles per 24 accumulated study hours. Recharge offsets
    draw and exhaustion stops the action, retaining work and discoveries. The
    context menu progresses from a structural survey draft to focused scan drafts;
    no backend prerequisite gate is added. System records and recovery drafts open
    separately. See [system scanning](../docs/system-scanning.md) for the equations
    and rates.
-   Mining extracts up to ten units per cycle. Salvage transfers the same module
    instance, preserving its catalog version, life and usage. Both recheck shared
    availability and cargo volume under transaction locks at every acquisition
    cycle. Both repeat until exhausted, unavailable, cargo full, insufficient power,
    or stopped. Each cycle is prepaid even if another pilot gets the reward first.
    Scans and recovery may be stopped; jumps remain noncancelable.
-   All rewards and knowledge writes occur in the scheduled action transaction. Lock
    shared targets and retain exhausted records. Repeated resolution cannot repeat a
    reward. The UI and abilities use the same action services.

## Tasks

1. [Define initial discoveries](tasks/scan-01-define-initial-system-discoveries.md).
2. [Model seeded contents and private knowledge](tasks/scan-02-model-seeded-system-discovery-state.md).
3. [Add timed system surveys](tasks/scan-03-add-player-system-survey-actions.md).
4. [List known discoveries](tasks/scan-04-list-known-system-discoveries.md).
5. [Mine shared resource pockets](tasks/scan-05-mine-shared-resource-deposits.md).
6. [Salvage actual derelict components](tasks/scan-06-salvage-existing-derelict-components.md).
7. [Validate and play the prototype](tasks/scan-07-playtest-system-discovery-prototype.md).

## Research and reuse

The existing SystemGenerator already produces stable planets and belts. ShipLink
already schedules actions, persists state and broadcasts updates. Inventory already
stores unique module instances and loose resource stacks. The missing boundaries are
private system knowledge and shared depletion; celestials remain node/content links
and do not become a universal mutable world-object table.

The existing cargo capacity is frame space less fitted footprints. Recovery must
count resource volume and loose component footprints. The readonly inventory owner
property means a salvage transfer needs an explicit guarded database ownership
change rather than assigning a different owner to an existing model.

## Evaluation

Try the full loop locally. Compare all three modules across all three scan focuses.
Have two pilots find the same objects; consume the last resource units and only
module; revisit and rescan without replenishment. Confirm a third pilot cannot read
those findings. Check busy ships, wrong locations, unsupported parameters, full
cargo and repeat resolution. Ensure action cards and discoveries refresh through
normal live updates.

Record friction rather than solving every design question. Key questions are whether
cataloging structures feels like useful progress, whether guaranteed POIs are
interesting, whether shared competition feels fair, and whether recovery rewards
justify another survey. Defer maps, alien technology, player wreck rights, mining
equipment, trading, replenishment and final balance.

See [system discovery ideas](../docs/ideas/system-discoveries.md) for the broader
vision. Prototype choices above are deliberately narrower.

## Integrated implementation

All seven tasks are implemented locally. The core follows the same repository
substitution pattern as navigation, inventory and ship state. Read the
[integration review](../docs/dev/system-discovery-review.md) for architecture,
corrections and scenario evidence, and the
[usage guide](../docs/dev/system-discovery-prototype.md) for controls and action
contracts.

Validation passes with 993 PHP tests, 1,206 JavaScript tests, PHPStan, PHP and
JavaScript lint, TypeScript and a production build. Thirty-one system-discovery
simulator tests cover action progression and recovery. The ten-action CLI scenario
and a nine-configuration module/focus comparison verify pacing and shared rewards.
Earlier independent database checks cover concurrent discovery and consumption. The
live modal was checked from the star context menu, including focus selection and
backend quotes. Broader content and day-scale extraction balance remain deferred.

Local game data was reset and rebuilt at schema version 1. Reload existing browser
tabs and use Settings → Sync Datacore to replace their cached map. Local time
acceleration is deferred; the simulator provides bounded hours/days of progression.
