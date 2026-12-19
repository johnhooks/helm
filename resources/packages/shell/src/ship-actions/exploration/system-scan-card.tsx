import { __ } from '@wordpress/i18n';
import {
	formatScanPower,
	isActive,
	surveyCoverage,
	systemFindCounts,
} from '@helm/actions';
import type { FlightReading } from '@helm/ui';
import { ActionFrame, type ExplorationCardProps } from './action-frame';
import {
	SearchChannels,
	DiscoveryHistory,
	enduranceReading,
} from './search-channels';
import { Findings } from './findings';

export function SystemScanCard(props: ExplorationCardProps<'survey'>) {
	const { action } = props;
	const focus = action.params.focus ?? 'survey';
	const result = action.result;
	const readings: FlightReading[] = [];
	const draw = result?.power_per_hour;
	const active = isActive(action);
	if (active && draw !== undefined) {
		readings.push({
			label: __('Draw', 'helm'),
			value: formatScanPower(draw),
			unit: 'MJ/HR',
			tone: 'gold',
		});
	}
	if (focus === 'survey') {
		const coverage = surveyCoverage(result);
		const count = result?.discoveries?.length;
		return (
			<ActionFrame
				{...props}
				readings={[
					{ label: __('New bodies', 'helm'), value: count ?? '—' },
					{
						label: __('Charted', 'helm'),
						value: coverage?.toFixed(1) ?? '—',
						unit: '%',
					},
					...readings,
				]}
			/>
		);
	}
	const finds = result?.discoveries;
	const counts = finds && systemFindCounts(finds);
	if (
		active &&
		result &&
		(result.sustained || result.endurance_seconds !== undefined)
	) {
		const sinceCheck = Math.max(
			0,
			(result.cycle_seconds ?? 0) - props.remaining
		);
		readings.push({
			label: __('Est. endurance', 'helm'),
			...(props.remaining > 0
				? enduranceReading(result, sinceCheck)
				: { value: '—' }),
			tone: 'ice',
		});
	}
	return (
		<ActionFrame
			{...props}
			readings={[
				{
					label: __('Deposits', 'helm'),
					value: counts?.deposits ?? '—',
					tone: 'gold',
				},
				{
					label: __('Wrecks', 'helm'),
					value: counts?.wrecks ?? '—',
					tone: 'teal',
				},
				...readings,
			]}
			readingInstrument={
				active &&
				result && (
					<SearchChannels
						scan={result}
						active={
							action.status === 'running' && props.remaining > 0
						}
					/>
				)
			}
			detailsLabel={__('Findings', 'helm')}
		>
			{finds && finds.length > 0 && (
				<>
					<DiscoveryHistory action={action} />
					<Findings finds={finds} />
				</>
			)}
		</ActionFrame>
	);
}
