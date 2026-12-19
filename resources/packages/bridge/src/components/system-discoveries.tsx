import { useDispatch, useSelect } from '@wordpress/data';
import { __, sprintf } from '@wordpress/i18n';
import { canMineDeposit, store as actionsStore } from '@helm/actions';
import { store as navStore } from '@helm/nav';
import type {
	ShipAction,
	SystemDiscovery,
	SystemOperationQuote,
	SystemExploration,
} from '@helm/actions';
import { useSystemExploration } from '@helm/shell';
import { useShip } from '@helm/ships';
import { Button, ringColors, type ShipRing } from '@helm/ui';
import { SystemDiscoveryMap } from './system-discovery-map';
import { recordedTime, observationSummary } from './system-discovery-details';
import './system-discoveries.css';

/**
 * Local and remote views show the same private observations.
 */
export function SystemDiscoveries({
	nodeId,
	actionId,
	onDraft,
	allowScans = false,
	progress = 0,
	instrument,
	paused,
}: {
	nodeId: number;
	actionId?: number;
	allowScans?: boolean;
	progress?: number;
	instrument?: ShipRing;
	paused?: boolean;
	onDraft?: () => void;
}) {
	const { shipId, ship } = useShip();
	const { data, loading, error } = useSystemExploration(shipId, nodeId);
	const { draftCreate } = useDispatch(actionsStore);
	const { latest, submitting, star, source } = useSelect(
		(select) => {
			const actions = select(actionsStore);
			const recent = actions.getActions(shipId)[0] ?? null;
			let record = null;
			if (actionId !== undefined) {
				record =
					recent?.id === actionId
						? recent
						: actions.getAction(actionId);
			}
			return {
				latest: recent,
				source: record,
				submitting: actions.isCreating() || !!actions.getDraft(),
				star: select(navStore).getNode(nodeId),
			};
		},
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
	const tone = scan?.params.focus === 'system' ? 'gold' : 'lilac';
	const highlighted = new Set(
		scan?.params.node_id === nodeId
			? scan.result?.discoveries?.map((find) => find.key) ?? []
			: []
	);
	const recovering = instrument === 'mine' || instrument === 'salvage';
	const status =
		instrument &&
		{
			jump: __('Phase lock', 'helm'),
			transmit: __('Route scan', 'helm'),
			survey: __('Scanning', 'helm'),
			resources: __('System scan', 'helm'),
			wrecks: __('Salvage search', 'helm'),
			mine: __('Mining', 'helm'),
			salvage: __('Salvaging', 'helm'),
		}[instrument];
	const workingKey =
		recovering && (source?.type === 'mine' || source?.type === 'salvage')
			? (source as ShipAction<'mine' | 'salvage'>).params.discovery_key
			: undefined;
	function offer(focus: 'survey' | 'system') {
		draftCreate({ type: 'survey', params: { node_id: nodeId, focus } });
		onDraft?.();
	}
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
				{instrument ? (
					<span style={{ color: ringColors[instrument] }}>
						{paused ? __('Awaiting update', 'helm') : status}
					</span>
				) : (
					busy && <span>{__('Busy', 'helm')}</span>
				)}
			</div>
			{error && <p role="alert">{error}</p>}
			{loading && !data && (
				<p role="status">{__('Updating observations…', 'helm')}</p>
			)}
			{data?.node_id === nodeId && (
				<>
					<SystemDiscoveryMap
						instrument={
							instrument
								? { kind: instrument, progress, paused }
								: undefined
						}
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
					{allowScans && !busy && !remote && !error && (
						<div className="helm-local-actions">
							{!data.survey_complete && (
								<Button
									size="sm"
									variant="tertiary"
									onClick={() => offer('survey')}
								>
									{__('System survey', 'helm')}
								</Button>
							)}
							<Button
								size="sm"
								variant="tertiary"
								onClick={() => offer('system')}
							>
								{__('System scan', 'helm')}
							</Button>
						</div>
					)}
					{points.length > 0 && (
						<section
							aria-label={__('Points of interest', 'helm')}
							className="helm-system-discoveries__points"
							data-remote={remote}
						>
							<h3>{__('Points of interest', 'helm')}</h3>
							<ul>
								{points.map((find) => (
									<DiscoveryPoint
										key={find.key}
										find={find}
										highlighted={highlighted.has(find.key)}
										working={workingKey === find.key}
										operations={data.operations}
										disabled={
											busy || remote || loading || !!error
										}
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
	working: boolean;
	find: SystemDiscovery;
	operations: SystemExploration['operations'];
	disabled: boolean;
	onRecover: (type: 'mine' | 'salvage', key: string) => void;
}

function DiscoveryPoint({
	working,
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
			? !canMineDeposit(find)
			: find.details.status !== 'salvageable';
	return (
		<li
			className={highlighted ? 'is-new' : undefined}
			style={
				working && type
					? { borderLeftColor: ringColors[type] }
					: undefined
			}
		>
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
				{find.last_observed_at && (
					<small>
						{sprintf(
							// translators: %s is the local observation date and time.
							__('Last observed %s', 'helm'),
							recordedTime(find.last_observed_at)
						)}
					</small>
				)}
			</div>
			<div>
				{working && type && (
					<strong
						className="helm-local-working"
						style={{ color: ringColors[type] }}
					>
						{type === 'mine' ? 'Mining' : 'Salvaging'}
					</strong>
				)}
				{type && !working && (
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
