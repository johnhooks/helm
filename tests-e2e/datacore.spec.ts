import { test, expect } from './fixtures';
import { makeNode, makeStar } from './factories';

// ---------------------------------------------------------------------------
// Datacore E2E
// ---------------------------------------------------------------------------

test.describe('Datacore E2E', () => {
	// -----------------------------------------------------------------------
	// Nodes CRUD
	// -----------------------------------------------------------------------

	test.describe('Nodes', () => {
		test('insertNode → getNode round-trip', async ({ page }) => {
			const node = makeNode();

			const result = await page.evaluate(async (n) => {
				const { dc } = window.helm;
				await dc.insertNode(n);
				return dc.getNode(n.id);
			}, node);

			expect(result).toEqual(node);
		});

		test('clearNodes removes all nodes', async ({ page }) => {
			const node = makeNode();

			const result = await page.evaluate(async (n) => {
				const { dc } = window.helm;
				await dc.insertNode(n);
				await dc.clearNodes();
				return dc.getNode(n.id);
			}, node);

			expect(result).toBeNull();
		});
	});

	// -----------------------------------------------------------------------
	// Stars CRUD
	// -----------------------------------------------------------------------

	test.describe('Stars', () => {
		test('insertStar → getStarsAtNode returns star with boolean is_primary', async ({
			page,
		}) => {
			const node = makeNode();
			const star = makeStar({ node_id: node.id });

			const result = await page.evaluate(
				async ({ n, s }) => {
					const { dc } = window.helm;
					await dc.insertNode(n);
					await dc.insertStar(s);
					return dc.getStarsAtNode(n.id);
				},
				{ n: node, s: star }
			);

			expect(result).toHaveLength(1);
			expect(result[0].is_primary).toBe(true);
			expect(result[0].title).toBe('Star-1');
		});

		test('getStarMap returns only primary stars', async ({ page }) => {
			const node = makeNode();
			const primary = makeStar({
				id: 1,
				node_id: node.id,
				is_primary: true,
				title: 'Alpha',
			});
			const companion = makeStar({
				id: 2,
				node_id: node.id,
				is_primary: false,
				title: 'Beta',
			});

			const result = await page.evaluate(
				async ({ n, p, c }) => {
					const { dc } = window.helm;
					await dc.insertNode(n);
					await dc.insertStar(p);
					await dc.insertStar(c);
					return dc.getStarMap();
				},
				{ n: node, p: primary, c: companion }
			);

			expect(result).toHaveLength(1);
			expect(result[0].title).toBe('Alpha');
		});

		test('clearStars removes all stars', async ({ page }) => {
			const node = makeNode();
			const star = makeStar({ node_id: node.id });

			const result = await page.evaluate(
				async ({ n, s }) => {
					const { dc } = window.helm;
					await dc.insertNode(n);
					await dc.insertStar(s);
					await dc.clearStars();
					return dc.getStarsAtNode(n.id);
				},
				{ n: node, s: star }
			);

			expect(result).toEqual([]);
		});
	});

	// -----------------------------------------------------------------------
	// Meta CRUD
	// -----------------------------------------------------------------------

	test.describe('Meta', () => {
		test('setMeta → getMeta round-trip', async ({ page }) => {
			const result = await page.evaluate(async () => {
				const { dc } = window.helm;
				await dc.setMeta('version', '42');
				return dc.getMeta('version');
			});

			expect(result).toBe('42');
		});

		test('getMeta returns null for missing key', async ({ page }) => {
			const result = await page.evaluate(async () => {
				return window.helm.dc.getMeta('nonexistent');
			});

			expect(result).toBeNull();
		});
	});

	// -----------------------------------------------------------------------
	// Transactions
	// -----------------------------------------------------------------------

	test.describe('Transactions', () => {
		test('commit: data persists after successful transaction', async ({
			page,
		}) => {
			const node = makeNode();

			const result = await page.evaluate(async (n) => {
				const { dc } = window.helm;
				await dc.transaction(async (tx) => {
					await tx.insertNode(n);
				});
				return dc.getNode(n.id);
			}, node);

			expect(result).toEqual(node);
		});

		test('rollback: data discarded when transaction throws', async ({
			page,
		}) => {
			const node = makeNode();

			const result = await page.evaluate(async (n) => {
				const { dc } = window.helm;
				try {
					await dc.transaction(async (tx) => {
						await tx.insertNode(n);
						throw new Error('boom');
					});
				} catch {
					// Expected.
				}
				return dc.getNode(n.id);
			}, node);

			expect(result).toBeNull();
		});

		test('return value: transaction returns callback result', async ({
			page,
		}) => {
			const result = await page.evaluate(async () => {
				return window.helm.dc.transaction(async () => 42);
			});

			expect(result).toBe(42);
		});

		test('the callback shares uncommitted data across repositories', async ({
			page,
		}) => {
			const testNode = makeNode();
			const testStar = makeStar();
			const result = await page.evaluate(
				({ node, star }) =>
					window.helm.dc.transaction(async (tx) => {
						await tx.insertNode(node);
						await tx.insertStar(star);
						return {
							node: await tx.getNode(node.id),
							stars: await tx.getStarsAtNode(node.id),
						};
					}),
				{ node: testNode, star: testStar }
			);
			expect(result).toEqual({ node: testNode, stars: [testStar] });
		});

		test('transaction repositories expose no lifecycle or nesting operations', async ({
			page,
		}) => {
			const keys = await page.evaluate(() =>
				window.helm.dc.transaction(async (tx) => Object.keys(tx))
			);
			for (const key of [
				'transaction',
				'withSyncLock',
				'observe',
				'close',
			]) {
				expect(keys).not.toContain(key);
			}
		});

		test('a repository cannot start a new write after its transaction finishes', async ({
			page,
		}) => {
			const result = await page.evaluate(async () => {
				const { dc } = window.helm;
				const expired = await dc.transaction(async (tx) => tx);
				const failed = await expired.setMeta('late', 'write').then(
					() => false,
					() => true
				);
				return [failed, await dc.getMeta('late')];
			});
			expect(result).toEqual([true, null]);
		});
	});
});
