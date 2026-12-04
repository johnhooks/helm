import { useDispatch, useSelect } from '@wordpress/data';
import { __, sprintf } from '@wordpress/i18n';
import { store as actionsStore } from '@helm/actions';
import { store as navStore } from '@helm/nav';
import type {
	ShipAction,
	SystemDiscovery,
	SystemOperationQuote,
	SystemExploration,
} from '@helm/actions';
import { useSystemExploration } from '@helm/shell';
import { useShip } from '@helm/ships';
import { Button } from '@helm/ui';
import { SystemDiscoveryMap } from './system-discovery-map';
import { recordedTime, observationSummary } from './system-discovery-details';
import './system-discoveries.css';

/**
 * Recorded observations only. Finishing actions triggers a fresh private snapshot.
 */
export function SystemDiscoveries({
	nodeId,
	actionId,
	onDraft,
}: {
	nodeId: number;
	actionId?: number;
	onDraft?: () => void;
}) {
	const { shipId, ship } = useShip();
	const { data, loading, error, refresh } = useSystemExploration(
		shipId,
		nodeId
	);
	const { draftCreate } = useDispatch(actionsStore);
	const { latest, submitting, star, source } = useSelect(
		(select) => ({
			latest: select(actionsStore).getActions(shipId)[0] ?? null,
			submitting: select(actionsStore).isCreating(),
			star: select(navStore).getNode(nodeId),
			source:
				actionId === undefined
					? null
					: select(actionsStore).getAction(actionId),
		}),
		[shipId, nodeId, actionId]
	);
	const busy =
		submitting ||
		ship.current_action_id !== null ||
		latest?.status === 'pending' ||
		latest?.status === 'running';
	const remote = nodeId !== ship.node_id;
	const scan =
		source?.type === 'survey' ? (source as ShipAction<'survey'>) : null;
	const tone = scan?.params.focus === 'resources' ? 'gold' : 'lilac';
	const highlighted = new Set(
		scan?.params.node_id === nodeId
			? scan.result?.discoveries?.map((find) => find.key) ?? []
			: []
	);
	const points =
		data?.discoveries.filter(
			(find) => find.kind === 'deposit' || find.kind === 'wreck'
		) ?? [];

	return (
		<div className={`helm-system-discoveries helm-tone--${tone}`}>
			<div className="helm-system-discoveries__toolbar">
				<span>
					{remote
						? __('Recorded knowledge', 'helm')
						: __('Ship in system', 'helm')}{' '}
					· {data?.discoveries.length ?? '—'}
				</span>
				{busy && <span>{__('Busy', 'helm')}</span>}
				<Button
					size="sm"
					variant="ghost"
					aria-label={__('Refresh records', 'helm')}
					disabled={loading}
					onClick={refresh}
				>
					{__('Refresh', 'helm')}
				</Button>
			</div>
			{error && <p role="alert">{error}</p>}
			{loading && (
				<p role="status">{__('Updating observations…', 'helm')}</p>
			)}
			{data?.node_id === nodeId && (
				<>
					<SystemDiscoveryMap
						key={nodeId}
						discoveries={data.discoveries}
						highlighted={highlighted}
						tone={tone}
						starName={
							star && 'title' in star
								? star.title
								: data.systems.find(
										(system) => system.node_id === nodeId
								  )?.label ?? __('System', 'helm')
						}
						spectralClass={
							star && 'spectral_class' in star
								? star.spectral_class
								: undefined
						}
					/>
					{points.length > 0 && (
						<section
							aria-label={__('Points of interest', 'helm')}
							className="helm-system-discoveries__points"
						>
							<h3>{__('Points of interest', 'helm')}</h3>
							<ul>
								{points.map((find) => (
									<DiscoveryPoint
										key={find.key}
										find={find}
										highlighted={highlighted.has(find.key)}
										operations={data.operations}
										disabled={busy || remote || loading}
										onRecover={(type, key) => {
											draftCreate({
												type,
												params: {
													node_id: nodeId,
													discovery_key: key,
												},
											});
											onDraft?.();
										}}
									/>
								))}
							</ul>
						</section>
					)}
					{data.discoveries.length === 0 && (
						<p>{__('No discoveries recorded.', 'helm')}</p>
					)}
				</>
			)}
		</div>
	);
}

interface DiscoveryPointProps {
	highlighted: boolean;
	find: SystemDiscovery;
	operations: SystemExploration['operations'];
	disabled: boolean;
	onRecover: (type: 'mine' | 'salvage', key: string) => void;
}

function DiscoveryPoint({
	highlighted,
	find,
	operations,
	disabled,
	onRecover,
}: DiscoveryPointProps) {
	let type: 'mine' | 'salvage' | null = null;
	if (find.kind === 'deposit') {
		type = 'mine';
	} else if (find.kind === 'wreck') {
		type = 'salvage';
	}
	const unavailable =
		find.kind === 'deposit'
			? find.details.remaining_units === 0
			: find.details.status !== 'salvageable';
	return (
		<li className={highlighted ? 'is-new' : undefined}>
			<div>
				<strong title={recordedTime(find.discovered_at)}>
					{find.label}
				</strong>
				{highlighted && (
					<span className="helm-system-discoveries__new">
						{__('Found in this scan', 'helm')}
					</span>
				)}
				<small>{observationSummary(find)}</small>
			</div>
			<div>
				{type && (
					<Button
						size="sm"
						variant="tertiary"
						disabled={disabled || unavailable}
						aria-label={
							type === 'mine'
								? miningLabel(operations.mine)
								: salvageLabel(operations.salvage)
						}
						onClick={() => {
							if (type) {
								onRecover(type, find.key);
							}
						}}
					>
						{type === 'mine'
							? __('Mine', 'helm')
							: __('Salvage', 'helm')}
					</Button>
				)}
			</div>
		</li>
	);
}

function powerText(power: number): string {
	return power.toLocaleString(undefined, { maximumFractionDigits: 2 });
}

function miningLabel(quote: SystemOperationQuote): string {
	return sprintf(
		// translators: %1$d is the maximum batch size; %2$s is the energy per cycle in MJ.
		__('Mine ≤%1$d · %2$s MJ/cycle', 'helm'),
		quote.max_quantity ?? 0,
		powerText(quote.power_cost)
	);
}

function salvageLabel(quote: SystemOperationQuote): string {
	return sprintf(
		// translators: %s is the energy per cycle in MJ.
		__('Salvage · %s MJ/cycle', 'helm'),
		powerText(quote.power_cost)
	);
}
