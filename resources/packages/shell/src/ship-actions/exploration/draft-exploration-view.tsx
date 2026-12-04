import type { HelmError } from '@helm/errors';
import {
	DraftActionControls,
	draftActionError,
} from '../draft-action-controls';
import { __ } from '@wordpress/i18n';
import type {
	DraftAction,
	SystemScanPreview,
	SystemOperationQuote,
	SystemDiscovery,
} from '@helm/actions';
import {
	Button,
	LogCard,
	Readout,
	StatusBadge,
	SystemCell,
	SystemGrid,
} from '@helm/ui';
import './exploration-cards.css';

export interface DraftExplorationViewProps {
	draft: DraftAction<'survey' | 'mine' | 'salvage'>;
	systemName: string;
	scan?: SystemScanPreview | null;
	operation?: SystemOperationQuote | null;
	target?: SystemDiscovery;
	loading?: boolean;
	error?: string | null;
	remote?: boolean;
	busy?: boolean;
	submitting?: boolean;
	createError?: HelmError | null;
	onCancel: () => void;
	onConfirm: () => void;
	onRetry?: () => void;
}

export function DraftExplorationView({
	draft,
	systemName,
	scan,
	operation,
	target,
	loading = false,
	error,
	remote = false,
	busy = false,
	submitting = false,
	createError,
	onCancel,
	onConfirm,
	onRetry,
}: DraftExplorationViewProps) {
	const focus =
		'focus' in draft.params ? draft.params.focus ?? 'survey' : 'survey';
	const complete =
		draft.type === 'survey' && focus === 'survey' && scan?.survey_complete;
	const unavailable =
		draft.type !== 'survey' &&
		(!target ||
			(draft.type === 'mine'
				? target.details.remaining_units === 0
				: target.details.status !== 'salvageable'));
	const scanTitles = {
		survey: __('System scan', 'helm'),
		resources: __('Resource scan', 'helm'),
		salvage: __('Salvage scan', 'helm'),
	};
	const tones = { survey: 'lilac', mine: 'gold', salvage: 'orange' } as const;
	const tone =
		draft.type === 'survey' && focus === 'resources'
			? 'gold'
			: tones[draft.type];
	const recoveryTitle =
		draft.type === 'mine' ? __('Mining', 'helm') : __('Salvage', 'helm');
	const title = draft.type === 'survey' ? scanTitles[focus] : recoveryTitle;

	const disabled =
		submitting ||
		loading ||
		!!error ||
		(draft.type === 'survey'
			? !scan || scan.initial_power <= 0
			: !operation) ||
		remote ||
		busy ||
		!!complete ||
		unavailable;
	return (
		<LogCard
			time={__('draft', 'helm')}
			title={`${title} · ${systemName}`}
			tone={tone}
			variant="draft"
			className="helm-exploration-card"
			status={
				<StatusBadge tone="warning" size="sm">
					{__('Pending', 'helm')}
				</StatusBadge>
			}
			error={draftActionError(createError)}
			action={
				<DraftActionControls
					onCancel={onCancel}
					onSubmit={onConfirm}
					isSubmitting={submitting}
					disabled={disabled}
					disabledReason={
						busy
							? __('Ship operation in progress.', 'helm')
							: undefined
					}
				/>
			}
		>
			<div className="helm-exploration-card__stack">
				{target && (
					<div className="helm-exploration-card__target">
						<strong>{target.label}</strong>
						{draft.type === 'mine' &&
							typeof target.details.remaining_units ===
								'number' && (
								<p className="helm-exploration-card__muted">
									{target.details.remaining_units}{' '}
									{__('units observed remaining', 'helm')}
								</p>
							)}
						{draft.type === 'salvage' && target.details.module && (
							<p>{target.details.module}</p>
						)}
					</div>
				)}
				{loading && (
					<p role="status">{__('Loading ship estimates…', 'helm')}</p>
				)}
				{error && (
					<div role="alert">
						<p>{error}</p>
						<Button size="sm" variant="tertiary" onClick={onRetry}>
							{__('Retry estimates', 'helm')}
						</Button>
					</div>
				)}
				{remote && (
					<p role="alert">
						{__('Ship must be in this system.', 'helm')}
					</p>
				)}
				{complete && (
					<p role="status">
						{__('This system is already charted.', 'helm')}
					</p>
				)}
				{unavailable && operation && (
					<p role="status">{__('No contents available.', 'helm')}</p>
				)}
				{scan && (
					<SystemGrid columns={3} gap="sm">
						<SystemCell>
							<Readout
								label={__('Rate', 'helm')}
								value={scan.work_per_hour}
								unit="/h"
								size="sm"
								tone={tone}
							/>
						</SystemCell>
						<SystemCell>
							<Readout
								label={__('Draw', 'helm')}
								value={scan.power_per_hour}
								unit="MJ/h"
								size="sm"
								tone="gold"
							/>
						</SystemCell>
						<SystemCell>
							<Readout
								label={__('Energy', 'helm')}
								value={scan.initial_power}
								unit="MJ"
								size="sm"
								tone="gold"
							/>
						</SystemCell>
					</SystemGrid>
				)}
				{operation && (
					<SystemGrid
						columns={draft.type === 'mine' ? 3 : 2}
						gap="sm"
					>
						<SystemCell>
							<Readout
								label={__('Energy', 'helm')}
								value={operation.power_cost}
								unit="MJ"
								size="sm"
								tone={tone}
							/>
						</SystemCell>

						<SystemCell>
							<Readout
								label={__('Cycle', 'helm')}
								value={operation.cycle_seconds / 60}
								unit="min"
								size="sm"
								tone={tone}
							/>
						</SystemCell>

						{draft.type === 'mine' && (
							<SystemCell>
								<Readout
									label={__('Qty', 'helm')}
									value={
										'quantity' in draft.params
											? draft.params.quantity ??
											  operation.max_quantity
											: operation.max_quantity
									}
									unit="units"
									size="sm"
									tone={tone}
								/>
							</SystemCell>
						)}
					</SystemGrid>
				)}
			</div>
		</LogCard>
	);
}
