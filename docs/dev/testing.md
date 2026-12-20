# Testing

Helm has three test layers, each targeting a different boundary.

| Layer           | Tool                              | What it tests                               | Runs against                       |
| --------------- | --------------------------------- | ------------------------------------------- | ---------------------------------- |
| PHP integration | wp-browser (Codeception) via Slic | Models, repos, REST endpoints, services     | Real WordPress + MariaDB in Docker |
| JS unit         | Vitest                            | Pure logic, repositories, fake IndexedDB    | Node / happy-dom                   |
| E2E             | Playwright                        | IndexedDB, navigation and cross-tab updates | Vite dev server (no WordPress)     |

## Commands

```bash
# PHP integration tests (Slic 3 + Docker Compose)
bin/test-wpunit
bin/test-wpunit Rest/NodesControllerTest.php

# JavaScript
bun run test               # Vitest
bun run test:watch         # Vitest watch mode
bun run test:coverage      # Vitest with coverage

# E2E
bun run test:e2e           # Playwright (all projects)
bun run test:e2e:headed    # Playwright with visible browser
bun run test:e2e:ui        # Playwright interactive UI

# Static analysis & linting
composer analyse           # PHPStan level 6
composer lint              # PHPCS (WPCS)
bun run lint:js            # ESLint
bun run lint:style         # Stylelint
bun run check-types        # tsc --noEmit
```

## PHP tests (wp-browser + Slic)

