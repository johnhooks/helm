import { createRoot, Suspense, useState } from '@wordpress/element';
import { useSelect } from '@wordpress/data';
import { __, sprintf } from '@wordpress/i18n';
import {
	AppRoot,
	Readout,
	SegmentedControl,
	StatusBadge,
	TitleBar,
} from '@helm/ui';
import { ReportableErrorBoundary, HelmErrorFallback } from '@helm/shell';
import { store as liveStore } from '@helm/live';
import { getLevel, setLevel, type LogLevel } from '@helm/logger';
import { ShipProvider, useShip } from '@helm/ships';
import { DatacoreStatus } from './datacore-status';
import './settings.css';

function ShipStatus() {
	const { ship, systems } = useShip();
	const active = ship.current_action_id !== null;
	return (
		<>
			<header>
				<h2>
					{window.helm.settings.diagnostics?.shipName ||
						__('Ship', 'helm')}
				</h2>
				<StatusBadge tone={active ? 'info' : 'success'}>
					{active ? __('Active', 'helm') : __('Idle', 'helm')}
				</StatusBadge>
			</header>
			<div className="helm-settings__metrics">
				<Readout
					variant="ruled"
					tone="blue"
					label={__('Hull', 'helm')}
					value={
						ship.hull_max > 0
							? (100 * ship.hull_integrity) / ship.hull_max
							: '—'
					}
					unit="%"
				/>
				<Readout
					variant="ruled"
					tone="blue"
					label={__('Systems', 'helm')}
					value={systems.length}
				/>
				<Readout
					variant="ruled"
					tone="blue"
					label={__('Node ID', 'helm')}
					value={ship.node_id ?? '—'}
				/>
				<Readout
					variant="ruled"
					tone="blue"
					label={__('Action ID', 'helm')}
					value={ship.current_action_id ?? '—'}
				/>
			</div>
		</>
	);
}

function ShipLink() {
	const { shipId } = window.helm.settings;
	const { transport, cursor, error } = useSelect(
		(select) => {
			const live = select(liveStore);
			const channel = 'private-ship.' + shipId;
			return {
				transport: live.getTransport(),
				cursor: shipId ? live.getChannelCursor(channel) : null,
				error: shipId ? live.getChannelError(channel) : null,
			};
		},
		[shipId]
	);
	return (
		<section className="helm-settings__section">
			{shipId ? (
				<ShipProvider shipId={shipId}>
					<ShipStatus />
				</ShipProvider>
			) : (
				<header>
					<h2>{__('Ship', 'helm')}</h2>
					<span>{__('No ship assigned', 'helm')}</span>
				</header>
			)}
			<div className="helm-settings__line">
				<span>
					{__('Updates', 'helm')}{' '}
					<strong>
						{transport === 'websocket'
							? 'WebSocket'
							: 'WordPress Heartbeat'}
					</strong>
				</span>
				{shipId && (
					<span>
						{__('Last event ID', 'helm')}{' '}
						<strong>{cursor ?? '—'}</strong>
					</span>
				)}
				{error && (
					<StatusBadge tone="danger">
						{__('Update failed', 'helm')}
					</StatusBadge>
				)}
			</div>
		</section>
	);
}

function ConsoleSettings() {
	const [level, changeLevel] = useState(getLevel);
	const options: { value: LogLevel; label: string }[] = [
		{ value: 'debug', label: __('Debug', 'helm') },
		{ value: 'info', label: __('Info', 'helm') },
		{ value: 'warn', label: __('Warn', 'helm') },
		{ value: 'error', label: __('Error', 'helm') },
	];
	return (
		<section className="helm-settings__section">
			<header>
				<h2>{__('Browser console', 'helm')}</h2>
			</header>
			<div className="helm-settings__line">
				{window.helm.settings.debug ? (
					<>
						<SegmentedControl
							tone="gold"
							options={options}
							value={level}
							aria-label={__('Minimum console level', 'helm')}
							onChange={(value) => {
								const next = options.find(
									(option) => option.value === value
								);
								if (next) {
									setLevel(next.value);
									changeLevel(next.value);
								}
							}}
						/>
						<span>
							{__(
								'Minimum level for Helm messages in this browser. Server reporting is unchanged.',
								'helm'
							)}
						</span>
					</>
				) : (
					<span>
						{__(
							'Only errors appear in the console while WordPress debugging is off.',
							'helm'
						)}
					</span>
				)}
			</div>
		</section>
	);
}

function OriginStatus() {
	const { diagnostics, starCatalog } = window.helm.settings;
	if (!diagnostics) {
		return null;
	}
	return (
		<section className="helm-settings__section">
			<header>
				<h2>
					{diagnostics.origin
						? sprintf(
								/* translators: %s: Identifier of the game server. */
								__('Origin · %s', 'helm'),
								diagnostics.origin
						  )
						: __('Origin', 'helm')}
				</h2>
				<StatusBadge
					tone={diagnostics.persistentCache ? 'teal' : 'neutral'}
				>
					{diagnostics.persistentCache
						? __('Persistent cache', 'helm')
						: __('Request cache', 'helm')}
				</StatusBadge>
			</header>
			{starCatalog ? (
				<div className="helm-settings__metrics">
					<Readout
						variant="ruled"
						tone="teal"
						label={__('Star systems', 'helm')}
						value={starCatalog.systems.toLocaleString()}
					/>
					<Readout
						variant="ruled"
						tone="teal"
						label={__('Stars', 'helm')}
						value={starCatalog.stars.toLocaleString()}
					/>
					<Readout
						variant="ruled"
						tone="teal"
						label={__('Catalog size', 'helm')}
						value={starCatalog.bytes / 1024}
						precision={1}
						unit="KiB"
					/>
					<Readout
						variant="ruled"
						tone="teal"
						label={__('Format', 'helm')}
						value={'JSON v' + starCatalog.version}
					/>
				</div>
			) : (
				<p>
					{__(
						'Compact catalog unavailable. Datacore can load the map from REST pages.',
						'helm'
					)}
				</p>
			)}
			<div className="helm-settings__line">
				<span>
					Helm <strong>{diagnostics.helm}</strong>
				</span>
				<span>
					WordPress <strong>{diagnostics.wordpress}</strong>
				</span>
				<span>
					PHP <strong>{diagnostics.php}</strong>
				</span>
				<span>
					{__('Environment', 'helm')}{' '}
					<strong>{diagnostics.environment}</strong>
				</span>
			</div>
		</section>
	);
}

function Settings() {
	return (
		<AppRoot className="helm-settings">
			<TitleBar variant="page" title={__('Helm settings', 'helm')}>
				<a href="?page=helm">
					{__('Open Bridge', 'helm')}{' '}
					<span aria-hidden="true">↗</span>
				</a>
			</TitleBar>
			<ReportableErrorBoundary FallbackComponent={HelmErrorFallback}>
				<Suspense fallback={<p>{__('Reading Datacore…', 'helm')}</p>}>
					<DatacoreStatus />
				</Suspense>
			</ReportableErrorBoundary>
			<OriginStatus />
			<ReportableErrorBoundary FallbackComponent={HelmErrorFallback}>
				<Suspense
					fallback={<p>{__('Reading ship status…', 'helm')}</p>}
				>
					<ShipLink />
				</Suspense>
			</ReportableErrorBoundary>
			<ConsoleSettings />
		</AppRoot>
	);
}

const rootElement = document.querySelector('.helm-settings-root');
if (rootElement) {
	createRoot(rootElement).render(<Settings />);
}
