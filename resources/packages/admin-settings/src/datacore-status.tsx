import { useState } from '@wordpress/element';
import { useDispatch, useSelect, useSuspenseSelect } from '@wordpress/data';
import { __, sprintf } from '@wordpress/i18n';
import { formatError, log } from '@helm/core';
import { store, type SyncResult } from '@helm/nav';
import { Button, Readout, StatusBadge } from '@helm/ui';

function catalogStatus(
	cache: SyncResult | null,
	manifest: HelmSettings['starCatalog']
) {
	if (!cache) {
		return { label: __('Empty', 'helm') };
	}
	if (!cache.digest) {
		return { label: __('Paged REST', 'helm') };
	}
	if (!manifest) {
		return { label: __('Saved locally', 'helm') };
	}
	if (cache.origin !== manifest.origin || cache.digest !== manifest.sha256) {
		return { label: __('Update available', 'helm') };
	}
	return { label: __('Catalog current', 'helm'), current: true };
}

export function DatacoreStatus() {
	const { starCatalog, diagnostics } = window.helm.settings;
	const saved = useSuspenseSelect(
		(select) => select(store).getSyncResult(),
		[]
	);
	const { storage, error, syncing } = useSelect((select) => {
		const nav = select(store);
		return {
			storage: nav.getCacheStorage(),
			error: nav.getError(),
			syncing: nav.getSyncStatus() === 'syncing',
		};
	}, []);
	const { syncNodes } = useDispatch(store);
	const storageLabels = {
		opfs: __('Browser disk', 'helm'),
		memory: __('Tab memory', 'helm'),
	};
	const [duration, setDuration] = useState<number | null>(null);
	async function sync() {
		const start = performance.now();
		setDuration(null);
		try {
			await syncNodes();
			setDuration(Math.round(performance.now() - start));
		} catch (cause) {
			log.error('sync.error', { error: cause });
		}
	}
	const origin = starCatalog?.origin ?? diagnostics?.origin;
	const cache =
		saved?.origin && origin && saved.origin !== origin ? null : saved;
	const { current, label } = catalogStatus(cache, starCatalog);
	return (
		<section className="helm-settings__section" aria-busy={syncing}>
			<header>
				<h2>{__('Datacore', 'helm')}</h2>
				<div role="status">
					{syncing ? (
						<StatusBadge tone="info" pulse>
							{__('Syncing', 'helm')}
						</StatusBadge>
					) : (
						<StatusBadge tone={current ? 'success' : 'neutral'}>
							{label}
						</StatusBadge>
					)}
				</div>
			</header>
			{cache ? (
				<div className="helm-settings__metrics">
					<Readout
						variant="ruled"
						tone="gold"
						label={__('Nodes', 'helm')}
						value={cache.nodes.toLocaleString()}
					/>
					<Readout
						variant="ruled"
						tone="gold"
						label={__('Stars', 'helm')}
						value={cache.stars.toLocaleString()}
					/>
					<Readout
						variant="ruled"
						tone="gold"
						label={__('Waypoints', 'helm')}
						value={cache.waypoints.toLocaleString()}
					/>
					<Readout
						variant="ruled"
						tone="gold"
						label={__('Cached routes', 'helm')}
						value={cache.edges.toLocaleString()}
					/>
				</div>
			) : (
				<p>
					{__(
						'Open the Bridge or sync Datacore to load the map and your routes.',
						'helm'
					)}
				</p>
			)}
			<div className="helm-settings__line">
				<Button size="sm" tone="gold" disabled={syncing} onClick={sync}>
					{__('Sync Datacore', 'helm')}
				</Button>
				<span>
					{__('Storage', 'helm')}{' '}
					<strong>{storage ? storageLabels[storage] : '—'}</strong>
				</span>
				{cache && (
					<span>
						{__('Last sync', 'helm')}{' '}
						<strong>
							<time dateTime={cache.syncedAt}>
								{new Date(cache.syncedAt).toLocaleString(
									undefined,
									{ dateStyle: 'medium', timeStyle: 'medium' }
								)}
							</time>
						</strong>
					</span>
				)}
				{duration !== null && (
					<span role="status">
						{sprintf(
							/* translators: %d: Duration of the manual navigation sync in milliseconds. */
							__('Synced in %d ms', 'helm'),
							duration
						)}
					</span>
				)}
			</div>
			{storage === 'memory' && (
				<p>
					{__(
						'This tab is using temporary storage. Close other Helm tabs and reload to use the saved map.',
						'helm'
					)}
				</p>
			)}
			{error && <p role="alert">{formatError(error).detail}</p>}
		</section>
	);
}
