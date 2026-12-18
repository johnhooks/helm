import type { dispatch, resolveSelect, select } from '@wordpress/data';
import type { store } from '@helm/nav/store';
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
		navigation: {
			actions: ReturnType<typeof dispatch<typeof store>>;
			read: ReturnType<typeof resolveSelect<typeof store>>;
			select: ReturnType<typeof select<typeof store>>;
		};
		loadNavigation: typeof loadNavigation;
		readNavigationCache: typeof readNavigationCache;
		syncNodes: typeof syncNodes;
		syncUserEdgesIfStale: typeof syncUserEdgesIfStale;
	}
}

export {};
