declare global {
	interface HelmSettings {
		clock?: import('@helm/core').ClockSample;
		diagnostics?: {
			origin: string | null;
			shipName: string | null;
			environment: string;
			persistentCache: boolean;
			wordpress: string;
			php: string;
			helm: string;
		} | null;
		starCatalog?:
			| (import('@helm/nav/catalog').CatalogManifest & {
					origin: string;
					url: string;
			  })
			| null;
		datacoreNamespace: string;
		debug: boolean;
		userId: number;
		shipId: number | null;
		liveCursors: Record<string, number>;
		reverb?: {
			key: string;
			host: string;
			port: number;
			tls: boolean;
		} | null;
	}

	interface HelmGlobal {
		/** PHP inline script — injected before page bundles. */
		settings: HelmSettings;
		/** Webpack library: window.helm.ui (handle: helm-ui). */
		ui: typeof import('@helm/ui');
		/** Webpack library: window.helm.core (handle: helm-core). */
		core: typeof import('@helm/core');
		/** Webpack library: window.helm.datacore (handle: helm-datacore). */
		datacore: typeof import('@helm/datacore');
		/** Webpack library: window.helm.nav (handle: helm-nav). */
		nav: typeof import('@helm/nav');
		/** Webpack library: window.helm.live (handle: helm-live). */
		live: typeof import('@helm/live');
	}

	interface Window {
		helm: HelmGlobal;
	}
}

export {};
