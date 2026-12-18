import type {
	loadNavigation,
	readNavigationCache,
} from '@helm/nav/load-navigation';
import type { Datacore } from '@helm/datacore';
import type { syncNodes, syncUserEdgesIfStale } from '@helm/nav/sync';

/**
 * E2E test augmentation — adds dc and sync function holders
 * to window.helm. Set by the Playwright fixture before each test.
 */
declare global {
	interface HelmGlobal {
		dc: Datacore;
		loadNavigation: typeof loadNavigation;
		readNavigationCache: typeof readNavigationCache;
		syncNodes: typeof syncNodes;
		syncUserEdgesIfStale: typeof syncUserEdgesIfStale;
	}
}

export {};
