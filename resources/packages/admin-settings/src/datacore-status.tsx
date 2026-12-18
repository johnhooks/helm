import { useState } from '@wordpress/element';
import { useDispatch, useSelect, useSuspenseSelect } from '@wordpress/data';
import { __, sprintf } from '@wordpress/i18n';
import { formatError, log } from '@helm/core';
import { store, type SyncResult } from '@helm/nav';
import { Button, Readout, StatusBadge } from '@helm/ui';

function catalogStatus(
	cache: SyncResult | null,
	manifest: HelmSettings['starCatalog'],
	temporary: boolean
) {
	if (!cache) {
		return {
			label: temporary
				? __('Disk in use', 'helm')
				: __('Not synced', 'helm'),
		};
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
	const temporary = storage === 'memory';
	const { current, label } = catalogStatus(cache, starCatalog, temporary);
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
			<div className="helm-settings__metrics">
				<Readout
					variant="ruled"
					tone="gold"
					label={__('Nodes', 'helm')}
					value={cache?.nodes.toLocaleString() ?? '—'}
				/>
				<Readout
					variant="ruled"
					tone="gold"
					label={__('Stars', 'helm')}
					value={cache?.stars.toLocaleString() ?? '—'}
				/>
				<Readout
					variant="ruled"
					tone="gold"
					label={__('Waypoints', 'helm')}
					value={cache?.waypoints.toLocaleString() ?? '—'}
				/>
				<Readout
					variant="ruled"
					tone="gold"
					label={__('Cached routes', 'helm')}
					value={cache?.edges.toLocaleString() ?? '—'}
				/>
			</div>
			<div className="helm-settings__line">
				<Button size="sm" tone="gold" disabled={syncing} onClick={sync}>
					{__('Sync Datacore', 'helm')}
				</Button>
				<div className="helm-settings__sync-details">
					<span>
						{__('Storage', 'helm')}{' '}
						<strong>
							{storage ? storageLabels[storage] : '—'}
						</strong>
					</span>
					<span role="status">
						{__('Duration', 'helm')}{' '}
						<strong>
							{duration === null
								? '—'
								: sprintf(
										/* translators: %d: Duration of the last successful manual sync in milliseconds. */
										__('%d ms', 'helm'),
										duration
								  )}
						</strong>
					</span>
					<span className="helm-settings__last-sync">
						{__('Last sync', 'helm')}{' '}
						<strong>
							{cache ? (
								<time dateTime={cache.syncedAt}>
									{new Date(cache.syncedAt).toLocaleString(
										undefined,
										{
											dateStyle: 'medium',
											timeStyle: 'medium',
										}
									)}
								</time>
							) : (
								__('Not yet', 'helm')
							)}
						</strong>
					</span>
				</div>
			</div>
			{temporary && (
				<p>
					{__(
						'Another Helm tab has the saved map open. Syncing here only updates this tab. Close the other tab and reload to use the saved map.',
						'helm'
					)}
				</p>
			)}
			{error && <p role="alert">{formatError(error).detail}</p>}
		</section>
	);
}
