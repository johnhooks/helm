import { __ } from '@wordpress/i18n';
import { Icon, info } from '@wordpress/icons';
import { isActive } from '@helm/actions';
import {
	Disclosure,
	ProgressBar,
	Readout,
	SystemCell,
	SystemGrid,
	Tooltip,
} from '@helm/ui';
import { ActionFrame, StopSummary } from './action-frame';
import type { ExplorationCardProps } from './action-frame';
import { Findings } from './findings';

export function SystemScanCard(props: ExplorationCardProps<'survey'>) {
	const { action } = props;
	const focus = action.params.focus ?? 'survey';
	const result = action.result;
	const active = isActive(action);
	const titles = {
		survey: __('System scan', 'helm'),
		resources: __('Resource scan', 'helm'),
		salvage: __('Salvage scan', 'helm'),
	};
	const tones = {
		survey: 'lilac',
		resources: 'gold',
		salvage: 'lilac',
	} as const;
	const tone = tones[focus];
	if (focus === 'survey') {
		const discovered = result?.survey_discovered;
		const total = result?.survey_total;
		let percent: number | undefined;
		if (total !== undefined && total > 0 && discovered !== undefined) {
			percent = Math.max(0, Math.min(100, (discovered / total) * 100));
		} else if (result?.survey_complete) {
			percent = 100;
		}
		return (
			<ActionFrame
				{...props}
				title={titles.survey}
				tone={tone}
				showCheckpoint={false}
			>
				<SystemGrid columns={2} gap="sm">
					<SystemCell>
						<Readout
							label={__('Found', 'helm')}
							value={discovered ?? '—'}
							unit={__('bodies', 'helm')}
							tone={tone}
							size="sm"
						/>
					</SystemCell>
					<SystemCell>
						<Readout
							label={__('Charted', 'helm')}
							value={
								percent === undefined
									? '—'
									: Math.floor(percent)
							}
							unit="%"
							tone={tone}
							size="sm"
						/>
					</SystemCell>
				</SystemGrid>
				{percent !== undefined && (
					<ProgressBar
						label={__('Charted', 'helm')}
						value={percent}
						tone={tone}
						size="sm"
					/>
				)}
				<StopSummary action={action} />
				{props.onViewDiscoveries && (
					<Tooltip text={__('System details', 'helm')}>
						<button
							type="button"
							className="helm-button helm-button--sm helm-button--tertiary helm-surface--muted helm-exploration-card__records"
							onClick={props.onViewDiscoveries}
							aria-label={__('View system discoveries', 'helm')}
							aria-haspopup="dialog"
						>
							<Icon icon={info} size={18} aria-hidden="true" />
						</button>
					</Tooltip>
				)}
			</ActionFrame>
		);
	}
	const finds = result?.discoveries;
	let observed: number | undefined;
	if (finds) {
		if (focus === 'resources') {
			const pools = finds.filter((find) => find.kind === 'deposit');
			if (
				pools.every(
					(find) => typeof find.details.remaining_units === 'number'
				)
			) {
				observed = pools.reduce(
					(sum, find) => sum + Number(find.details.remaining_units),
					0
				);
			}
		} else {
			observed = finds.filter(
				(find) =>
					find.kind === 'wreck' &&
					typeof find.details.module === 'string' &&
					find.details.module !== ''
			).length;
		}
	}
	return (
		<ActionFrame {...props} title={titles[focus]} tone={tone}>
			<SystemGrid columns={3} gap="sm">
				<SystemCell>
					<Readout
						label={
							focus === 'resources'
								? __('Sites', 'helm')
								: __('Wrecks', 'helm')
						}
						value={result?.discoveries?.length ?? '—'}
						tone={tone}
						size="sm"
					/>
				</SystemCell>
				<SystemCell>
					<Readout
						label={
							focus === 'resources'
								? __('Ore', 'helm')
								: __('Gear', 'helm')
						}
						value={observed ?? '—'}
						unit={
							focus === 'resources'
								? __('units', 'helm')
								: undefined
						}
						tone={tone}
						size="sm"
					/>
				</SystemCell>
				<SystemCell>
					<Readout
						label={
							active ? __('Draw', 'helm') : __('Spent', 'helm')
						}
						value={
							(active
								? result?.power_per_hour
								: result?.spent_power) ?? '—'
						}
						unit={active ? 'MJ/h' : 'MJ'}
						tone="gold"
						size="sm"
					/>
				</SystemCell>
			</SystemGrid>
			{result?.discoveries && result.discoveries.length > 0 && (
				<Disclosure
					label={
						focus === 'resources'
							? __('Deposits', 'helm')
							: __('Wreckage', 'helm')
					}
				>
					<Findings finds={result.discoveries} />
				</Disclosure>
			)}
			<StopSummary action={action} />
		</ActionFrame>
	);
}
