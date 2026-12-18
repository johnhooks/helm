import { loadNavigation, readNavigationCache } from '@helm/nav/load-navigation';
import { createDatacore } from '@helm/datacore';
import { syncNodes, syncUserEdgesIfStale } from '@helm/nav/sync';

// Initialize helm global for E2E tests. In production, window.helm is
// populated by webpack libraries (helm.ui, helm.core) and PHP (helm.settings).
window.helm = {
	datacore: { createDatacore },
	loadNavigation,
	readNavigationCache,
	syncNodes,
	syncUserEdgesIfStale,
} as unknown as HelmGlobal;