Run `composer install` and `composer strauss` first. The runner uses
[Slic 3](https://github.com/stellarwp/slic) from a local Git checkout on your PATH
or at `SLIC_BIN`. If neither is available it fetches the 3.0.0 tag.

Slic mounts an SSH agent socket. If your shell has no `SSH_AUTH_SOCK`, run
`ssh-agent bin/test-wpunit` as CI does. The suite needs no SSH keys.

`bin/test-wpunit` selects Helm, builds Codeception actors and runs the Wpunit suite
with Slic’s published PHP 8.5 images. WP-CLI downloads WordPress 7.2 into a
temporary directory before Slic starts. The runner copies the project with `rsync`,
keeps the database separate from other Slic stacks and copies test output back to
`tests/_output`. CI runs the same command.

### Test isolation

wp-browser wraps each test in a database transaction that rolls back on teardown.
This gives every test a clean slate without truncating tables.

**Critical rule:** create test data in `set_up()`, not `_before()`. The `_before()`
hook runs _before_ `start_transaction()`, so anything created there leaks across
tests.

```php
// Good - isolated per test
public function set_up(): void
{
    parent::set_up();
    $this->repository = helm(NodeRepository::class);
    $this->node = $this->repository->create(1.0, 2.0, 3.0, NodeType::System);
}

// Bad - leaks across tests
public function _before(): void
{
    parent::_before();
    $this->repository = helm(NodeRepository::class);
    $this->node = $this->repository->create(1.0, 2.0, 3.0, NodeType::System); // outside transaction!
}
```

`_before()` is fine for resolving dependencies from the container (no DB writes).

### Bootstrap

`tests/Wpunit/_bootstrap.php` runs once before the suite. It ensures schema is
current and cleans stale data using `DELETE` (DML) instead of `TRUNCATE` (DDL) to
avoid implicit commits that break transaction isolation.

### Base classes

**`WPTestCase`** (via `Tests\Support\TestCase`) - for model, repo, and service
tests:

```php
class NodeRepositoryTest extends WPTestCase
{
    private NodeRepository $repository;

    public function _before(): void
    {
        parent::_before();
        $this->repository = helm(NodeRepository::class);
    }

    public function test_can_create_system_node(): void
    {
        $node = $this->repository->create(1.5, 2.5, 3.5, NodeType::System);

        $this->assertInstanceOf(Node::class, $node);
        $this->assertSame(NodeType::System, $node->type);
    }
}
```

**`WPRestApiTestCase`** - for REST endpoint tests. Provides `assertErrorResponse()`:

```php
class NodesControllerTest extends WPRestApiTestCase
{
    public function set_up(): void
    {
        parent::set_up();
        $this->userId = self::factory()->user->create(['role' => 'subscriber']);
        wp_set_current_user($this->userId);
    }

    public function test_returns_401_when_not_logged_in(): void
    {
        wp_set_current_user(0);

        $request = new WP_REST_Request('GET', '/helm/v1/nodes');
        $response = rest_do_request($request);

        $this->assertErrorResponse('rest_not_logged_in', $response, 401);
    }
}
```

REST tests dispatch requests in-process via `rest_do_request()` - no HTTP involved.

### Codeception helper modules

Registered in `tests/Wpunit.suite.yml`, these provide test data factories through
`$this->tester`:

**`Tests\Support\Helper\Helm`** - domain factories:

-   `haveOrigin()`, `haveStar()`, `haveShip()`, `haveProduct()`, etc.
-   Navigation helpers: `getNodeForStar()`, `grabStar()`, `grabShip()`
-   Database assertions: `seeStarInDatabase()`, `dontSeeShipInDatabase()`

**`Tests\Support\Helper\Rest`** - REST shortcuts:

-   `postAction($shipPostId, $body)` - dispatch a ship action POST

### Filtering tests

```bash
bin/test-wpunit --filter NodeRepositoryTest
bin/test-wpunit --filter test_can_create_system_node
```

## Vitest (JavaScript unit tests)

Tests live alongside source files: `resources/packages/*/src/*.test.ts`.

### Environments

Most packages use `happy-dom`. Datacore uses the Node environment with
`fake-indexeddb/auto` in repository tests. The fake database is a test dependency
only. Use a real browser for transaction lifetime, connection upgrades, cross-tab
updates and recovery from storage failures.

### Path aliases

All `@helm/*` imports are resolved via aliases in `vitest.config.ts`, matching the
Bun workspace layout.

## Playwright (E2E tests)

The Vite app in `tests-e2e/app/` exposes Datacore and the WordPress navigation store
to Chromium on port 5188. Each Playwright test gets a fresh browser context. Pages
inside one context share IndexedDB.

-   Use `tests-e2e/fixtures.ts` for an open `window.helm.dc` connection.
-   Use `context.newPage()` for another tab in the same profile. The
    [cross-tab tests](../../tests-e2e/datacore-tabs.spec.ts) run two navigation
    stores and a Settings reader. Deliver a discovery to one store only and check
    both cached paths and the Settings count.
-   Verify explicit transaction scope, atomic rollback and commit behavior with
    [transaction cases](../../tests-e2e/datacore.spec.ts) and
    [contract tests](../../tests-e2e/datacore-contract.spec.ts).
-   Run `bun run test:e2e` for the complete browser suite, including compact
    catalogs, paginated REST recovery and pilot changes.

### Pattern

All browser interaction happens through `page.evaluate()`. Pass data in, get results
back:

```typescript
test('insertNode round-trip', async ({ page }) => {
	const node = makeNode();

	const result = await page.evaluate(async (n) => {
		const dc = window.helm.dc;
		await dc.insertNode(n);
		return dc.getNode(n.id);
	}, node);

	expect(result).toEqual(node);
});
```

## Testing strategy

**WordPress REST APIs are tested in PHP.** Wpunit gives us transactional isolation
against a real WordPress stack. This is where we verify endpoint behavior,
permissions, serialization, and error codes.

The Vite tests use Playwright routes to supply the response shapes covered by the
WordPress suite. They require no running WordPress installation.

This keeps each layer focused:

-   PHP tests own the API contract
-   E2E tests own the client-side behavior
-   The API response shapes are the shared boundary between them

## Recording logs

The Wpunit logging helper discards application logs by default using Monolog's
`NullHandler`. Each test starts and ends with null logging. To inspect logs:

```php
$logs = $this->tester->fakeLogging();

// Exercise the service under test.
$this->assertTrue($logs->hasWarningThatContains('stopped'));
$records = $logs->getRecords();
```

`fakeLogging()` returns Monolog's in-memory `TestHandler`, captures every level
immediately, and preserves PSR message interpolation and structured context. Calling
it again starts a new recording. The helper swaps handlers on the same logger
object, so services already constructed by the container use the recorder too. It
works before or after `haveSimulation()`.

The detached `ScanRunner` keeps its own isolated recording/null logger setup.
Logger-provider tests use separate containers and temporary files to verify real
formatting and buffering; ordinary tests never write application log files.

## PHP class imports

`composer lint` enforces explicit class imports and rejects unused imports using
Slevomat's `ReferenceUsedNamesOnly` and `UnusedUses` sniffs. Both inspect PHPDoc, so
a class referenced only by a type annotation still counts as used. Import exceptions
too, and use aliases when class names collide. The rules do not require imports for
ordinary global PHP or WordPress functions. `composer lint:fix` handles automatic
fixes; naming collisions may need an explicit alias.
