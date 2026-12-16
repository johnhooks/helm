/**
 * TanStack Router configuration.
 *
 * Uses query-param routing (?path=) so it coexists with WordPress's own
 * URL structure. Fullscreen mode is a search param that can be applied to
 * any route.
 */
import { Suspense, useEffect } from '@wordpress/element';
import {
	createRootRoute,
	createRoute,
	createRouter,
	useSearch,
} from '@tanstack/react-router';
import { ReportableErrorBoundary, HelmErrorPageFallback } from '@helm/shell';
import { ShipProvider } from '@helm/ships';
import { createWpHistory } from '@helm/router';
import { AppRoot } from '@helm/ui';
import { Game, Timeline, Loadout } from './routes/game';
import { ShipCargo } from './components/ship-cargo';
import { ShipSystemsCard } from './components/ship-systems-card';
import { BridgePage } from './routes/bridge';

type RootSearch = {
	fullscreen?: boolean;
};

const rootRoute = createRootRoute({
	validateSearch: (search: Record<string, unknown>): RootSearch => {
		if (
			search.fullscreen === true ||
			search.fullscreen === 'true' ||
			search.fullscreen === ''
		) {
			return { fullscreen: true };
		}
		return {};
	},
	component: function RootLayout() {
		const { fullscreen } = useSearch({ from: rootRoute.id });
		const shipId = window.helm.settings.shipId;

		useEffect(() => {
			if (fullscreen) {
				document.documentElement.classList.add('helm-fullscreen');
			}
			return () => {
				document.documentElement.classList.remove('helm-fullscreen');
			};
		}, [fullscreen]);

		return (
			<AppRoot>
				<ReportableErrorBoundary
					FallbackComponent={HelmErrorPageFallback}
				>
					<Suspense fallback={null}>
						<ShipProvider shipId={shipId}>
							<Game key={shipId} />
						</ShipProvider>
					</Suspense>
				</ReportableErrorBoundary>
			</AppRoot>
		);
	},
});

const bridgeRoute = createRoute({
	getParentRoute: () => rootRoute,
	path: '/',
	component: BridgePage,
});

const systemsRoute = createRoute({
	getParentRoute: () => rootRoute,
	path: '/systems',
	component: ShipSystemsCard,
});
const loadoutRoute = createRoute({
	getParentRoute: () => rootRoute,
	path: '/loadout',
	component: Loadout,
});
const cargoRoute = createRoute({
	getParentRoute: () => rootRoute,
	path: '/cargo',
	component: ShipCargo,
});
const timelineRoute = createRoute({
	getParentRoute: () => rootRoute,
	path: '/timeline',
	component: Timeline,
});
const routeTree = rootRoute.addChildren([
	bridgeRoute,
	systemsRoute,
	loadoutRoute,
	cargoRoute,
	timelineRoute,
]);

export const router = createRouter({
	routeTree,
	history: createWpHistory(),
});
